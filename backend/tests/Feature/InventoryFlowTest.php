<?php

namespace Tests\Feature;

use App\Events\DonationEvent;
use App\Models\Allocation;
use App\Models\Appointment;
use App\Models\Badge;
use App\Models\BloodUnit;
use App\Models\Donor;
use App\Models\Facility;
use App\Models\Location;
use App\Models\Reward;
use App\Models\Role;
use App\Models\Staff;
use App\Models\Transfer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\EmergencyNotification\Models\Notification;
use Tests\TestCase;

/** Week 3: stock and FEFO dispensing, shortage -> service 2 -> custody transfer, points and badges. */
class InventoryFlowTest extends TestCase
{
    use RefreshDatabase;

    private Facility $hospital;   // the facility in need (Daraa)

    private Facility $bank;       // the facility with a surplus (Damascus)

    private Donor $donor;

    private Appointment $donation;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-08 10:00:00');
        $city = Location::forceCreate(['Name' => 'Daraa', 'Level' => 'City', 'Latitude' => 32.62, 'Longitude' => 36.10]);
        $this->hospital = Facility::forceCreate(['Name' => 'Daraa National Hospital', 'Type' => 'Hospital', 'Location_ID' => $city->Location_ID,
            'Latitude' => 32.62, 'Longitude' => 36.10, 'Bed_Count' => 260, 'Status' => 'Active']);
        $this->bank = Facility::forceCreate(['Name' => 'Damascus Blood Bank', 'Type' => 'Blood Bank', 'Location_ID' => $city->Location_ID,
            'Latitude' => 33.51, 'Longitude' => 36.28, 'Bed_Count' => 40, 'Status' => 'Active']);
        foreach (['FIRST_DROP' => 'First Drop', 'LIFE_SAVER' => 'Life Saver', 'EMERGENCY_RESPONDER' => 'Emergency Responder', 'HERO_5' => 'Hero 5'] as $code => $name) {
            Badge::forceCreate(['Code' => $code, 'Name' => $name, 'Criteria' => $name]);
        }
        $this->donor = Donor::forceCreate([
            'National_ID' => '01000000001', 'Full_Name' => 'Donor One', 'Phone' => '+963933000001', 'Blood_Type' => 'O+', 'Gender' => 'Male',
            'DOB' => '1995-05-05', 'Location_ID' => $city->Location_ID, 'Medical_Status' => 'Eligible', 'Consent_Flag' => true,
            'Is_Ambassador' => false, 'Points_Balance' => 450, 'Level' => 'Bronze',
        ]);
        $this->donation = Appointment::forceCreate([
            'Donor_ID' => $this->donor->Donor_ID, 'Facility_ID' => $this->bank->Facility_ID, 'Donation_Type' => 'Whole Blood',
            'Scheduled_Time' => '2026-11-01 09:00', 'Duration' => 30, 'QR_Token' => 'qr-1', 'Status' => 'Completed', 'Outcome' => 'Completed', 'Is_Emergency' => false,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function staff(string $role, Facility $facility): Staff
    {
        static $n = 0;
        $n++;

        return Staff::forceCreate([
            'Facility_ID' => $facility->Facility_ID, 'Full_Name' => "{$role} {$n}", 'Email' => "i{$n}@test.sy", 'Username' => "inv{$n}",
            'Password_Hash' => 'Secret123456', 'Role_ID' => Role::firstOrCreate(['Role_Name' => $role])->Role_ID,
            'Is_Default_Password' => false, 'Is_Active' => true, 'Two_Factor_Enabled' => true,
        ]);
    }

    private function as(Staff $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('t', ['*'])->plainTextToken);
    }

    private function bag(Facility $at, string $expires, string $status = 'Available', string $type = 'O+'): BloodUnit
    {
        static $n = 0;
        $n++;

        return BloodUnit::forceCreate([
            'Barcode' => sprintf('QD-T%04d', $n), 'Appointment_ID' => $this->donation->Appointment_ID,
            'Collected_At_Facility_ID' => $at->Facility_ID, 'Current_Facility_ID' => $at->Facility_ID,
            'Blood_Type' => $type, 'Product_Type' => 'RBC', 'Collection_Date' => '2026-11-01 09:30', 'Expiration_Date' => $expires,
            'Status' => $status, 'Test_Result' => $status === 'Available' ? 'Passed' : 'Pending',
        ]);
    }

    private function patient(array $extra = []): array
    {
        return $extra + ['blood_type' => 'O+', 'product' => 'RBC', 'patient_national_id' => '02000000123', 'patient_phone' => '+963944000123'];
    }

    // ------------------------------------------------------------------ FEFO dispensing

    public function test_fefo_reserves_the_bag_closest_to_expiry_and_another_bag_needs_a_reason(): void
    {
        $this->bag($this->hospital, '2026-11-08 09:00');               // already expired: never dispensed
        $later = $this->bag($this->hospital, '2026-12-10 00:00');
        $first = $this->bag($this->hospital, '2026-11-20 00:00');
        $other = $this->bag($this->hospital, '2026-12-01 00:00');
        $inv = $this->as($this->staff('Inventory Supervisor', $this->hospital));

        $inv->getJson('/api/inventory/fefo?blood_type=O%2B&product=RBC')->assertOk()
            ->assertJsonPath('0.barcode', $first->Barcode)->assertJsonCount(3);

        $res = $inv->postJson('/api/inventory/reservations', $this->patient())->assertCreated()
            ->assertJsonPath('barcode', $first->Barcode)->assertJsonPath('patient', '•••••••0123');
        $this->assertSame('Reserved', $first->refresh()->Status);
        $this->assertNotSame('02000000123', DB::table('allocation')->value('Patient_National_ID'));   // stored encrypted
        $this->assertSame('02000000123', Allocation::find($res['id'])->Patient_National_ID);

        // the next FEFO bag is $other; choosing $later needs a reason
        $inv->postJson('/api/inventory/reservations', $this->patient(['barcode' => $later->Barcode]))
            ->assertStatus(422)->assertJsonValidationErrors('override_reason');
        $inv->postJson('/api/inventory/reservations', $this->patient(['barcode' => $later->Barcode, 'override_reason' => 'Crossmatch failed with the oldest bag']))
            ->assertCreated()->assertJsonPath('override_reason', 'Crossmatch failed with the oldest bag');

        // a reserved bag is never dispensed twice
        $inv->postJson('/api/inventory/reservations', $this->patient(['barcode' => $first->Barcode, 'override_reason' => 'x']))
            ->assertStatus(422)->assertJsonValidationErrors('barcode');
        $this->assertSame('Available', $other->refresh()->Status);
    }

    public function test_transfusion_gives_points_the_life_saver_badge_and_the_life_saved_message_once(): void
    {
        $this->bag($this->hospital, '2026-11-20 00:00');
        $inv = $this->as($this->staff('Inventory Supervisor', $this->hospital));
        $id = $inv->postJson('/api/inventory/reservations', $this->patient())->json('id');

        $inv->postJson("/api/inventory/reservations/{$id}/transfuse")->assertOk()->assertJsonPath('transfused_at', '2026-11-08 10:00');
        $inv->postJson("/api/inventory/reservations/{$id}/transfuse")->assertStatus(422);   // already final

        $donor = $this->donor->refresh();
        $this->assertSame(500, $donor->Points_Balance);   // 450 + 50
        $this->assertSame('Silver', $donor->Level);
        $this->assertSame(1, Reward::where(['Source_Type' => 'Allocation', 'Source_ID' => $id])->count());
        $this->assertTrue($donor->donorBadges()->whereHas('badge', fn ($q) => $q->where('Code', 'LIFE_SAVER'))->exists());
        $this->assertSame('دمك أنقذ حياة ❤', Notification::where(['Donor_ID' => $donor->Donor_ID, 'Type' => 'Life Saved'])->value('Title'));
        $this->assertSame(1, Notification::where(['Donor_ID' => $donor->Donor_ID, 'Type' => 'Reward'])->count());   // new badge
    }

    public function test_a_released_bag_returns_to_stock_and_can_be_reserved_again(): void
    {
        $bag = $this->bag($this->hospital, '2026-11-20 00:00');
        $inv = $this->as($this->staff('Inventory Supervisor', $this->hospital));
        $id = $inv->postJson('/api/inventory/reservations', $this->patient())->json('id');

        $inv->postJson("/api/inventory/reservations/{$id}/release", ['reason' => 'Patient discharged'])->assertNoContent();
        $this->assertSame('Available', $bag->refresh()->Status);
        $inv->postJson('/api/inventory/reservations', $this->patient())->assertCreated()->assertJsonPath('barcode', $bag->Barcode);
    }

    public function test_staff_of_another_facility_and_other_roles_cannot_touch_the_stock(): void
    {
        $this->bag($this->hospital, '2026-11-20 00:00');
        $id = $this->as($this->staff('Inventory Supervisor', $this->hospital))->postJson('/api/inventory/reservations', $this->patient())->json('id');

        $this->as($this->staff('Inventory Supervisor', $this->bank))->postJson("/api/inventory/reservations/{$id}/transfuse")->assertStatus(422);
        $this->as($this->staff('Nurse', $this->hospital))->getJson('/api/inventory/summary')->assertForbidden();
    }

    // ------------------------------------------------------------------ shortage -> service 2 -> custody transfer

    public function test_shortage_plan_approve_send_receive_damage_and_cancel(): void
    {
        DB::table('safety_threshold')->insert([
            ['Facility_ID' => $this->hospital->Facility_ID, 'Blood_Type' => 'O+', 'Product_Type' => 'RBC', 'Min_Units' => 4],
            ['Facility_ID' => $this->bank->Facility_ID, 'Blood_Type' => 'O+', 'Product_Type' => 'RBC', 'Min_Units' => 2],
        ]);
        $stock = collect(range(1, 10))->map(fn ($i) => $this->bag($this->bank, Carbon::parse('2026-11-20')->addDays($i)->toDateTimeString()));
        $hospitalStaff = $this->staff('Inventory Supervisor', $this->hospital);
        $bankStaff = $this->staff('Inventory Supervisor', $this->bank);

        $this->as($hospitalStaff)->getJson('/api/inventory/shortages')->assertOk()
            ->assertJsonFragment(['blood_type' => 'O+', 'product' => 'RBC', 'available' => 0, 'min' => 4, 'missing' => 4]);

        $plan = $this->as($hospitalStaff)->postJson('/api/inventory/rescue/plan', ['blood_type' => 'O+', 'product' => 'RBC', 'quantity' => 3, 'urgency' => 'Urgent'])
            ->assertOk()->assertJson(['covered' => 3, 'missing' => 0])->json('plan');
        $this->assertSame($this->bank->Facility_ID, $plan[0]['facility_id']);
        $units = $plan[0]['units'];
        $this->assertSame($stock->take(3)->pluck('Blood_Unit_ID')->all(), $units);   // the source's nearest expiry first

        $this->as($hospitalStaff)->postJson('/api/inventory/rescue/approve', ['units' => $units])->assertCreated()->assertJson(['requested' => 3]);
        $this->assertSame(3, Transfer::where('Status', 'Requested')->count());
        $this->assertSame('Transfer Alert', Notification::where('Staff_ID', $bankStaff->Staff_ID)->value('Type'));
        $this->as($hospitalStaff)->postJson('/api/inventory/rescue/approve', ['units' => [$units[0]]])->assertStatus(422);   // already requested

        // the requested bags are no longer offered to the source's own patients
        $this->as($bankStaff)->getJson('/api/inventory/fefo?blood_type=O%2B&product=RBC')->assertJsonCount(7);

        $codes = BloodUnit::withoutGlobalScopes()->whereIn('Blood_Unit_ID', $units)->orderBy('Expiration_Date')->pluck('Barcode');
        $this->as($hospitalStaff)->postJson('/api/inventory/transfers/send', ['barcode' => $codes[0]])->assertStatus(422);   // only the source sends
        $this->as($bankStaff)->postJson('/api/inventory/transfers/send', ['barcode' => $codes[0]])->assertOk()->assertJson(['Status' => 'In Transit']);
        $this->as($bankStaff)->postJson('/api/inventory/transfers/send', ['barcode' => $codes[1]])->assertOk();
        $this->assertSame(2, Notification::where(['Staff_ID' => $hospitalStaff->Staff_ID, 'Title' => 'أكياس في الطريق إليك'])->count());

        $this->as($bankStaff)->postJson('/api/inventory/transfers/receive', ['barcode' => $codes[0]])->assertStatus(422);   // only the destination receives
        $this->as($hospitalStaff)->postJson('/api/inventory/transfers/receive', ['barcode' => $codes[0]])->assertOk()->assertJson(['Status' => 'Confirmed']);
        $received = BloodUnit::withoutGlobalScopes()->where('Barcode', $codes[0])->first();
        $this->assertSame(['Available', $this->hospital->Facility_ID], [$received->Status, $received->Current_Facility_ID]);   // new owner

        $this->as($hospitalStaff)->postJson('/api/inventory/transfers/damaged', ['barcode' => $codes[1], 'note' => 'Bag leaked'])->assertOk()->assertJson(['Status' => 'Damaged']);
        $this->assertSame('Discarded', BloodUnit::withoutGlobalScopes()->where('Barcode', $codes[1])->value('Status'));

        $third = Transfer::where('Status', 'Requested')->value('Transfer_ID');
        $this->as($hospitalStaff)->postJson("/api/inventory/transfers/{$third}/cancel")->assertOk()->assertJson(['Status' => 'Cancelled']);

        $row = collect($this->as($hospitalStaff)->getJson('/api/inventory/summary')->json('matrix'))->firstWhere(fn ($r) => $r['blood_type'] === 'O+' && $r['product'] === 'RBC');
        $this->assertSame([1, 0, 4, 'low'], [$row['available'], $row['incoming'], $row['min'], $row['status']]);
        $this->assertCount(3, $this->as($hospitalStaff)->getJson('/api/inventory/transfers')->json());
    }

    // ------------------------------------------------------------------ institution from the account settings

    public function test_donor_joins_switches_and_leaves_an_institution_and_the_old_one_keeps_its_points(): void
    {
        $uni = DB::table('institution')->insertGetId(['Name' => 'Damascus University', 'Type' => 'University', 'Join_Code' => '7F3NZ9',
            'Member_Size' => 9000, 'Total_Points' => 0, 'Total_Donations' => 0]);
        $company = DB::table('institution')->insertGetId(['Name' => 'Syriatel', 'Type' => 'Company', 'Join_Code' => 'SYR123',
            'Member_Size' => 3000, 'Total_Points' => 0, 'Total_Donations' => 0]);
        $donor = $this->withToken($this->donor->createToken('t')->plainTextToken);

        $donor->putJson('/api/donor/institution', ['join_code' => 'nope'])->assertStatus(422)->assertJsonValidationErrors('join_code');
        $donor->putJson('/api/donor/institution', ['join_code' => '7f3nz9'])->assertOk()->assertJsonPath('institution.name', 'Damascus University');

        // a donation while at the university: its points stay with the university after the switch
        DonationEvent::dispatch('tested', $this->donor->Donor_ID, ['passed' => true, 'appointment_id' => $this->donation->Appointment_ID]);
        $donor->putJson('/api/donor/institution', ['join_code' => 'SYR123'])->assertOk()
            ->assertJsonPath('institution.name', 'Syriatel')->assertJsonPath('institution.my_points', 0);
        $this->assertSame(100, (int) DB::table('institution')->where('Institution_ID', $uni)->value('Total_Points'));
        $this->assertSame($uni, Reward::where('Source_ID', $this->donation->Appointment_ID)->value('Institution_ID'));

        $donor->putJson('/api/donor/institution', ['join_code' => null])->assertOk()->assertJson(['institution' => null]);
        $this->assertNull($this->donor->refresh()->Institution_ID);
        $this->assertSame(0, (int) DB::table('institution')->where('Institution_ID', $company)->value('Total_Points'));
    }

    // ------------------------------------------------------------------ rewards and the hourly job

    public function test_accepted_donation_gives_100_points_double_in_an_emergency_and_never_twice(): void
    {
        DonationEvent::dispatch('tested', $this->donor->Donor_ID, ['passed' => true, 'appointment_id' => $this->donation->Appointment_ID]);
        DonationEvent::dispatch('tested', $this->donor->Donor_ID, ['passed' => true, 'appointment_id' => $this->donation->Appointment_ID]);
        $this->assertSame(550, $this->donor->refresh()->Points_Balance);
        $this->assertTrue($this->donor->donorBadges()->whereHas('badge', fn ($q) => $q->where('Code', 'FIRST_DROP'))->exists());

        $emergency = Appointment::forceCreate($this->donation->only(['Donor_ID', 'Facility_ID', 'Donation_Type', 'Duration', 'Status', 'Outcome'])
            + ['Scheduled_Time' => '2026-11-05 09:00', 'QR_Token' => 'qr-2', 'Is_Emergency' => true]);
        DonationEvent::dispatch('tested', $this->donor->Donor_ID, ['passed' => true, 'appointment_id' => $emergency->Appointment_ID]);
        $this->assertSame(750, $this->donor->refresh()->Points_Balance);   // 100 x 2
        $this->assertTrue($this->donor->donorBadges()->whereHas('badge', fn ($q) => $q->where('Code', 'EMERGENCY_RESPONDER'))->exists());

        DonationEvent::dispatch('tested', $this->donor->Donor_ID, ['passed' => false, 'appointment_id' => $this->donation->Appointment_ID]);
        $this->assertSame(750, $this->donor->refresh()->Points_Balance);   // a failed screening earns nothing

        $this->withToken($this->donor->createToken('t')->plainTextToken)->getJson('/api/donor/rewards')->assertOk()
            ->assertJson(['points' => 750, 'level' => 'Silver', 'next_level' => ['level' => 'Gold', 'at' => 1500]])
            ->assertJsonPath('history.0.points', 200)
            ->assertJsonCount(4, 'badges');
    }

    public function test_a_transfer_late_by_four_hours_alerts_the_receiver_and_the_managers_of_both_facilities_once(): void
    {
        $unit = $this->bag($this->bank, '2026-12-01 00:00', 'In Transit');
        DB::table('transfer')->insert(['Blood_Unit_ID' => $unit->Blood_Unit_ID, 'From_Facility_ID' => $this->bank->Facility_ID,
            'To_Facility_ID' => $this->hospital->Facility_ID, 'Status' => 'In Transit', 'Initiated_At' => '2026-11-08 05:30:00']);
        $alerted = [$this->staff('Inventory Supervisor', $this->hospital), $this->staff('Blood Bank Manager', $this->hospital),
            $this->staff('Blood Bank Manager', $this->bank)];
        $sender = $this->staff('Inventory Supervisor', $this->bank);

        $this->artisan('qatra:inventory-check')->assertSuccessful();
        $this->artisan('qatra:inventory-check')->assertSuccessful();

        foreach ($alerted as $staff) {
            $this->assertSame(1, Notification::where(['Staff_ID' => $staff->Staff_ID, 'Title' => 'نقل متأخر'])->count());
        }
        $this->assertStringContainsString('Damascus Blood Bank', Notification::where('Title', 'نقل متأخر')->value('Message'));
        $this->assertSame(0, Notification::where(['Staff_ID' => $sender->Staff_ID, 'Title' => 'نقل متأخر'])->count());
    }

    public function test_hourly_check_expires_old_bags_and_announces_a_shortage_once_a_day(): void
    {
        $old = $this->bag($this->hospital, '2026-11-08 08:00');
        DB::table('safety_threshold')->insert(['Facility_ID' => $this->hospital->Facility_ID, 'Blood_Type' => 'A-', 'Product_Type' => 'RBC', 'Min_Units' => 2]);
        $inv = $this->staff('Inventory Supervisor', $this->hospital);

        $this->artisan('qatra:inventory-check')->assertSuccessful();
        $this->artisan('qatra:inventory-check')->assertSuccessful();

        $this->assertSame('Expired', $old->refresh()->Status);
        $this->assertSame(1, Notification::where(['Staff_ID' => $inv->Staff_ID, 'Title' => 'نقص في المخزون'])->count());
    }
}
