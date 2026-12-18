<?php

namespace App\Services\Donation;

use App\Events\DonationEvent;
use App\Events\InventoryEvent;
use App\Models\Appointment;
use App\Models\BloodUnit;
use App\Models\DeferralRecord;
use App\Models\RecoveryPeriodRule;
use App\Models\Staff;
use App\Support\DonationRules;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The nurse's part of a donation: QR check-in, vital signs, clinical deferral, blood draw, bag IDs, complications.
 * Appointments are read through the facility scope, so a nurse only finds her own facility's appointments.
 */
class DonationRecorder
{
    public function checkIn(Staff $nurse, string $qrToken): Appointment
    {
        $appointment = Appointment::with('donor')->where('QR_Token', $qrToken)->first();
        if (! $appointment) {
            throw ValidationException::withMessages(['qr_token' => __('No appointment with this code at your facility.')]);
        }
        if (! $appointment->Scheduled_Time->isToday()) {
            throw ValidationException::withMessages(['qr_token' => __('This appointment is on :date, not today.', ['date' => $appointment->Scheduled_Time->format('Y-m-d H:i')])]);
        }
        if ($appointment->Status !== 'Scheduled') {
            throw ValidationException::withMessages(['qr_token' => __('This appointment is already :status.', ['status' => __($appointment->Status)])]);
        }
        $appointment->update(['Status' => 'Checked In', 'Nurse_ID' => $nurse->Staff_ID]);

        return $appointment;
    }

    /** @return array{deferred: bool, reason?: string, until?: string} */
    public function recordVitals(Staff $nurse, Appointment $appointment, array $v): array
    {
        $this->assertStatus($appointment, 'Checked In');
        [$sys, $dia] = array_map('intval', explode('/', $v['blood_pressure']));
        $appointment->update([
            'Blood_Pressure' => "{$sys}/{$dia}", 'Hemoglobin' => $v['hemoglobin'], 'Pulse' => $v['pulse'],
            'Temperature' => $v['temperature'], 'Recorded_By' => $nurse->Staff_ID,
        ]);

        $deferral = DonationRules::clinicalDeferral(
            $appointment->donor->Gender, $sys, $dia, (float) $v['hemoglobin'], (int) $v['pulse'], (float) $v['temperature'],
        );

        return $deferral ? $this->defer($nurse, $appointment, $deferral['reason'], $deferral['days']) : ['deferred' => false];
    }

    /** Clinical deferral (automatic from the vitals, or decided by the nurse). */
    public function defer(Staff $nurse, Appointment $appointment, string $reason, int $days): array
    {
        if (! in_array($appointment->Status, ['Checked In', 'In Progress'], true)) {
            $this->assertStatus($appointment, 'Checked In');
        }
        $until = today()->addDays($days);

        DB::transaction(function () use ($nurse, $appointment, $reason, $until) {
            $appointment->update(['Status' => 'Completed', 'Outcome' => 'Clinical Deferral', 'Recorded_By' => $nurse->Staff_ID]
                + ($appointment->Status === 'In Progress' ? ['Bed_Released_At' => now()] : []));   // stopped on the bed: it needs sterilizing
            DeferralRecord::create([
                'Donor_ID' => $appointment->Donor_ID, 'Facility_ID' => $appointment->Facility_ID, 'Created_By' => $nurse->Staff_ID,
                'Type' => 'Temporary', 'Reason' => $reason, 'Start_Date' => today(), 'End_Date' => $until,
            ]);
            $appointment->donor->update(['Medical_Status' => 'Temporary Deferral', 'Deferral_Expiry_Date' => $until]);
        });
        DonationEvent::dispatch('deferred', $appointment->Donor_ID, ['until' => $until->toDateString(), 'reason' => $reason]);

        return ['deferred' => true, 'reason' => __($reason), 'until' => $until->toDateString()];
    }

