<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Donor;
use App\Models\Facility;
use App\Models\Location;
use App\Models\RecoveryPeriodRule;
use App\Models\Role;
use App\Models\Staff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\EmergencyNotification\Models\EmergencyCall;
use Modules\EmergencyNotification\Models\EmergencyResponse;
use Modules\EmergencyNotification\Models\Notification;
use Modules\EmergencyNotification\Models\NotificationPreference;
use Tests\TestCase;

/** Week 4: Launch Emergency Call -> service 3 batches -> donors accept (emergency appointment) -> fulfilled. */
class EmergencyFlowTest extends TestCase
{
    use RefreshDatabase;

    private const OK_ANSWERS = [
        'feeling_well' => true, 'weight_over_50kg' => true, 'recent_illness_14d' => false, 'tattoo_or_piercing_6m' => false,
        'travel_malaria_area_12m' => false, 'chronic_disease' => false, 'pregnant_or_breastfeeding' => false, 'medications' => false,
    ];

    private Facility $hospital;

    private Location $city;

    private Location $farCity;

    private Staff $manager;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-08 10:00:00');   // Sunday morning
        $this->city = Location::forceCreate(['Name' => 'Daraa', 'Level' => 'City', 'Latitude' => 32.62, 'Longitude' => 36.10]);
        $this->farCity = Location::forceCreate(['Name' => 'Aleppo', 'Level' => 'City', 'Latitude' => 36.20, 'Longitude' => 37.16]);
        $this->hospital = Facility::forceCreate(['Name' => 'Daraa National Hospital', 'Type' => 'Hospital', 'Location_ID' => $this->city->Location_ID,
            'Latitude' => 32.62, 'Longitude' => 36.10, 'Bed_Count' => 260, 'Status' => 'Active']);
        foreach (['2026-11-08', '2026-11-09'] as $day) {
            DB::table('shift_capacity')->insert(['Facility_ID' => $this->hospital->Facility_ID, 'Shift_Date' => $day,
                'Shift_Start' => '08:00:00', 'Shift_End' => '14:00:00', 'Beds_Count' => 4, 'Nurses_Count' => 2]);
        }
        RecoveryPeriodRule::forceCreate(['Donation_Type' => 'Whole Blood', 'Gender' => 'Male', 'Days_Required' => 90]);
        $this->manager = Staff::forceCreate([
            'Facility_ID' => $this->hospital->Facility_ID, 'Full_Name' => 'Manager', 'Email' => 'm@test.sy', 'Username' => 'manager1',
            'Password_Hash' => 'Secret123456', 'Role_ID' => Role::firstOrCreate(['Role_Name' => 'Blood Bank Manager'])->Role_ID,
            'Is_Default_Password' => false, 'Is_Active' => true, 'Two_Factor_Enabled' => true,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function donor(array $attributes = []): Donor
    {
        static $n = 0;
        $n++;

        return Donor::forceCreate($attributes + [
            'National_ID' => sprintf('0300000%04d', $n), 'Full_Name' => "Donor {$n}", 'Phone' => sprintf('+96395500%04d', $n),
            'Blood_Type' => 'O-', 'Gender' => 'Male', 'DOB' => '1995-05-05', 'Location_ID' => $this->city->Location_ID,
            'Medical_Status' => 'Eligible', 'Consent_Flag' => true, 'Is_Ambassador' => false, 'Points_Balance' => 0, 'Level' => 'Bronze',
        ]);
    }

    private function asUser($user, array $abilities = ['*']): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('t', $abilities)->plainTextToken);
    }

    private function launch(int $target = 2, string $type = 'O-')
    {
        return $this->asUser($this->manager)->postJson('/api/emergency/calls', [
            'scope' => 'Hospital', 'blood_type' => $type, 'product' => 'RBC', 'urgency' => 'Critical', 'target' => $target,
        ]);
    }

    public function test_launch_notifies_ranked_nearby_donors_at_once_and_respects_preferences(): void
    {
        $near = collect(range(1, 3))->map(fn () => $this->donor());
        $far = $this->donor(['Location_ID' => $this->farCity->Location_ID]);
        $otherType = $this->donor(['Blood_Type' => 'A+']);
        $resting = $this->donor(['Next_Eligibility_Date' => '2026-12-01']);
        $optedOut = $this->donor();
        $sleeping = $this->donor();
        NotificationPreference::create(['Donor_ID' => $optedOut->Donor_ID, 'Emergency_Enabled' => false]);
        NotificationPreference::create(['Donor_ID' => $sleeping->Donor_ID, 'Emergency_Enabled' => true, 'Quiet_Start' => '08:00', 'Quiet_End' => '12:00']);

        $this->launch()->assertCreated()->assertJson(['status' => 'In Progress', 'radius_km' => 10, 'accepted' => 0, 'notified' => 3])
            ->assertJsonPath('batches.0.batch', 1);

        $notified = EmergencyResponse::pluck('Donor_ID')->sort()->values()->all();
        $this->assertSame($near->pluck('Donor_ID')->sort()->values()->all(), $notified);
        foreach ([$far, $otherType, $resting, $optedOut, $sleeping] as $skipped) {
            $this->assertNotContains($skipped->Donor_ID, $notified);
        }
        $this->assertSame(3, Notification::where('Type', 'Emergency')->count());
        $this->assertNotNull(EmergencyResponse::value('Rank_Score'));   // service 3 score kept for later analysis
        $this->launch()->assertStatus(422)->assertJsonValidationErrors('blood_type');   // one open call per type
    }

