<?php

namespace App\Http\Controllers\Donor;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Services\Donation\AppointmentBooking;
use App\Services\Donation\SlotFinder;
use App\Support\DonationRules;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The donor's appointments: free times, booking, the QR code, modify and cancel. */
class AppointmentController extends Controller
{
    public function __construct(private AppointmentBooking $booking) {}

    public function index(Request $request)
    {
        return $request->user()->appointments()
            ->with('facility:Facility_ID,Name')
            ->orderByDesc('Scheduled_Time')
            ->limit(20)
            ->get()
            ->map(fn (Appointment $a) => $this->present($a));
    }

    /** GET /donor/slots?facility_id=&date=&donation_type= */
    public function slots(Request $request, SlotFinder $slots)
    {
        $data = $request->validate([
            'facility_id' => 'required|integer|exists:facility,Facility_ID',
            'date' => 'required|date_format:Y-m-d',
            'donation_type' => ['required', Rule::in(array_keys(DonationRules::DURATION))],
        ]);

        return $slots->slots($data['facility_id'], CarbonImmutable::parse($data['date']), $data['donation_type']);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'facility_id' => 'required|integer',
            'donation_type' => ['required', Rule::in(array_keys(DonationRules::DURATION))],
            'scheduled_time' => 'required|date_format:Y-m-d H:i',
            'self_assessment' => 'required|array',
            'self_assessment.*' => 'boolean',
        ]);
        $appointment = $this->booking->book(
            $request->user(), $data['facility_id'], $data['donation_type'],
            CarbonImmutable::createFromFormat('Y-m-d H:i', $data['scheduled_time']), $data['self_assessment'],
        );

        return response()->json($this->present($appointment->load('facility')), 201);
    }

    public function update(Request $request, int $id)
    {
        $data = $request->validate(['scheduled_time' => 'required|date_format:Y-m-d H:i']);
        $appointment = $this->booking->reschedule($this->own($request, $id), CarbonImmutable::createFromFormat('Y-m-d H:i', $data['scheduled_time']));

        return $this->present($appointment->load('facility'));
    }

    public function cancel(Request $request, int $id)
    {
        $this->booking->cancel($this->own($request, $id));

        return response()->noContent();
    }

    private function own(Request $request, int $id): Appointment
    {
        return $request->user()->appointments()->findOrFail($id);
    }

    private function present(Appointment $a): array
    {
        return [
            'id' => $a->Appointment_ID,
            'facility_id' => $a->Facility_ID,
            'facility' => $a->facility?->Name,
            'donation_type' => $a->Donation_Type,
            'scheduled_time' => $a->Scheduled_Time->format('Y-m-d H:i'),
            'duration' => $a->Duration,
            'status' => $a->Status,
            'outcome' => $a->Outcome,
            'qr_token' => $a->Status === 'Scheduled' ? $a->QR_Token : null,   // the QR is only needed before check-in
            'changeable' => AppointmentBooking::isChangeable($a),
            'change_hours' => config('qatra.booking.change_hours'),
        ];
    }
}