    public function startDraw(Staff $nurse, Appointment $appointment, int $bed): Appointment
    {
        $this->assertStatus($appointment, 'Checked In');
        if ($appointment->Hemoglobin === null) {
            throw ValidationException::withMessages(['appointment' => __('Record the vital signs first.')]);
        }
        $beds = (int) DB::table('shift_capacity')
            ->where(['Facility_ID' => $appointment->Facility_ID, 'Shift_Date' => today()->toDateString()])
            ->max('Beds_Count');
        if ($bed < 1 || ($beds && $bed > $beds)) {
            throw ValidationException::withMessages(['bed_number' => __('Bed number must be between 1 and :max.', ['max' => $beds])]);
        }
        $occupied = Appointment::where('Status', 'In Progress')->where('Bed_Number', $bed)->exists();
        if ($occupied) {
            throw ValidationException::withMessages(['bed_number' => __('This bed is occupied.')]);
        }
        $readyAt = $this->bedReadyAt($bed);
        if ($readyAt) {
            throw ValidationException::withMessages(['bed_number' => __('This bed is being sterilized until :time.', ['time' => $readyAt->format('H:i:s')])]);
        }
        $appointment->update(['Status' => 'In Progress', 'Bed_Number' => $bed, 'Nurse_ID' => $nurse->Staff_ID, 'Draw_Started_At' => now()]);

        return $appointment;
    }

    /**
     * Ends the draw: releases the bed, generates the bag barcodes and starts the recovery period.
     *
     * @return string[] barcodes of the new bags (empty when the collection was incomplete)
     */
    public function completeDraw(Staff $nurse, Appointment $appointment, ?string $complication, bool $incomplete, ?string $bedsideBloodType): array
    {
        $this->assertStatus($appointment, 'In Progress');
        $donor = $appointment->donor;
        $bloodType = $donor->Blood_Type !== 'Unknown' ? $donor->Blood_Type : $bedsideBloodType;
        if (! $incomplete && ! $bloodType) {
            throw ValidationException::withMessages(['blood_type' => __('The donor\'s blood type is unknown: record the bedside blood grouping.')]);
        }
        $days = RecoveryPeriodRule::where(['Donation_Type' => $appointment->Donation_Type, 'Gender' => $donor->Gender])->value('Days_Required') ?? 90;

        $barcodes = DB::transaction(function () use ($nurse, $appointment, $donor, $complication, $incomplete, $bloodType, $days) {
            $appointment->update([
                'Status' => 'Completed',
                'Outcome' => $complication ? 'Complication' : 'Completed',
                'Complication_Notes' => $complication,
                'Recorded_By' => $nurse->Staff_ID,
                'Bed_Released_At' => now(),
            ]);
            $donor->update([
                'Last_Donation_Date' => today(), 'Next_Eligibility_Date' => today()->addDays($days),
                'Medical_Status' => 'Eligible', 'Deferral_Expiry_Date' => null,
            ]);
            if ($incomplete) {
                return [];   // the bag is not usable; the donor still needs the recovery period
            }
            $now = now();
            $codes = [];
            foreach (DonationRules::PRODUCTS[$appointment->Donation_Type] as $i => $product) {
                $code = self::barcode($appointment->Appointment_ID, $i, $now);
                BloodUnit::create([
                    'Barcode' => $code, 'Appointment_ID' => $appointment->Appointment_ID,
                    'Collected_At_Facility_ID' => $appointment->Facility_ID, 'Current_Facility_ID' => $appointment->Facility_ID,
                    'Blood_Type' => $bloodType, 'Product_Type' => $product, 'Collection_Date' => $now,
                    'Expiration_Date' => $now->copy()->addDays(DonationRules::SHELF_DAYS[$product]),
                    'Status' => 'Collected', 'Test_Result' => 'Pending',   // Under Testing when the laboratory opens it
                ]);
                $codes[] = $code;
            }

            return $codes;
        });

        DonationEvent::dispatch('completed', $donor->Donor_ID, [
            'appointment_id' => $appointment->Appointment_ID, 'next' => today()->addDays($days)->toDateString(), 'bags' => count($barcodes),
        ]);
        if ($barcodes) {
            InventoryEvent::dispatch('bags_to_test', $this->staffOf($appointment->Facility_ID, 'lab'), [
                'count' => count($barcodes), 'barcodes' => implode('، ', $barcodes),
            ]);
        }

        return $barcodes;
    }