    public function test_accepting_books_an_emergency_appointment_and_the_call_closes_at_the_target(): void
    {
        $donors = collect(range(1, 3))->map(fn () => $this->donor());
        Appointment::forceCreate(['Donor_ID' => $donors[0]->Donor_ID, 'Facility_ID' => $this->hospital->Facility_ID, 'Donation_Type' => 'Whole Blood',
            'Scheduled_Time' => '2026-11-09 13:00', 'Duration' => 30, 'QR_Token' => 'routine', 'Status' => 'Scheduled', 'Is_Emergency' => false]);
        $call = EmergencyCall::find($this->launch()->json('id'));
        $responseOf = fn (Donor $d) => EmergencyResponse::where('Donor_ID', $d->Donor_ID)->value('Response_ID');

        $this->asUser($donors[0], [])->getJson('/api/donor/emergencies')->assertOk()
            ->assertJsonPath('0.facility', 'Daraa National Hospital')->assertJsonPath('0.response', 'Pending');

        $res = $this->asUser($donors[0], [])->postJson('/api/donor/emergencies/'.$responseOf($donors[0]), ['accept' => true, 'self_assessment' => self::OK_ANSWERS])
            ->assertOk()->assertJson(['accepted' => true]);
        $appointment = Appointment::find($res['appointment']['appointment_id']);
        $this->assertTrue($appointment->Is_Emergency);
        $this->assertSame($call->Emergency_ID, $appointment->Emergency_ID);
        $this->assertSame('2026-11-08 10:30', $appointment->Scheduled_Time->format('Y-m-d H:i'));   // the earliest free time today
        $this->assertSame('Cancelled', Appointment::where('QR_Token', 'routine')->value('Status'));   // replaced by the emergency one

        $this->asUser($donors[1], [])->postJson('/api/donor/emergencies/'.$responseOf($donors[1]), ['accept' => false])->assertOk()->assertJson(['accepted' => false]);
        $this->asUser($donors[2], [])->postJson('/api/donor/emergencies/'.$responseOf($donors[2]), ['accept' => true, 'self_assessment' => ['chronic_disease' => true] + self::OK_ANSWERS])
            ->assertStatus(422)->assertJsonValidationErrors('self_assessment');   // the same health questions as a normal booking
        $waiting = $this->donor();   // notified in a later batch, has not answered yet
        EmergencyResponse::create(['Emergency_ID' => $call->Emergency_ID, 'Donor_ID' => $waiting->Donor_ID, 'Batch_No' => 2, 'Response' => 'Pending', 'Notified_At' => now()]);
        $this->asUser($donors[2], [])->postJson('/api/donor/emergencies/'.$responseOf($donors[2]), ['accept' => true, 'self_assessment' => self::OK_ANSWERS])->assertOk();

        $call->refresh();
        $this->assertSame([2, 'Fulfilled'], [$call->Accepted_Count, $call->Status]);
        $this->assertSame(1, Notification::where(['Donor_ID' => $waiting->Donor_ID, 'Title' => 'شكراً لك!'])->count());   // no answer yet: thanked
        $this->assertSame(0, Notification::whereIn('Donor_ID', $donors->pluck('Donor_ID'))->where('Title', 'شكراً لك!')->count());
        $this->asUser($donors[1], [])->postJson('/api/donor/emergencies/'.$responseOf($donors[1]), ['accept' => true, 'self_assessment' => self::OK_ANSWERS])
            ->assertStatus(422)->assertJsonValidationErrors('response');   // enough donors already
        $this->asUser($this->manager)->getJson('/api/emergency/calls')->assertOk()->assertJsonPath('0.accepted', 2)->assertJsonPath('0.declined', 1);
    }

