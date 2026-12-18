<?php

namespace App\Services\Donation;

use App\Events\DonationEvent;
use App\Models\Appointment;
use App\Models\Donor;
use App\Models\Facility;
use App\Support\DonationRules;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Book Appointment use case (Table 3-3): eligibility, self-assessment, capacity, QR code. */
class AppointmentBooking
{
    private const ACTIVE = ['Scheduled', 'Checked In', 'In Progress'];

    public function __construct(private SlotFinder $slots) {}

    public function book(Donor $donor, int $facilityId, string $donationType, CarbonImmutable $start, array $answers): Appointment
    {
        $this->assertEligible($donor);
        $failed = DonationRules::failedSelfAssessment($answers, $donor->Gender);
        if ($failed) {
            throw ValidationException::withMessages(['self_assessment' => __('Based on your answers you cannot donate now. Please consult the blood bank.')]);
        }
        if ($donor->appointments()->whereIn('Status', self::ACTIVE)->exists()) {
            throw ValidationException::withMessages(['facility_id' => __('You already have an active appointment. Modify or cancel it first.')]);
        }
        $facility = $this->facilityFor($facilityId, $donationType);
        $this->assertWindow($start);

        $appointment = DB::transaction(function () use ($donor, $facility, $donationType, $start, $answers) {
            $this->slots->lockDay($facility->Facility_ID, $start->startOfDay());
            if (! $this->slots->isFree($facility->Facility_ID, $start, $donationType)) {
                throw ValidationException::withMessages(['scheduled_time' => __('This time has just been booked. Please choose another time.')]);
            }

            return Appointment::create([
                'Donor_ID' => $donor->Donor_ID,
                'Facility_ID' => $facility->Facility_ID,
                'Donation_Type' => $donationType,
                'Scheduled_Time' => $start,
                'Duration' => DonationRules::DURATION[$donationType],
                'QR_Token' => Str::random(40),
                'Status' => 'Scheduled',
                'Is_Emergency' => false,
                'Self_Assessment' => array_intersect_key($answers, DonationRules::SELF_ASSESSMENT),
            ]);
        });

        DonationEvent::dispatch('booked', $donor->Donor_ID, $this->eventData($appointment, $facility));

        return $appointment;
    }

    public function reschedule(Appointment $appointment, CarbonImmutable $start): Appointment
    {
        $this->assertChangeable($appointment);
        $this->assertWindow($start);
        $facility = $appointment->facility;

        DB::transaction(function () use ($appointment, $start) {
            $this->slots->lockDay($appointment->Facility_ID, $start->startOfDay());
            if (! $this->slots->isFree($appointment->Facility_ID, $start, $appointment->Donation_Type, $appointment->Appointment_ID)) {
                throw ValidationException::withMessages(['scheduled_time' => __('This time has just been booked. Please choose another time.')]);
            }
            $appointment->update(['Scheduled_Time' => $start]);
        });

        DonationEvent::dispatch('rescheduled', $appointment->Donor_ID, $this->eventData($appointment, $facility));

        return $appointment;
    }

    public function cancel(Appointment $appointment): void
    {
        $this->assertChangeable($appointment);
        $appointment->update(['Status' => 'Cancelled']);
        DonationEvent::dispatch('cancelled', $appointment->Donor_ID);
    }

    /**
     * Emergency appointment for a donor who accepted a call: the earliest free time in the next days, and when every
     * place is taken, the next shift start anyway (an emergency donor skips the queue). A routine booking is replaced.
     */
    public function bookEmergency(Donor $donor, int $facilityId, int $emergencyId, string $donationType, array $answers): Appointment
    {
        $this->assertEligible($donor);
        if (DonationRules::failedSelfAssessment($answers, $donor->Gender)) {
            throw ValidationException::withMessages(['self_assessment' => __('Based on your answers you cannot donate now. Please consult the blood bank.')]);
        }
        if ($donor->appointments()->whereIn('Status', ['Checked In', 'In Progress'])->exists()) {
            throw ValidationException::withMessages(['appointment' => __('You are donating right now.')]);
        }
        $facility = $this->facilityFor($facilityId, $donationType);

        $appointment = DB::transaction(function () use ($donor, $facility, $emergencyId, $donationType, $answers) {
            $routine = $donor->appointments()->where('Status', 'Scheduled')->first();
            $routine?->update(['Status' => 'Cancelled']);   // the emergency appointment takes its place

            $start = null;
            for ($day = 0; $day <= 2 && ! $start; $day++) {
                $date = CarbonImmutable::today()->addDays($day);
                $this->slots->lockDay($facility->Facility_ID, $date);
                $free = $this->slots->slots($facility->Facility_ID, $date, $donationType);
                $start = $free ? $date->setTimeFromTimeString($free[0]['time']) : null;
            }
            $start ??= $this->nextShiftStart($facility->Facility_ID);

            return Appointment::create([
                'Donor_ID' => $donor->Donor_ID,
                'Facility_ID' => $facility->Facility_ID,
                'Donation_Type' => $donationType,
                'Scheduled_Time' => $start,
                'Duration' => DonationRules::DURATION[$donationType],
                'QR_Token' => Str::random(40),
                'Status' => 'Scheduled',
                'Is_Emergency' => true,
                'Emergency_ID' => $emergencyId,
                'Self_Assessment' => array_intersect_key($answers, DonationRules::SELF_ASSESSMENT),
            ]);
        });

        DonationEvent::dispatch('booked', $donor->Donor_ID, $this->eventData($appointment, $facility));

        return $appointment;
    }

