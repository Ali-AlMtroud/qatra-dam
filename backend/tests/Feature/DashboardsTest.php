<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\BloodUnit;
use App\Models\Donor;
use App\Models\Facility;
use App\Models\Institution;
use App\Models\Location;
use App\Models\Role;
use App\Models\Staff;
use App\Models\SystemLog;
use Modules\EmergencyNotification\Models\EmergencyCall;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Week 4 dashboards: blood bank manager (with the audit trail), Ministry, system admin, institution portal. */
class DashboardsTest extends TestCase
{
    use RefreshDatabase;

    private Facility $bank;

    private Facility $other;

    private Location $city;

    private ?Appointment $bagAppointment = null;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-08 10:00:00');
        $this->city = Location::forceCreate(['Name' => 'Damascus', 'Level' => 'City', 'Latitude' => 33.51, 'Longitude' => 36.28]);
        $this->bank = Facility::forceCreate(['Name' => 'Damascus Blood Bank', 'Type' => 'Blood Bank', 'Location_ID' => $this->city->Location_ID,
            'Latitude' => 33.51, 'Longitude' => 36.28, 'Bed_Count' => 20, 'Status' => 'Active']);
        $this->other = Facility::forceCreate(['Name' => 'Homs Hospital', 'Type' => 'Hospital', 'Location_ID' => $this->city->Location_ID,
            'Latitude' => 34.73, 'Longitude' => 36.71, 'Bed_Count' => 300, 'Status' => 'Active']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function staff(string $role, ?Facility $facility): Staff
    {
        static $n = 0;
        $n++;

        return Staff::forceCreate([
            'Facility_ID' => $facility?->Facility_ID, 'Full_Name' => "{$role} {$n}", 'Email' => "d{$n}@test.sy", 'Username' => "dash{$n}",
            'Password_Hash' => 'Secret123456', 'Role_ID' => Role::firstOrCreate(['Role_Name' => $role])->Role_ID,
            'Is_Default_Password' => false, 'Is_Active' => true, 'Two_Factor_Enabled' => true,
        ]);
    }

    private function as(Staff $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('t', ['*'])->plainTextToken);
    }

    private function bag(Facility $at, string $status, string $collected, string $type = 'O-'): BloodUnit
    {
        static $n = 0;
        $n++;
        $appointment = $this->bagAppointment ??= Appointment::forceCreate(['Donor_ID' => Donor::forceCreate([
            'National_ID' => '01999999999', 'Full_Name' => 'Sara Haddad', 'Phone' => '+963933999999', 'Blood_Type' => 'O-', 'Gender' => 'Female',
            'DOB' => '1990-01-01', 'Location_ID' => $this->city->Location_ID, 'Medical_Status' => 'Eligible', 'Consent_Flag' => true,
            'Is_Ambassador' => false, 'Points_Balance' => 0, 'Level' => 'Bronze'])->Donor_ID,
            'Facility_ID' => $at->Facility_ID, 'Donation_Type' => 'Whole Blood', 'Scheduled_Time' => '2026-11-01 09:00', 'Duration' => 30,
            'QR_Token' => 'x', 'Status' => 'Completed', 'Outcome' => 'Completed', 'Is_Emergency' => false]);

        return BloodUnit::forceCreate([
            'Barcode' => "QD-D{$n}", 'Appointment_ID' => $appointment->Appointment_ID, 'Collected_At_Facility_ID' => $at->Facility_ID,
            'Current_Facility_ID' => $at->Facility_ID, 'Blood_Type' => $type, 'Product_Type' => 'RBC', 'Collection_Date' => $collected,
            'Expiration_Date' => Carbon::parse($collected)->addDays(42), 'Status' => $status, 'Test_Result' => 'Passed',
        ]);
    }

