<?php

namespace App\Http\Controllers\Donor;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\DeferralRecord;
use App\Support\DonationRules;
use Illuminate\Http\Request;

/**
 * Health tracking: the vital signs measured at each donation, compared with the accepted ranges,
 * the laboratory outcome and the deferrals. A failed screening is never named here: the donor is
 * asked to contact the blood bank, as in the notifications.
 */
class HealthController extends Controller
{
    public function show(Request $request)
    {
        $donor = $request->user();
        $ranges = DonationRules::vitalRanges($donor->Gender);

        $visits = $donor->appointments()
            ->whereNotNull('Hemoglobin')
            ->with(['facility:Facility_ID,Name', 'bloodUnits:Blood_Unit_ID,Appointment_ID,Test_Result'])
            ->orderBy('Scheduled_Time')
            ->limit(50)
            ->get()
            ->map(function (Appointment $a) use ($ranges) {
                [$systolic, $diastolic] = array_map('intval', explode('/', (string) $a->Blood_Pressure) + [1 => 0]);
                $hb = (float) $a->Hemoglobin;
                $temperature = (float) $a->Temperature;

                return [
                    'id' => $a->Appointment_ID,
                    'date' => $a->Scheduled_Time->toDateString(),
                    'facility' => $a->facility?->Name,
                    'donation_type' => $a->Donation_Type,
                    'outcome' => $a->Outcome,
                    'hemoglobin' => ['value' => $hb, 'flag' => $this->flag($hb, $ranges['hemoglobin'])],
                    'blood_pressure' => [
                        'value' => $a->Blood_Pressure,
                        'systolic' => $systolic,
                        'diastolic' => $diastolic,
                        'flag' => $this->flag($systolic, $ranges['systolic']) ?? $this->flag($diastolic, $ranges['diastolic']),
                    ],
                    'pulse' => ['value' => $a->Pulse, 'flag' => $this->flag($a->Pulse, $ranges['pulse'])],
                    'temperature' => ['value' => $temperature, 'flag' => $this->flag($temperature, $ranges['temperature'])],
                    'lab' => $this->labOutcome($a),
                ];
            });

        $deferrals = $donor->deferralRecords()->orderByDesc('Start_Date')->get()->map(fn (DeferralRecord $d) => [
            'type' => $d->Type,
            // a permanent deferral comes from a positive screening: a doctor explains it at the blood bank, never the screen
            'reason' => $d->Type === 'Permanent' ? __('Please contact the blood bank.') : __($d->Reason),
            'from' => $d->Start_Date->toDateString(),
            'until' => $d->End_Date?->toDateString(),
            'active' => $d->Type === 'Permanent' || $d->End_Date?->isFuture(),
        ]);

        return response()->json([
            'blood_type' => $donor->Blood_Type,
            'medical_status' => $donor->Medical_Status,
            'donations' => $donor->appointments()->whereIn('Outcome', ['Completed', 'Complication'])->count(),
            'last_donation' => $donor->Last_Donation_Date?->toDateString(),
            'next_eligible' => $donor->Next_Eligibility_Date?->toDateString(),
            'ranges' => $ranges,
            'visits' => $visits,
            'deferrals' => $deferrals,
        ]);
    }

    /** 'low', 'high' or null when the value is inside the range. */
    private function flag(int|float|null $value, array $range): ?string
    {
        if ($value === null) {
            return null;
        }

        return match (true) {
            $range['min'] !== null && $value < $range['min'] => 'low',
            $range['max'] !== null && $value > $range['max'] => 'high',
            default => null,
        };
    }

    /** null (no bag), 'pending', 'passed' or 'contact' (failed or inconclusive: see the blood bank). */
    private function labOutcome(Appointment $a): ?string
    {
        $results = $a->bloodUnits->pluck('Test_Result');

        return match (true) {
            $results->isEmpty() => null,
            $results->contains('Pending') => 'pending',
            $results->every(fn ($r) => $r === 'Passed') => 'passed',
            default => 'contact',
        };
    }
}
