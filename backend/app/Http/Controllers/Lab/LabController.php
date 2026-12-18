<?php

namespace App\Http\Controllers\Lab;

use App\Http\Controllers\Controller;
use App\Models\BloodUnit;
use App\Services\Lab\LabTesting;
use App\Support\DonationRules;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Laboratory screens (Figure 3-3): the blind test queue, results with the technician's signature, disposal. */
class LabController extends Controller
{
    public function __construct(private LabTesting $lab) {}

    public function queue()
    {
        return $this->lab->queue()->map(fn (BloodUnit $u) => $this->present($u));
    }

    public function show(string $barcode)
    {
        $unit = $this->lab->open($barcode);
        $siblings = BloodUnit::where('Appointment_ID', $unit->Appointment_ID)->pluck('Barcode');

        return $this->present($unit) + ['donation_bags' => $siblings];
    }

    public function results(Request $request, string $barcode)
    {
        $result = ['required', Rule::in(['Negative', 'Positive'])];
        $data = $request->validate([
            'blood_type' => ['required', Rule::in(DonationRules::BLOOD_TYPES)],
            'hiv' => $result, 'hbv' => $result, 'hcv' => $result, 'syphilis' => $result,
            'inconclusive' => 'boolean',
        ]);

        return $this->lab->record($request->user(), $barcode, $data);
    }

    public function dispose(Request $request, string $barcode)
    {
        $data = $request->validate(['reason' => 'required|string|max:255']);

        return $this->present($this->lab->dispose($barcode, $data['reason']));
    }

    /** Blind view: barcode, product and dates only, never the donor. */
    private function present(BloodUnit $u): array
    {
        return [
            'barcode' => $u->Barcode,
            'product' => $u->Product_Type,
            'collected_at' => $u->Collection_Date->format('Y-m-d H:i'),
            'waiting_hours' => (int) $u->Collection_Date->diffInHours(now()),
            'status' => $u->Status,
            'test_result' => $u->Test_Result,
        ];
    }
}