    public function test_manager_edits_thresholds_and_shifts_and_every_change_is_in_the_audit_trail(): void
    {
        $manager = $this->staff('Blood Bank Manager', $this->bank);
        $shift = DB::table('shift_capacity')->insertGetId(['Facility_ID' => $this->bank->Facility_ID, 'Shift_Date' => '2026-11-09',
            'Shift_Start' => '08:00:00', 'Shift_End' => '14:00:00', 'Beds_Count' => 8, 'Nurses_Count' => 4]);

        $this->as($manager)->putJson('/api/manager/thresholds', ['thresholds' => [['blood_type' => 'O-', 'product' => 'RBC', 'min_units' => 6]]])
            ->assertOk()->assertJsonFragment(['blood_type' => 'O-', 'product' => 'RBC', 'min_units' => 6]);
        $this->as($manager)->putJson("/api/manager/shifts/{$shift}", ['beds' => 10, 'nurses' => 5, 'start' => '08:00', 'end' => '15:00'])->assertOk();
        $this->as($manager)->putJson("/api/manager/shifts/{$shift}", ['beds' => 99, 'nurses' => 5, 'start' => '08:00', 'end' => '15:00'])
            ->assertStatus(422);   // more beds than the facility has

        $log = SystemLog::where('Action', 'shift_capacity.updated')->first();
        $this->assertSame($manager->Staff_ID, $log->Staff_ID);
        $this->assertSame([8, 10], $log->Details['Beds_Count']);   // old -> new
        $this->assertTrue(SystemLog::where('Action', 'safety_threshold.created')->exists());
        $this->as($manager)->getJson('/api/manager/audit?q=shift')->assertOk()->assertJsonPath('items.0.action', 'shift_capacity.updated');
        $this->as($manager)->getJson('/api/manager/shifts')->assertOk()->assertJsonPath('0.beds', 10);
    }

    public function test_manager_deactivates_a_nurse_of_the_facility_only(): void
    {
        $manager = $this->staff('Blood Bank Manager', $this->bank);
        $nurse = $this->staff('Nurse', $this->bank);
        $nurse->createToken('phone', ['*']);
        $otherNurse = $this->staff('Nurse', $this->other);
        $colleague = $this->staff('Blood Bank Manager', $this->bank);

        $this->as($manager)->postJson("/api/manager/staff/{$nurse->Staff_ID}/active", ['active' => false])->assertOk()->assertJson(['active' => false]);
        $this->assertSame(0, $nurse->tokens()->count());
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/auth/staff/login', ['username' => $nurse->Username, 'password' => 'Secret123456'])->assertForbidden();   // account deactivated

        $this->as($manager)->postJson("/api/manager/staff/{$otherNurse->Staff_ID}/active", ['active' => false])->assertNotFound();
        $this->as($manager)->postJson("/api/manager/staff/{$colleague->Staff_ID}/active", ['active' => false])->assertStatus(422);
        $this->as($manager)->getJson('/api/manager/overview')->assertOk()->assertJsonStructure(['available', 'waste_rate', 'daily']);
    }

    public function test_each_overview_figure_opens_its_rows_for_the_managers_facility_only(): void
    {
        $manager = $this->staff('Blood Bank Manager', $this->bank);
        $this->staff('Nurse', $this->bank);
        $this->staff('Nurse', $this->other);

        foreach (['available', 'belowThreshold', 'expiring', 'today', 'donations30', 'transfused30', 'wasteRate'] as $key) {
            $this->as($manager)->getJson("/api/manager/overview/{$key}")->assertOk();
        }
        $staff = $this->as($manager)->getJson('/api/manager/overview/staff')->assertOk()->json();
        $this->assertCount(2, $staff);   // the manager and the nurse of this facility, not the other one
        $this->as($manager)->getJson('/api/manager/overview/unknown')->assertNotFound();
    }