    public function test_nurse_finds_a_walk_in_donor_and_checks_them_in_for_the_open_call_outside_the_capacity(): void
    {
        $call = EmergencyCall::find($this->launch(1)->json('id'));   // nobody notified: no donor nearby yet
        $walkIn = $this->donor(['Phone' => '+963955123456']);
        $wrongType = $this->donor(['Blood_Type' => 'A+']);
        $nurse = Staff::forceCreate([
            'Facility_ID' => $this->hospital->Facility_ID, 'Full_Name' => 'Nurse', 'Email' => 'n@test.sy', 'Username' => 'nurse1',
            'Password_Hash' => 'Secret123456', 'Role_ID' => Role::firstOrCreate(['Role_Name' => 'Nurse'])->Role_ID,
            'Is_Default_Password' => false, 'Is_Active' => true, 'Two_Factor_Enabled' => true,
        ]);

        $this->asUser($nurse)->getJson('/api/emergency/open')->assertOk()->assertJsonPath('0.id', $call->Emergency_ID);
        $this->asUser($nurse)->getJson('/api/nurse/donors?q=0955 123 456')->assertOk()->assertJson(['id' => $walkIn->Donor_ID, 'eligible' => true]);
        $this->asUser($nurse)->getJson("/api/nurse/donors?q={$wrongType->National_ID}")->assertOk()->assertJson(['id' => $wrongType->Donor_ID]);
        $this->asUser($nurse)->getJson('/api/nurse/donors?q=0999999999')->assertNotFound();

        $this->asUser($nurse)->postJson('/api/emergency/walk-in', ['emergency_id' => $call->Emergency_ID, 'donor_id' => $wrongType->Donor_ID])
            ->assertStatus(422)->assertJsonValidationErrors('donor_id');   // the call needs O-
        $res = $this->asUser($nurse)->postJson('/api/emergency/walk-in', ['emergency_id' => $call->Emergency_ID, 'donor_id' => $walkIn->Donor_ID])
            ->assertCreated()->json();

        $appointment = Appointment::find($res['appointment_id']);
        $this->assertSame(['Checked In', true, $call->Emergency_ID, $nurse->Staff_ID], [$appointment->Status, $appointment->Is_Emergency, $appointment->Emergency_ID, $appointment->Nurse_ID]);
        $this->assertSame([1, 'Fulfilled'], [$call->refresh()->Accepted_Count, $call->Status]);
        $this->assertSame('Accepted', EmergencyResponse::where('Donor_ID', $walkIn->Donor_ID)->value('Response'));
        $this->asUser($nurse)->postJson('/api/emergency/walk-in', ['emergency_id' => $call->Emergency_ID, 'donor_id' => $this->donor()->Donor_ID])
            ->assertStatus(422)->assertJsonValidationErrors('emergency_id');   // the call is no longer open
        $this->asUser($this->manager)->postJson('/api/emergency/walk-in', ['emergency_id' => $call->Emergency_ID, 'donor_id' => 1])->assertForbidden();
    }

    public function test_next_batch_after_the_wait_widens_the_radius_when_nobody_is_left_and_the_manager_can_close(): void
    {
        $this->donor();
        $call = EmergencyCall::find($this->launch(5)->json('id'));
        $this->artisan('qatra:emergency-batches')->assertSuccessful();
        $this->assertSame(1, $call->refresh()->Current_Batch);   // too early: still waiting for the first batch

        Carbon::setTestNow('2026-11-08 10:31:00');
        $this->artisan('qatra:emergency-batches')->assertSuccessful();
        $this->assertSame('No Response', EmergencyResponse::value('Response'));   // the silent donor is counted as such
        $this->assertSame(15, $call->refresh()->Radius_KM);   // nobody new within 10 km: the next batch looks further

        $this->asUser($this->manager)->postJson("/api/emergency/calls/{$call->Emergency_ID}/close")->assertOk()->assertJson(['status' => 'Closed']);
        $this->asUser($this->donor(), [])->postJson('/api/emergency/calls', [])->assertForbidden();   // donors cannot launch
    }

    public function test_donor_turns_calls_off_and_sets_quiet_hours(): void
    {
        $donor = $this->asUser($this->donor(), []);
        $donor->getJson('/api/donor/notification-preferences')->assertOk()->assertJson(['emergency_enabled' => true, 'quiet_start' => null]);
        $donor->putJson('/api/donor/notification-preferences', ['emergency_enabled' => true, 'quiet_start' => '23:00', 'quiet_end' => '07:00'])
            ->assertOk()->assertJson(['quiet_start' => '23:00', 'quiet_end' => '07:00']);
        $pref = NotificationPreference::first();
        $this->assertTrue($pref->isQuietAt(Carbon::parse('2026-11-08 02:00')));   // across midnight
        $this->assertFalse($pref->isQuietAt(Carbon::parse('2026-11-08 10:00')));
    }

    public function test_the_module_has_no_foreign_key_to_the_core_and_never_uses_core_models(): void
    {
        $moduleTables = ['emergency_call', 'emergency_response', 'notification', 'device_token', 'notification_preference'];
        $files = collect(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('Modules/EmergencyNotification'))))
            ->filter(fn ($f) => $f->isFile() && $f->getExtension() === 'php');
        foreach ($files as $file) {
            $code = file_get_contents($file->getPathname());
            $this->assertStringNotContainsString('App\\Models', $code, $file->getFilename());
            preg_match_all("/->on\\('(\\w+)'\\)/", $code, $m);
            $this->assertEmpty(array_diff($m[1], $moduleTables), "{$file->getFilename()} points to a core table");
        }
    }
}
