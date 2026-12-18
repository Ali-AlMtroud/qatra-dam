<?php

namespace Tests\Feature;

use App\Events\DonationEvent;
use App\Models\Appointment;
use App\Models\BloodUnit;
use App\Models\DeferralRecord;
use App\Models\Donor;
use App\Models\Facility;
use App\Models\Location;
use App\Models\RecoveryPeriodRule;
use App\Models\Role;
use App\Models\Staff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Modules\EmergencyNotification\Models\Notification;
use Tests\TestCase;

/** The whole week-2 journey: book -> QR check-in -> vitals -> blood draw -> laboratory. */
class DonationFlowTest extends TestCase
{
    use RefreshDatabase;

    private const OK_ANSWERS = [
        'feeling_well' => true, 'weight_over_50kg' => true, 'recent_illness_14d' => false,
        'tattoo_or_piercing_6m' => false, 'travel_malaria_area_12m' => false, 'chronic_disease' => false,
        'pregnant_or_breastfeeding' => false, 'medications' => false,
    ];

    private Facility $bank;

    private Facility $other;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-08 07:00:00');   // Sunday morning
        $city = Location::forceCreate(['Name' => 'Al-Mazzeh', 'Level' => 'City', 'Latitude' => 33.5, 'Longitude' => 36.27]);
        $this->bank = Facility::forceCreate(['Name' => 'Damascus Blood Bank', 'Type' => 'Blood Bank', 'Location_ID' => $city->Location_ID,
            'Latitude' => 33.51, 'Longitude' => 36.28, 'Bed_Count' => 40, 'Status' => 'Active']);
        $this->other = Facility::forceCreate(['Name' => 'Other Hospital', 'Type' => 'Hospital', 'Location_ID' => $city->Location_ID,
            'Latitude' => 33.52, 'Longitude' => 36.29, 'Bed_Count' => 300, 'Status' => 'Active']);
        foreach (['2026-11-08', '2026-11-09'] as $day) {
            DB::table('shift_capacity')->insert(['Facility_ID' => $this->bank->Facility_ID, 'Shift_Date' => $day,
                'Shift_Start' => '08:00:00', 'Shift_End' => '14:00:00', 'Beds_Count' => 1, 'Nurses_Count' => 2]);
        }
        foreach ([['Whole Blood', 'Male', 90], ['Whole Blood', 'Female', 120]] as [$type, $gender, $days]) {
            RecoveryPeriodRule::forceCreate(['Donation_Type' => $type, 'Gender' => $gender, 'Days_Required' => $days]);
        }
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
            'National_ID' => "0100000000{$n}", 'Full_Name' => "Donor {$n}", 'Phone' => sprintf('+96393300%04d', $n),
            'Blood_Type' => 'O+', 'Gender' => 'Male', 'DOB' => '1995-05-05', 'Location_ID' => $this->bank->Location_ID,
            'Medical_Status' => 'Eligible', 'Consent_Flag' => true, 'Is_Ambassador' => false, 'Points_Balance' => 0, 'Level' => 'Bronze',
        ]);
    }

    private function staff(string $role, Facility $facility): Staff
    {
        static $n = 0;
        $n++;

        return Staff::forceCreate([
            'Facility_ID' => $facility->Facility_ID, 'Full_Name' => "{$role} {$n}", 'Email' => "s{$n}@test.sy", 'Username' => "staff{$n}",
            'Password_Hash' => 'Secret123456', 'Role_ID' => Role::firstOrCreate(['Role_Name' => $role])->Role_ID,
            'Is_Default_Password' => false, 'Is_Active' => true, 'Two_Factor_Enabled' => true,
        ]);
    }

    private function as($user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('t')->plainTextToken);
    }

    private function book(Donor $donor, string $time = '2026-11-09 09:00', array $answers = self::OK_ANSWERS)
    {
        return $this->as($donor)->postJson('/api/donor/appointments', [
            'facility_id' => $this->bank->Facility_ID, 'donation_type' => 'Whole Blood',
            'scheduled_time' => $time, 'self_assessment' => $answers,
        ]);
    }

    // ------------------------------------------------------------------ booking

    public function test_donor_sees_free_times_and_books_with_a_qr_code_and_a_confirmation(): void
    {
        $donor = $this->donor();
        $slots = $this->as($donor)->getJson('/api/donor/slots?facility_id='.$this->bank->Facility_ID.'&date=2026-11-09&donation_type=Whole%20Blood')
            ->assertOk()->json();
        $this->assertSame('08:00', $slots[0]['time']);
        $this->assertSame('13:30', end($slots)['time']);   // the last 30-minute donation ends at 14:00

        $res = $this->book($donor)->assertCreated()->assertJson(['status' => 'Scheduled', 'scheduled_time' => '2026-11-09 09:00']);
        $this->assertSame(40, strlen($res['qr_token']));
        $this->assertSame('Reminder', Notification::where('Donor_ID', $donor->Donor_ID)->value('Type'));   // confirmation push
    }

    public function test_the_last_bed_cannot_be_booked_twice(): void
    {
        $this->book($this->donor())->assertCreated();
        $this->book($this->donor())->assertStatus(422)->assertJsonValidationErrors('scheduled_time');
        $this->book($this->donor(), '2026-11-09 09:30')->assertCreated();   // the next time is free again
    }

    public function test_booking_is_refused_for_failed_self_assessment_ineligible_donor_and_second_appointment(): void
    {
        $this->book($this->donor(), answers: ['tattoo_or_piercing_6m' => true] + self::OK_ANSWERS)
            ->assertStatus(422)->assertJsonValidationErrors('self_assessment');

        $this->book($this->donor(['Next_Eligibility_Date' => '2026-12-01']))
            ->assertStatus(422)->assertJsonValidationErrors('eligibility');

        $donor = $this->donor();
        $this->book($donor)->assertCreated();
        $this->book($donor, '2026-11-09 11:00')->assertStatus(422)->assertJsonValidationErrors('facility_id');
    }

    public function test_donor_reschedules_and_cancels(): void
    {
        $donor = $this->donor();
        $id = $this->book($donor)['id'];
        $this->as($donor)->patchJson("/api/donor/appointments/{$id}", ['scheduled_time' => '2026-11-09 10:00'])
            ->assertOk()->assertJson(['scheduled_time' => '2026-11-09 10:00']);
        $this->as($donor)->postJson("/api/donor/appointments/{$id}/cancel")->assertNoContent();
        $this->assertSame('Cancelled', Appointment::find($id)->Status);
        $this->book($donor, '2026-11-09 10:00')->assertCreated();   // the freed time can be booked again
    }

    public function test_a_chronic_disease_answer_stops_the_booking(): void
    {
        $this->book($this->donor(), answers: ['chronic_disease' => true] + self::OK_ANSWERS)
            ->assertStatus(422)->assertJsonValidationErrors('self_assessment');
    }

    public function test_changes_are_refused_less_than_24_hours_before_the_appointment(): void
    {
        $donor = $this->donor();
        $soon = $this->book($donor, '2026-11-08 09:00')->assertCreated()->assertJson(['changeable' => false]);
        $this->as($donor)->postJson("/api/donor/appointments/{$soon['id']}/cancel")->assertStatus(422)->assertJsonValidationErrors('appointment');
        $this->as($donor)->patchJson("/api/donor/appointments/{$soon['id']}", ['scheduled_time' => '2026-11-09 10:00'])->assertStatus(422);
        $this->assertSame('Scheduled', Appointment::find($soon['id'])->Status);
    }

    public function test_free_places_are_limited_by_the_nurses_on_duty_as_well_as_the_beds(): void
    {
        DB::table('shift_capacity')->where('Shift_Date', '2026-11-09')->update(['Beds_Count' => 6, 'Nurses_Count' => 1]);   // 1 nurse x 2 donors
        $slots = $this->as($this->donor())->getJson('/api/donor/slots?facility_id='.$this->bank->Facility_ID.'&date=2026-11-09&donation_type=Whole%20Blood')->json();
        $this->assertSame(2, $slots[0]['free']);

        $this->book($this->donor())->assertCreated();
        $this->book($this->donor())->assertCreated();
        $this->book($this->donor())->assertStatus(422)->assertJsonValidationErrors('scheduled_time');   // beds left, but no nurse
    }

    // ------------------------------------------------------------------ nurse

    private function bookedToday(Donor $donor): Appointment
    {
        $appointment = Appointment::find($this->book($donor, '2026-11-08 09:00')['id']);
        Carbon::setTestNow('2026-11-08 09:05:00');

        return $appointment;
    }

    public function test_nurse_of_another_facility_cannot_check_in_the_donor(): void
    {
        $appointment = $this->bookedToday($this->donor());
        $this->as($this->staff('Nurse', $this->other))->postJson('/api/nurse/check-in', ['qr_token' => $appointment->QR_Token])
            ->assertStatus(422)->assertJsonValidationErrors('qr_token');
    }

    public function test_low_hemoglobin_defers_the_donor_for_90_days(): void
    {
        $donor = $this->donor();
        $appointment = $this->bookedToday($donor);
        $nurse = $this->as($this->staff('Nurse', $this->bank));
        $nurse->postJson('/api/nurse/check-in', ['qr_token' => $appointment->QR_Token])
            ->assertOk()->assertJsonPath('donor.national_id', $donor->National_ID);

        $nurse->postJson("/api/nurse/appointments/{$appointment->Appointment_ID}/vitals", [
            'blood_pressure' => '120/80', 'hemoglobin' => 11.9, 'pulse' => 72, 'temperature' => 36.8,
        ])->assertOk()->assertJson(['deferred' => true, 'until' => '2027-02-06']);

        $this->assertSame('Clinical Deferral', $appointment->refresh()->Outcome);
        $this->assertSame('Temporary Deferral', $donor->refresh()->Medical_Status);
        $this->assertSame(1, DeferralRecord::where(['Donor_ID' => $donor->Donor_ID, 'Type' => 'Temporary'])->count());
    }

    public function test_full_draw_creates_two_bags_and_starts_the_recovery_period(): void
    {
        $donor = $this->donor();
        $appointment = $this->bookedToday($donor);
        $nurse = $this->as($this->staff('Nurse', $this->bank));
        $id = $appointment->Appointment_ID;

        $nurse->postJson('/api/nurse/check-in', ['qr_token' => $appointment->QR_Token])->assertOk();
        $nurse->postJson("/api/nurse/appointments/{$id}/start", ['bed_number' => 1])->assertStatus(422);   // vitals first
        $nurse->postJson("/api/nurse/appointments/{$id}/vitals", [
            'blood_pressure' => '118/76', 'hemoglobin' => 14.6, 'pulse' => 70, 'temperature' => 36.7,
        ])->assertOk()->assertJson(['deferred' => false]);
        $nurse->postJson("/api/nurse/appointments/{$id}/start", ['bed_number' => 1])->assertOk()->assertJson(['status' => 'In Progress']);
        $codes = $nurse->postJson("/api/nurse/appointments/{$id}/complete", [])->assertOk()->json('barcodes');

        $this->assertCount(2, $codes);   // whole blood -> red cells + plasma
        $this->assertSame(['RBC', 'Plasma'], BloodUnit::orderBy('Blood_Unit_ID')->pluck('Product_Type')->all());
        $this->assertSame('Collected', BloodUnit::first()->Status);   // Under Testing once the laboratory opens it
        $this->assertMatchesRegularExpression('/^QD261108[0-9A-F]{10}$/', $codes[0]);   // opaque label: no facility or appointment number
        $this->assertNotSame($codes[0], $codes[1]);
        $this->assertSame('2027-02-06', $donor->refresh()->Next_Eligibility_Date->toDateString());   // 90 days for men
        $this->assertSame('Completed', $appointment->refresh()->Status);
    }

    public function test_draw_records_its_start_warns_of_past_complications_alerts_the_lab_and_sterilizes_the_bed(): void
    {
        $donor = $this->donor();
        Appointment::forceCreate(['Donor_ID' => $donor->Donor_ID, 'Facility_ID' => $this->other->Facility_ID, 'Donation_Type' => 'Whole Blood',
            'Scheduled_Time' => '2026-03-12 10:00', 'Duration' => 30, 'QR_Token' => 'old', 'Status' => 'Completed', 'Is_Emergency' => false,
            'Outcome' => 'Complication', 'Complication_Notes' => 'Fainted']);
        $appointment = $this->bookedToday($donor);
        $next = Appointment::forceCreate(['Donor_ID' => $this->donor()->Donor_ID, 'Facility_ID' => $this->bank->Facility_ID, 'Donation_Type' => 'Whole Blood',
            'Scheduled_Time' => '2026-11-08 09:30', 'Duration' => 30, 'QR_Token' => 'next', 'Status' => 'Scheduled', 'Is_Emergency' => false]);
        $lab = $this->staff('Lab Technician', $this->bank);
        $nurse = $this->as($this->staff('Nurse', $this->bank));
        $vitals = ['blood_pressure' => '118/76', 'hemoglobin' => 14.6, 'pulse' => 70, 'temperature' => 36.7];
        $id = $appointment->Appointment_ID;

        $nurse->postJson('/api/nurse/check-in', ['qr_token' => $appointment->QR_Token])->assertOk()
            ->assertJsonPath('previous_complications.0', ['date' => '2026-03-12', 'notes' => 'Fainted']);   // seen at another facility
        $nurse->postJson("/api/nurse/appointments/{$id}/vitals", $vitals);
        $nurse->postJson("/api/nurse/appointments/{$id}/start", ['bed_number' => 1])->assertOk()->assertJson(['draw_started_at' => '09:05']);
        $nurse->getJson('/api/nurse/beds')->assertOk()->assertJson([['bed' => 1, 'state' => 'occupied']]);

        Carbon::setTestNow('2026-11-08 09:15:00');
        $nurse->postJson("/api/nurse/appointments/{$id}/complete", [])->assertOk();
        $this->assertSame(['Collected'], BloodUnit::distinct()->pluck('Status')->all());
        $this->assertSame(1, Notification::where(['Staff_ID' => $lab->Staff_ID, 'Title' => 'أكياس جديدة للفحص'])->count());
        $nurse->getJson('/api/nurse/beds')->assertJson([['bed' => 1, 'state' => 'sterilizing', 'ready_at' => '09:20:00', 'seconds_left' => 300]]);

        $nurse->postJson('/api/nurse/check-in', ['qr_token' => 'next']);
        $nurse->postJson("/api/nurse/appointments/{$next->Appointment_ID}/vitals", $vitals);
        $nurse->postJson("/api/nurse/appointments/{$next->Appointment_ID}/start", ['bed_number' => 1])
            ->assertStatus(422)->assertJsonValidationErrors('bed_number');   // 5 minutes of sterilization
        Carbon::setTestNow('2026-11-08 09:20:00');
        $nurse->postJson("/api/nurse/appointments/{$next->Appointment_ID}/start", ['bed_number' => 1])->assertOk();
    }

    public function test_unknown_blood_type_needs_the_bedside_grouping(): void
    {
        $appointment = $this->bookedToday($this->donor(['Blood_Type' => 'Unknown']));
        $nurse = $this->as($this->staff('Nurse', $this->bank));
        $id = $appointment->Appointment_ID;
        $nurse->postJson('/api/nurse/check-in', ['qr_token' => $appointment->QR_Token]);
        $nurse->postJson("/api/nurse/appointments/{$id}/vitals", ['blood_pressure' => '120/80', 'hemoglobin' => 15, 'pulse' => 70, 'temperature' => 36.6]);
        $nurse->postJson("/api/nurse/appointments/{$id}/start", ['bed_number' => 1]);

        $nurse->postJson("/api/nurse/appointments/{$id}/complete", [])->assertStatus(422)->assertJsonValidationErrors('blood_type');
        $nurse->postJson("/api/nurse/appointments/{$id}/complete", ['blood_type' => 'A-'])->assertOk();
        $this->assertSame('A-', BloodUnit::first()->Blood_Type);
    }

    // ------------------------------------------------------------------ laboratory

    private function collected(Donor $donor): array
    {
        $appointment = $this->bookedToday($donor);
        $nurse = $this->as($this->staff('Nurse', $this->bank));
        $id = $appointment->Appointment_ID;
        $nurse->postJson('/api/nurse/check-in', ['qr_token' => $appointment->QR_Token]);
        $nurse->postJson("/api/nurse/appointments/{$id}/vitals", ['blood_pressure' => '120/80', 'hemoglobin' => 15, 'pulse' => 70, 'temperature' => 36.6]);
        $nurse->postJson("/api/nurse/appointments/{$id}/start", ['bed_number' => 1]);

        return $nurse->postJson("/api/nurse/appointments/{$id}/complete", [])->json('barcodes');
    }

    public function test_lab_queue_is_blind_and_negative_results_make_both_bags_available(): void
    {
        $codes = $this->collected($this->donor());
        $tech = $this->staff('Lab Technician', $this->bank);
        $lab = $this->as($tech);

        $queue = $lab->getJson('/api/lab/queue')->assertOk()->json();
        $this->assertCount(2, $queue);
        $this->assertArrayNotHasKey('donor', $queue[0]);   // never the donor's identity
        $lab->getJson("/api/lab/units/{$codes[0]}")->assertOk()->assertJson(['status' => 'Under Testing']);

        $lab->postJson("/api/lab/units/{$codes[0]}/results", [
            'blood_type' => 'O+', 'hiv' => 'Negative', 'hbv' => 'Negative', 'hcv' => 'Negative', 'syphilis' => 'Negative',
        ])->assertOk()->assertJson(['passed' => true, 'status' => 'Available']);

        $this->assertSame(['Available', 'Available'], BloodUnit::pluck('Status')->all());
        $this->assertSame([$tech->Staff_ID, $tech->Staff_ID], BloodUnit::pluck('Tested_By')->all());   // signature
        $lab->postJson("/api/lab/units/{$codes[1]}/results", [
            'blood_type' => 'O+', 'hiv' => 'Negative', 'hbv' => 'Negative', 'hcv' => 'Negative', 'syphilis' => 'Negative',
        ])->assertStatus(422);   // already recorded with the first bag of the donation
    }

    public function test_positive_result_discards_the_bags_and_defers_the_donor_permanently(): void
    {
        Event::fake([DonationEvent::class]);
        $donor = $this->donor();
        $codes = $this->collected($donor);
        $this->as($this->staff('Lab Technician', $this->bank))->postJson("/api/lab/units/{$codes[1]}/results", [
            'blood_type' => 'O+', 'hiv' => 'Negative', 'hbv' => 'Positive', 'hcv' => 'Negative', 'syphilis' => 'Negative',
        ])->assertOk()->assertJson(['passed' => false, 'status' => 'Discarded']);

        $this->assertSame(['Discarded', 'Discarded'], BloodUnit::pluck('Status')->all());
        $this->assertSame('Positive screening: HBV', BloodUnit::first()->Rejection_Reason);
        $this->assertSame('Permanent Deferral', $donor->refresh()->Medical_Status);
        Event::assertDispatched(DonationEvent::class, fn ($e) => $e->type === 'tested' && $e->data['passed'] === false);
        $this->book($donor, '2026-11-09 12:00')->assertStatus(422)->assertJsonValidationErrors('eligibility');
    }

    public function test_a_discarded_bag_stays_discarded_in_the_database_and_the_api_answers_422(): void
    {
        $codes = $this->collected($this->donor());
        $lab = $this->as($this->staff('Lab Technician', $this->bank));
        $lab->postJson("/api/lab/units/{$codes[0]}/dispose", ['reason' => 'Torn bag'])->assertOk();
        $lab->postJson("/api/lab/units/{$codes[0]}/dispose", ['reason' => 'again'])->assertStatus(422);
        $lab->postJson("/api/lab/units/{$codes[0]}/results", [
            'blood_type' => 'O+', 'hiv' => 'Negative', 'hbv' => 'Negative', 'hcv' => 'Negative', 'syphilis' => 'Negative',
        ])->assertStatus(422);

        // any code path that tries Discarded -> Available gets a readable 422, never a server error
        Route::middleware('api')->post('/api/test-bag-move', fn () => BloodUnit::where('Barcode', $codes[0])->first()->moveTo('Available'));
        $this->postJson('/api/test-bag-move', [], ['Accept-Language' => 'ar'])
            ->assertStatus(422)->assertJsonValidationErrors('status')
            ->assertJsonPath('message', 'لا يمكن نقل الكيس من حالة «متلف» إلى «متاح».');

        $this->assertSame('Discarded', BloodUnit::where('Barcode', $codes[0])->value('Status'));
        $this->assertSame('Torn bag', BloodUnit::where('Barcode', $codes[0])->value('Rejection_Reason'));
    }

    // ------------------------------------------------------------------ health tracking

    public function test_health_page_shows_the_vitals_against_the_ranges_and_the_lab_outcome(): void
    {
        $low = $this->donor();
        $appointment = $this->bookedToday($low);
        $nurse = $this->as($this->staff('Nurse', $this->bank));
        $nurse->postJson('/api/nurse/check-in', ['qr_token' => $appointment->QR_Token]);
        $nurse->postJson("/api/nurse/appointments/{$appointment->Appointment_ID}/vitals", [
            'blood_pressure' => '120/80', 'hemoglobin' => 11.9, 'pulse' => 72, 'temperature' => 36.8,
        ]);

        $health = $this->as($low)->getJson('/api/donor/health')->assertOk()->json();
        $this->assertSame(13, (int) $health['ranges']['hemoglobin']['min']);   // male threshold
        $this->assertSame('low', $health['visits'][0]['hemoglobin']['flag']);
        $this->assertSame([120, 80], [$health['visits'][0]['blood_pressure']['systolic'], $health['visits'][0]['blood_pressure']['diastolic']]);   // for the chart
        $this->assertNull($health['visits'][0]['blood_pressure']['flag']);
        $this->assertNull($health['visits'][0]['lab']);   // deferred: no bag
        $this->assertSame(['Temporary', '2027-02-06', true], [$health['deferrals'][0]['type'], $health['deferrals'][0]['until'], $health['deferrals'][0]['active']]);

        Carbon::setTestNow('2026-11-08 07:00:00');   // back before the second donor's 09:00 booking
        $donor = $this->donor();
        $this->collected($donor);
        $health = $this->as($donor)->getJson('/api/donor/health')->assertOk()->json();
        $this->assertSame(1, $health['donations']);
        $this->assertSame('pending', $health['visits'][0]['lab']);
    }

    public function test_health_page_never_names_a_positive_marker(): void
    {
        $donor = $this->donor();
        $codes = $this->collected($donor);
        $this->as($this->staff('Lab Technician', $this->bank))->postJson("/api/lab/units/{$codes[0]}/results", [
            'blood_type' => 'O+', 'hiv' => 'Positive', 'hbv' => 'Negative', 'hcv' => 'Negative', 'syphilis' => 'Negative',
        ]);

        $res = $this->as($donor)->getJson('/api/donor/health')->assertOk();
        $this->assertSame('contact', $res->json('visits.0.lab'));
        $this->assertSame('Permanent', $res->json('deferrals.0.type'));
        $this->assertStringNotContainsString('HIV', $res->getContent());
    }

    public function test_reminders_go_to_tomorrows_donors(): void
    {
        $this->book($this->donor());   // 2026-11-09, "tomorrow"
        Event::fake([DonationEvent::class]);
        $this->artisan('qatra:send-reminders')->assertSuccessful();
        Event::assertDispatched(DonationEvent::class, fn ($e) => $e->type === 'reminder');
    }
}