    public function test_overview_splits_reserved_and_under_testing_and_counts_waste_by_reason(): void
    {
        $manager = $this->staff('Blood Bank Manager', $this->bank);
        $this->bag($this->bank, 'Reserved', '2026-11-01 09:30');
        $this->bag($this->bank, 'Under Testing', '2026-11-07 09:30');
        $this->bag($this->bank, 'Expired', '2026-09-25 09:30');
        $this->bag($this->bank, 'Discarded', '2026-11-01 09:30')->update(['Rejection_Reason' => 'Positive screening: HBV']);
        $this->bag($this->bank, 'Discarded', '2026-11-01 09:30')->update(['Rejection_Reason' => 'Damaged in transfer: Seal broken']);

        $this->as($manager)->getJson('/api/manager/overview')->assertOk()
            ->assertJson(['reserved' => 1, 'under_testing' => 1, 'waste_reasons' => ['expired' => 1, 'screening' => 1, 'transport' => 1, 'defect' => 0]]);
        $this->as($manager)->getJson('/api/manager/overview/reserved')->assertJsonCount(1);
        $reasons = collect($this->as($manager)->getJson('/api/manager/overview/wasteRate')->json())->pluck('reason')->sort()->values()->all();
        $this->assertSame(['expired', 'screening', 'transport'], $reasons);
    }

    public function test_manager_creates_staff_of_the_facility_and_the_admin_creates_a_manager_and_a_ministry_account(): void
    {
        $manager = $this->staff('Blood Bank Manager', $this->bank);
        $admin = $this->staff('System Admin', null);
        $person = fn (string $user) => ['full_name' => "New {$user}", 'email' => "{$user}@test.sy", 'username' => $user];

        $nurse = $this->as($manager)->postJson('/api/accounts/staff', $person('nurse77') + ['role' => 'nurse'])->assertCreated()
            ->assertJson(['role' => 'nurse', 'facility' => 'Damascus Blood Bank'])->json();
        $this->as($manager)->postJson('/api/accounts/staff', $person('boss77') + ['role' => 'manager'])->assertStatus(422);   // not their role to give
        $this->as($manager)->postJson('/api/accounts/staff', $person('x77') + ['role' => 'lab', 'facility_id' => $this->other->Facility_ID])->assertStatus(422);
        $this->as($manager)->postJson('/api/accounts/staff', $person('nurse77') + ['role' => 'nurse'])->assertStatus(422);   // username taken

        $this->as($admin)->postJson('/api/accounts/staff', $person('homsboss') + ['role' => 'manager'])->assertStatus(422)->assertJsonValidationErrors('facility_id');
        $this->as($admin)->postJson('/api/accounts/staff', $person('homsboss') + ['role' => 'manager', 'facility_id' => $this->other->Facility_ID])
            ->assertCreated()->assertJson(['facility' => 'Homs Hospital']);
        $this->as($admin)->postJson('/api/accounts/staff', $person('moh1') + ['role' => 'ministry'])->assertCreated()->assertJson(['facility' => null]);

        // the temporary password works once and opens the setup screen
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/auth/staff/login', ['username' => 'nurse77', 'password' => $nurse['temporary_password']])
            ->assertOk()->assertJson(['setup_required' => true]);
        $log = SystemLog::where(['Action' => 'staff.created', 'Staff_ID' => $manager->Staff_ID])->first();
        $this->assertArrayNotHasKey('Password_Hash', $log->Details);
    }

    public function test_freezing_a_facility_ends_its_staff_sessions_and_blocks_their_login(): void
    {
        $admin = $this->staff('System Admin', null);
        $nurse = $this->staff('Nurse', $this->other);
        $nurse->createToken('phone', ['*']);

        $this->as($admin)->postJson("/api/admin/facilities/{$this->other->Facility_ID}/status", ['status' => 'Frozen'])->assertOk();
        $this->assertSame(0, $nurse->tokens()->count());
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/auth/staff/login', ['username' => $nurse->Username, 'password' => 'Secret123456'])->assertForbidden();

        $this->as($admin)->postJson("/api/admin/facilities/{$this->other->Facility_ID}/status", ['status' => 'Active'])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/auth/staff/login', ['username' => $nurse->Username, 'password' => 'Secret123456'])->assertOk();
    }