    /**
     * Bag label: QD + collection date + 10 characters of an HMAC (keyed with the application key) of the donation and the
     * product. It reveals neither the facility nor the appointment and cannot be guessed from another label.
     */
    public static function barcode(int $appointmentId, int $product, Carbon $at): string
    {
        return 'QD'.$at->format('ymd').strtoupper(substr(hash_hmac('sha256', "{$appointmentId}|{$product}", config('app.key')), 0, 10));
    }

    /**
     * The beds of today's shift: free, occupied by a draw, or sterilizing after the last donor (with the time it is ready).
     *
     * @return array<int, array{bed: int, state: string, ready_at?: string, seconds_left?: int}>
     */
    public function beds(int $facilityId): array
    {
        $count = (int) DB::table('shift_capacity')->where(['Facility_ID' => $facilityId, 'Shift_Date' => today()->toDateString()])->max('Beds_Count');
        $occupied = Appointment::where('Status', 'In Progress')->pluck('Bed_Number')->all();
        $beds = [];
        for ($bed = 1; $bed <= $count; $bed++) {
            $readyAt = in_array($bed, $occupied) ? null : $this->bedReadyAt($bed);
            $beds[] = ['bed' => $bed, 'state' => in_array($bed, $occupied) ? 'occupied' : ($readyAt ? 'sterilizing' : 'free')]
                + ($readyAt ? ['ready_at' => $readyAt->format('H:i:s'), 'seconds_left' => (int) now()->diffInSeconds($readyAt)] : []);
        }

        return $beds;
    }

    /** When a recently released bed is ready again, or null when it is ready now. */
    private function bedReadyAt(int $bed): ?Carbon
    {
        $released = Appointment::where('Bed_Number', $bed)->whereNotNull('Bed_Released_At')->max('Bed_Released_At');
        $readyAt = $released ? Carbon::parse($released)->addMinutes(config('qatra.nurse.sterilization_minutes')) : null;

        return $readyAt?->isFuture() ? $readyAt : null;
    }

    /**
     * Earlier donations of the donor that had a complication (at any facility), newest first, so the nurse is warned at check-in.
     *
     * @return array<int, array{date: string, notes: ?string}>
     */
    public function previousComplications(Appointment $appointment): array
    {
        return Appointment::withoutGlobalScope('facility')
            ->where('Donor_ID', $appointment->Donor_ID)->where('Outcome', 'Complication')
            ->where('Appointment_ID', '!=', $appointment->Appointment_ID)
            ->orderByDesc('Scheduled_Time')->limit(5)->get(['Scheduled_Time', 'Complication_Notes'])
            ->map(fn (Appointment $a) => ['date' => $a->Scheduled_Time->toDateString(), 'notes' => $a->Complication_Notes])->all();
    }

    /** @return int[] active staff of one role at the facility */
    private function staffOf(int $facilityId, string $role): array
    {
        return Staff::where(['Facility_ID' => $facilityId, 'Is_Active' => true])
            ->whereHas('role', fn ($q) => $q->where('Role_Name', Staff::ROLES[$role]))
            ->pluck('Staff_ID')->all();
    }

    private function assertStatus(Appointment $appointment, string $status): void
    {
        if ($appointment->Status !== $status) {
            throw ValidationException::withMessages(['appointment' => __('This step needs an appointment that is :expected (now :status).', [
                'expected' => __($status), 'status' => __($appointment->Status),
            ])]);
        }
    }
}
