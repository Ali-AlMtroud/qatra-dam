<?php

namespace App\Http\Controllers\Nurse;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\SystemLog;
use App\Models\Donor;
use App\Services\Donation\DonationRecorder;
use App\Support\DonationRules;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Nurse screens: today's donors, QR check-in, vitals, deferral, blood draw (use cases of Figure 3-3). */
class NurseController extends Controller
{
    public function __construct(private DonationRecorder $recorder) {}

    /** Today's appointments of the nurse's facility (the facility scope filters them). */
    public function today()
    {
        return Appointment::with('donor:Donor_ID,Full_Name,Blood_Type,Gender')
            ->where('Scheduled_Time', '>=', today())->where('Scheduled_Time', '<', today()->addDay())
            ->whereNotIn('Status', ['Cancelled'])
            ->orderBy('Scheduled_Time')
            ->get()
            ->map(fn (Appointment $a) => $this->present($a, false));
    }

    /** Beds of today's shift with their state; a released bed is sterilized before the next donor. */
    public function beds(Request $request)
    {
        return $this->recorder->beds($request->user()->Facility_ID);
    }

    /**
     * Finds a donor by phone number or national ID (exact match only), for a walk-in during an emergency call.
     * The phone may be typed as 09xxxxxxxx, 9639xxxxxxxx or +9639xxxxxxxx.
     */
    public function findDonor(Request $request)
    {
        $q = preg_replace('/[\s-]/', '', (string) $request->validate(['q' => 'required|string|max:20'])['q']);
        $phone = match (true) {
            str_starts_with($q, '+963') => $q,
            str_starts_with($q, '963') => "+{$q}",
            str_starts_with($q, '09') => '+963'.substr($q, 1),
            default => null,
        };
        $donor = Donor::where('National_ID', $q)->when($phone, fn ($query) => $query->orWhere('Phone', $phone))->first();
        if (! $donor) {
            return response()->json(['message' => __('No donor with this phone number or national ID.')], 404);
        }

        return [
            'id' => $donor->Donor_ID, 'name' => $donor->Full_Name, 'blood_type' => $donor->Blood_Type, 'gender' => $donor->Gender,
            'age' => $donor->DOB?->age, 'eligible' => $donor->isEligible(), 'remaining_days' => $donor->remainingDays(),
            'medical_status' => $donor->Medical_Status,
        ];
    }

    public function checkIn(Request $request)
    {
        $data = $request->validate(['qr_token' => 'required|string|max:100']);

        return $this->present($this->recorder->checkIn($request->user(), trim($data['qr_token'])), true);
    }

    public function show(int $id)
    {
        return $this->present(Appointment::with('donor')->findOrFail($id), true);
    }

    public function vitals(Request $request, int $id)
    {
        $data = $request->validate([
            'blood_pressure' => ['required', 'regex:/^\d{2,3}\/\d{2,3}$/'],
            'hemoglobin' => 'required|numeric|between:5,25',
            'pulse' => 'required|integer|between:30,200',
            'temperature' => 'required|numeric|between:34,42',
        ]);

        return $this->recorder->recordVitals($request->user(), Appointment::with('donor')->findOrFail($id), $data);
    }

    public function defer(Request $request, int $id)
    {
        $data = $request->validate(['reason' => 'required|string|max:255', 'days' => 'required|integer|between:1,365']);

        return $this->recorder->defer($request->user(), Appointment::with('donor')->findOrFail($id), $data['reason'], $data['days']);
    }

    public function start(Request $request, int $id)
    {
        $data = $request->validate(
            ['bed_number' => 'required|integer|min:1', 'id_checked' => 'accepted'],
            ['id_checked.accepted' => __('Check the national ID against the donor\'s ID card before the draw.')],
        );
        $appointment = Appointment::with('donor')->findOrFail($id);
        $started = $this->recorder->startDraw($request->user(), $appointment, $data['bed_number']);
        SystemLog::create([
            'Staff_ID' => $request->user()->Staff_ID,
            'Facility_ID' => $request->user()->Facility_ID,
            'Action' => 'Donor identity checked against ID card',
            'Entity_Affected' => 'appointment',
            'Entity_ID' => $appointment->Appointment_ID,
            'Timestamp' => now(),
            'Details' => ['donor_id' => $appointment->Donor_ID, 'bed' => $data['bed_number']],
        ]);

        return $this->present($started, true);
    }

    public function complete(Request $request, int $id)
    {
        $data = $request->validate([
            'complication_notes' => 'nullable|string|max:1000',
            'incomplete' => 'boolean',
            'blood_type' => ['nullable', Rule::in(DonationRules::BLOOD_TYPES)],   // bedside grouping when the donor's type is unknown
        ]);
        $barcodes = $this->recorder->completeDraw(
            $request->user(), Appointment::with('donor')->findOrFail($id),
            $data['complication_notes'] ?? null, (bool) ($data['incomplete'] ?? false), $data['blood_type'] ?? null,
        );

        return ['barcodes' => $barcodes];
    }

    private function present(Appointment $a, bool $identity): array
    {
        $donor = $a->donor;
        $base = [
            'id' => $a->Appointment_ID,
            'time' => $a->Scheduled_Time->format('H:i'),
            'donation_type' => $a->Donation_Type,
            'status' => $a->Status,
            'outcome' => $a->Outcome,
            'bed_number' => $a->Bed_Number,
            'is_emergency' => $a->Is_Emergency,
            'draw_started_at' => $a->Draw_Started_At?->format('H:i'),
            'donor' => ['name' => $donor->Full_Name, 'blood_type' => $donor->Blood_Type, 'gender' => $donor->Gender],
            'vitals' => $a->Hemoglobin === null ? null : [
                'blood_pressure' => $a->Blood_Pressure, 'hemoglobin' => $a->Hemoglobin, 'pulse' => $a->Pulse, 'temperature' => $a->Temperature,
            ],
        ];
        if ($identity) {   // shown after the QR scan so the nurse can compare with the ID card (Verify Identity)
            $base['donor'] += [
                'national_id' => $donor->National_ID, 'age' => $donor->DOB?->age, 'phone' => $donor->Phone,
                'eligible' => $donor->isEligible(), 'medical_status' => $donor->Medical_Status,
            ];
            $base['self_assessment'] = $a->Self_Assessment;
            $base['previous_complications'] = $this->recorder->previousComplications($a);
        }

        return $base;
    }
}