    public function test_admin_reads_the_central_audit_trail_of_every_facility(): void
    {
        $admin = $this->staff('System Admin', null);
        $manager = $this->staff('Blood Bank Manager', $this->bank);
        $this->as($manager)->putJson('/api/manager/thresholds', ['thresholds' => [['blood_type' => 'O-', 'product' => 'RBC', 'min_units' => 6]]]);
        $this->as($admin)->postJson("/api/admin/facilities/{$this->other->Facility_ID}/status", ['status' => 'Frozen']);

        $this->as($admin)->getJson('/api/admin/logs')->assertOk()->assertJsonPath('total', 2)
            ->assertJsonPath('items.0.action', 'facility.updated')->assertJsonPath('items.1.facility', 'Damascus Blood Bank');
        $this->as($admin)->getJson("/api/admin/logs?facility_id={$this->bank->Facility_ID}")->assertJsonPath('total', 1);
        $this->as($admin)->getJson('/api/admin/logs?q=safety')->assertJsonPath('items.0.role', 'manager');
        $this->as($manager)->getJson('/api/admin/logs')->assertForbidden();
    }

    public function test_an_institution_registers_and_the_admin_approval_creates_it_with_its_admin_account(): void
    {
        $admin = $this->staff('System Admin', null);
        $mazzeh = Location::forceCreate(['Name' => 'Al-Mazzeh', 'Level' => 'City', 'Parent_ID' => $this->city->Location_ID, 'Latitude' => 33.5, 'Longitude' => 36.25]);
        $form = ['name' => 'Syrian Virtual University', 'type' => 'University', 'member_size' => 4000, 'location_id' => $mazzeh->Location_ID,
            'contact_name' => 'Lina Saleh', 'contact_email' => 'lina@svu.sy', 'username' => 'svu.admin'];

        $this->postJson('/api/institutions/register', $form)->assertCreated();
        $this->postJson('/api/institutions/register', $form)->assertStatus(422);   // the same request is already pending
        $id = $this->as($admin)->getJson('/api/admin/institution-requests')->assertOk()->assertJsonPath('0.status', 'Pending')->json('0.id');

        $done = $this->as($admin)->postJson("/api/admin/institution-requests/{$id}/approve")->assertOk()
            ->assertJson(['role' => 'institution', 'institution' => 'Syrian Virtual University'])->json();
        $uni = Institution::where('Name', 'Syrian Virtual University')->first();
        $this->assertSame([4000, $this->city->Location_ID, $done['join_code']], [$uni->Member_Size, $uni->Location_ID, $uni->Join_Code]);   // stored as its governorate
        $this->as($admin)->postJson("/api/admin/institution-requests/{$id}/reject", ['note' => 'late'])->assertStatus(422);   // already reviewed

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/auth/staff/login', ['username' => 'svu.admin', 'password' => $done['temporary_password']])->assertOk()->assertJson(['setup_required' => true]);
        $this->as($this->staff('Blood Bank Manager', $this->bank))->getJson('/api/admin/institution-requests')->assertForbidden();
    }

    public function test_ministry_finds_where_the_rare_blood_types_are(): void
    {
        $ministry = $this->staff('Ministry Official', null);
        $this->bag($this->bank, 'Available', '2026-11-01 09:30', 'O-');
        $this->bag($this->bank, 'Available', '2026-11-02 09:30', 'O-');
        $this->bag($this->other, 'Available', '2026-11-03 09:30', 'AB-');
        $this->bag($this->other, 'Available', '2026-11-03 09:30', 'A+');   // common type: not listed by default
        $this->bag($this->bank, 'Expired', '2026-08-01 09:30', 'O-');

        $rows = $this->as($ministry)->getJson('/api/ministry/rare-stock')->assertOk()->json();
        $this->assertSame([['Damascus Blood Bank', 'O-', 2], ['Homs Hospital', 'AB-', 1]], array_map(fn ($r) => [$r['facility'], $r['blood_type'], $r['total']], $rows));
        $this->as($ministry)->getJson('/api/ministry/rare-stock?blood_type=A%2B')->assertOk()->assertJsonCount(1)->assertJsonPath('0.facility', 'Homs Hospital');
    }