    /**
     * Walk-in emergency donor: the donor came to the facility during an open call. No self-assessment and no shift capacity:
     * the appointment starts now, already checked in, and the nurse goes on to the vital signs.
     */
    public function bookWalkIn(Donor $donor, int $facilityId, int $emergencyId, string $donationType, string $bloodType, int $nurseId): Appointment
    {
        $this->assertEligible($donor);
        if (! in_array($donor->Blood_Type, [$bloodType, 'Unknown'], true)) {
            throw ValidationException::withMessages(['donor_id' => __('The call needs :needed, the donor is :type.', ['needed' => $bloodType, 'type' => $donor->Blood_Type])]);
        }
        if ($donor->appointments()->withoutGlobalScope('facility')->whereIn('Status', ['Checked In', 'In Progress'])->exists()) {
            throw ValidationException::withMessages(['donor_id' => __('This donor is donating right now.')]);
        }
        $facility = $this->facilityFor($facilityId, $donationType);

        $appointment = DB::transaction(function () use ($donor, $facility, $emergencyId, $donationType, $nurseId) {
            // the walk-in takes the place of a routine appointment
            $donor->appointments()->withoutGlobalScope('facility')->where('Status', 'Scheduled')->update(['Status' => 'Cancelled']);

            return Appointment::create([
                'Donor_ID' => $donor->Donor_ID,
                'Facility_ID' => $facility->Facility_ID,
                'Donation_Type' => $donationType,
                'Scheduled_Time' => now()->startOfMinute(),
                'Duration' => DonationRules::DURATION[$donationType],
                'Nurse_ID' => $nurseId,
                'QR_Token' => Str::random(40),
                'Status' => 'Checked In',
                'Is_Emergency' => true,
                'Emergency_ID' => $emergencyId,
            ]);
        });
        DonationEvent::dispatch('booked', $donor->Donor_ID, $this->eventData($appointment, $facility));

        return $appointment;
    }

    /** First shift start from 30 minutes on (or in one hour when the facility has no shift planned). */
    private function nextShiftStart(int $facilityId): CarbonImmutable
    {
        $from = CarbonImmutable::now()->addMinutes(30);
        foreach (DB::table('shift_capacity')->where('Facility_ID', $facilityId)->where('Shift_Date', '>=', $from->toDateString())
            ->orderBy('Shift_Date')->orderBy('Shift_Start')->limit(10)->get() as $shift) {
            $start = CarbonImmutable::parse("{$shift->Shift_Date} {$shift->Shift_Start}");
            $end = CarbonImmutable::parse("{$shift->Shift_Date} {$shift->Shift_End}");
            if ($end->gt($from)) {
                return $start->max($from)->ceilMinutes(SlotFinder::STEP_MINUTES);
            }
        }

        return $from->addMinutes(30)->ceilMinutes(SlotFinder::STEP_MINUTES);
    }

    private function assertEligible(Donor $donor): void
    {
        if (! $donor->isEligible()) {
            throw ValidationException::withMessages(['eligibility' => $donor->Medical_Status === 'Permanent Deferral'
                ? __('You cannot donate. Please contact the blood bank.')
                : __('You can donate again in :days days.', ['days' => $donor->remainingDays()])]);
        }
    }

    private function facilityFor(int $facilityId, string $donationType): Facility
    {
        $facility = Facility::where('Facility_ID', $facilityId)->where('Status', 'Active')->first();
        if (! $facility || ! in_array($facility->Type, DonationRules::FACILITY_TYPES[$donationType], true)) {
            throw ValidationException::withMessages(['facility_id' => __('This facility does not accept this donation type.')]);
        }

        return $facility;
    }

    private function assertWindow(CarbonImmutable $start): void
    {
        if ($start <= now() || $start > now()->addDays(DonationRules::BOOKING_DAYS)->endOfDay()) {
            throw ValidationException::withMessages(['scheduled_time' => __('Choose a time within the next :days days.', ['days' => DonationRules::BOOKING_DAYS])]);
        }
    }

    /** Until 24 hours before the appointment, so the bed can still go to another donor. */
    public static function isChangeable(Appointment $appointment): bool
    {
        return $appointment->Status === 'Scheduled'
            && $appointment->Scheduled_Time->gt(now()->addHours(config('qatra.booking.change_hours')));
    }

    private function assertChangeable(Appointment $appointment): void
    {
        if (! self::isChangeable($appointment)) {
            throw ValidationException::withMessages(['appointment' => $appointment->Status === 'Scheduled'
                ? __('Appointments can be changed or cancelled up to :hours hours before their time.', ['hours' => config('qatra.booking.change_hours')])
                : __('This appointment can no longer be changed.')]);
        }
    }

    private function eventData(Appointment $appointment, Facility $facility): array
    {
        return ['appointment_id' => $appointment->Appointment_ID, 'facility' => $facility->Name,
            'time' => $appointment->Scheduled_Time->format('Y-m-d H:i')];
    }
}