    public function test_ministry_launches_a_national_call_for_a_facility_and_can_close_it(): void
    {
        $ministry = $this->staff('Ministry Official', null);
        $call = $this->as($ministry)->postJson('/api/emergency/national/calls', ['facility_id' => $this->other->Facility_ID, 'scope' => 'National',
            'blood_type' => 'AB-', 'product' => 'RBC', 'urgency' => 'Critical', 'target' => 20])
            ->assertCreated()->assertJson(['scope' => 'National', 'radius_km' => 500, 'facility' => 'Homs Hospital'])->json();
        $this->assertSame($ministry->Staff_ID, EmergencyCall::find($call['id'])->Created_By);
        $this->as($ministry)->postJson('/api/emergency/national/calls', ['facility_id' => 9999, 'scope' => 'National',
            'blood_type' => 'AB-', 'product' => 'RBC', 'urgency' => 'Critical', 'target' => 20])->assertStatus(422);
        $this->as($ministry)->getJson('/api/emergency/national/calls')->assertOk()->assertJsonPath('0.facility', 'Homs Hospital');
        $this->as($ministry)->postJson("/api/emergency/national/calls/{$call['id']}/close")->assertOk()->assertJson(['status' => 'Closed']);
        $this->as($this->staff('Blood Bank Manager', $this->bank))->getJson('/api/emergency/national/calls')->assertForbidden();
    }

    public function test_ministry_sees_national_stock_waste_trend_facilities_and_a_bag_lifecycle_without_donor_identity(): void
    {
        $ministry = $this->staff('Ministry Official', null);
        $this->bag($this->bank, 'Available', '2026-11-01 09:30');
        $this->bag($this->bank, 'Expired', '2026-08-01 09:30');
        $this->bag($this->other, 'Transfused', '2025-03-01 09:30');
        $traced = $this->bag($this->bank, 'Discarded', '2026-10-20 09:30');
        DB::table('safety_threshold')->insert(['Facility_ID' => $this->other->Facility_ID, 'Blood_Type' => 'O-', 'Product_Type' => 'RBC', 'Min_Units' => 3]);

        $this->as($ministry)->getJson('/api/ministry/overview')->assertOk()
            ->assertJsonFragment(['blood_type' => 'O-', 'rbc' => 1, 'total' => 1, 'reserved' => 0, 'under_testing' => 0, 'eligible_donors' => 1, 'rare' => true])
            ->assertJsonPath('waste_reasons.expired', 1)
            ->assertJsonPath('shortages', 1);
        $trend = collect($this->as($ministry)->getJson('/api/ministry/waste-trend')->assertOk()->json())->keyBy('year');
        $this->assertSame(['total' => 3, 'expired' => 1, 'discarded' => 1], array_intersect_key($trend['2026'], array_flip(['total', 'expired', 'discarded'])));
        $this->assertSame(1, $trend['2025']['transfused']);
        $this->as($ministry)->getJson('/api/ministry/facilities')->assertOk()->assertJsonFragment(['name' => 'Homs Hospital', 'shortages' => 1]);

        $unit = $this->as($ministry)->getJson("/api/ministry/units/{$traced->Barcode}")->assertOk()->assertJson(['status' => 'Discarded']);
        $this->assertSame(['collected', 'discarded'], collect($unit['events'])->pluck('event')->all());
        $this->assertStringNotContainsString('Sara', $unit->getContent());
        $this->as($this->staff('Nurse', $this->bank))->getJson('/api/ministry/overview')->assertForbidden();
    }

    public function test_admin_freezes_a_facility_and_it_takes_no_more_bookings(): void
    {
        $admin = $this->staff('System Admin', null);
        $this->as($admin)->postJson("/api/admin/facilities/{$this->other->Facility_ID}/status", ['status' => 'Frozen'])->assertOk();
        $this->assertSame('Frozen', $this->other->refresh()->Status);
        $this->assertTrue(SystemLog::where(['Action' => 'facility.updated', 'Staff_ID' => $admin->Staff_ID])->exists());

        $this->as($admin)->postJson('/api/admin/facilities', ['name' => 'Tartus Center', 'type' => 'Collection Center',
            'location_id' => $this->city->Location_ID, 'latitude' => 34.89, 'longitude' => 35.88, 'beds' => 6])->assertCreated();
        $this->as($admin)->getJson('/api/admin/facilities')->assertOk()->assertJsonCount(3);
    }

    public function test_institution_portal_shows_aggregates_only_ranks_by_city_and_per_member_and_renews_its_code(): void
    {
        $admin = $this->staff('Institution Admin', null);
        $aleppo = Location::forceCreate(['Name' => 'Aleppo', 'Level' => 'Region', 'Latitude' => 36.2, 'Longitude' => 37.16]);
        $uni = Institution::forceCreate(['Name' => 'Damascus University', 'Type' => 'University', 'Join_Code' => '7F3NZ9', 'Member_Size' => 100,
            'Location_ID' => $this->city->Location_ID, 'Admin_ID' => $admin->Staff_ID, 'Total_Points' => 500, 'Total_Donations' => 5]);
        Institution::forceCreate(['Name' => 'Aleppo University', 'Type' => 'University', 'Join_Code' => 'RR2S3N', 'Member_Size' => 7000,
            'Location_ID' => $aleppo->Location_ID, 'Total_Points' => 900, 'Total_Donations' => 9]);
        Institution::forceCreate(['Name' => 'Damascus Company', 'Type' => 'Company', 'Join_Code' => 'KK7P2Q', 'Member_Size' => 50,
            'Location_ID' => $this->city->Location_ID, 'Total_Points' => 700, 'Total_Donations' => 7]);
        $bag = $this->bag($this->bank, 'Available', '2026-11-01 09:30');
        $donor = Donor::forceCreate(['National_ID' => '01888888888', 'Full_Name' => 'Omar Al-Khatib', 'Phone' => '+963933888888', 'Blood_Type' => 'A+',
            'Gender' => 'Male', 'DOB' => '1999-01-01', 'Location_ID' => $this->city->Location_ID, 'Medical_Status' => 'Eligible', 'Consent_Flag' => true,
            'Is_Ambassador' => false, 'Points_Balance' => 100, 'Level' => 'Bronze', 'Institution_ID' => $uni->Institution_ID]);
        DB::table('reward')->insert(['Donor_ID' => $donor->Donor_ID, 'Institution_ID' => $uni->Institution_ID, 'Points' => 100, 'Multiplier' => 1,
            'Reason' => 'Completed donation', 'Source_Type' => 'Appointment', 'Source_ID' => $bag->Appointment_ID, 'Created_At' => now()]);

        $res = $this->as($admin)->getJson('/api/institution/overview')->assertOk()
            ->assertJson(['join_code' => '7F3NZ9', 'members' => 1, 'points_this_year' => 100, 'bags_donated' => 1, 'city' => 'Damascus',
                'rank' => 3, 'city_rank' => 2, 'points_per_member' => 5, 'ratio_rank' => 2])   // 500 / 100 members, after 700 / 50
            ->assertJsonPath('leaderboard.0.name', 'Aleppo University');
        $this->assertStringNotContainsString('Omar', $res->getContent());   // aggregated only: no member is named

        $code = $this->as($admin)->postJson('/api/institution/join-code')->assertOk()->json('join_code');
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{6}$/', $code);
        $this->assertSame($code, $uni->refresh()->Join_Code);
    }
}
