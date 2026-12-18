<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Allocation;
use App\Models\BloodUnit;
use App\Services\Inventory\Dispensing;
use App\Services\Inventory\StockOverview;
use App\Support\DonationRules;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Inventory supervisor: the stock against the safety thresholds, bags close to expiry, dispensing to patients (FEFO). */
class InventoryController extends Controller
{
    public function __construct(private Dispensing $dispensing) {}

    public function summary(Request $request, StockOverview $stock)
    {
        $facility = $request->user()->Facility_ID;

        return response()->json([
            'matrix' => $stock->matrix($facility),
            'expiring' => BloodUnit::where(['Current_Facility_ID' => $facility, 'Status' => 'Available'])
                ->whereBetween('Expiration_Date', [now(), now()->addDays(config('qatra.inventory.expiring_days'))])
                ->orderBy('Expiration_Date')->limit(50)
                ->get()->map(fn (BloodUnit $u) => $this->unit($u)),
            'expiring_days' => config('qatra.inventory.expiring_days'),
        ]);
    }

    /** The bags that would be dispensed for this type and product, FEFO first. */
    public function fefo(Request $request)
    {
        $data = $this->typeAndProduct($request);

        return $this->dispensing->fefoQuery($request->user()->Facility_ID, $data['blood_type'], $data['product'])
            ->limit(10)->get()->map(fn (BloodUnit $u) => $this->unit($u));
    }

    public function reserve(Request $request)
    {
        $data = $request->validate($this->typeAndProductRules() + [
            'patient_national_id' => ['required', 'regex:/^\d{11}$/'],
            'patient_phone' => ['required', 'regex:/^\+9639\d{8}$/'],
            'ambassador_consent' => 'boolean',
            'barcode' => 'nullable|string|max:100',
            'override_reason' => 'nullable|string|max:500',
        ]);
        $allocation = $this->dispensing->reserve($request->user(), $data);

        return response()->json($this->allocation($allocation->load('bloodUnit')), 201);
    }

    /** Reserved bags of this facility waiting for the transfusion. */
    public function reservations(Request $request)
    {
        return Allocation::with('bloodUnit')
            ->whereNull('Transfused_At')
            ->whereHas('bloodUnit', fn ($q) => $q->where(['Current_Facility_ID' => $request->user()->Facility_ID, 'Status' => 'Reserved']))
            ->orderBy('Allocated_At')
            ->get()->map(fn (Allocation $a) => $this->allocation($a));
    }

    public function transfuse(Request $request, int $id)
    {
        return $this->allocation($this->dispensing->transfuse($request->user(), Allocation::findOrFail($id))->load('bloodUnit'));
    }

    public function release(Request $request, int $id)
    {
        $data = $request->validate(['reason' => 'required|string|max:255']);
        $this->dispensing->release($request->user(), Allocation::findOrFail($id), $data['reason']);

        return response()->noContent();
    }

    private function typeAndProductRules(): array
    {
        return [
            'blood_type' => ['required', Rule::in(DonationRules::BLOOD_TYPES)],
            'product' => ['required', Rule::in(StockOverview::PRODUCTS)],
        ];
    }

    private function typeAndProduct(Request $request): array
    {
        return $request->validate($this->typeAndProductRules());
    }

    private function unit(BloodUnit $u): array
    {
        return [
            'id' => $u->Blood_Unit_ID,
            'barcode' => $u->Barcode,
            'blood_type' => $u->Blood_Type,
            'product' => $u->Product_Type,
            'expires' => $u->Expiration_Date->format('Y-m-d H:i'),
            'hours_left' => (int) now()->diffInHours($u->Expiration_Date),
        ];
    }

    /** Last 4 digits only. The five-year data holds placeholder ciphertexts that no key can decrypt: shown as a dash. */
    private function patientTail(Allocation $a): string
    {
        try {
            return '•••••••'.substr((string) $a->Patient_National_ID, -4);
        } catch (DecryptException) {
            return '—';
        }
    }

    /** The patient's national ID is never sent back; the last digits are enough to check the bedside label. */
    private function allocation(Allocation $a): array
    {
        return [
            'id' => $a->Allocation_ID,
            'barcode' => $a->bloodUnit?->Barcode,
            'blood_type' => $a->bloodUnit?->Blood_Type,
            'product' => $a->bloodUnit?->Product_Type,
            'expires' => $a->bloodUnit?->Expiration_Date?->format('Y-m-d H:i'),
            'patient' => $this->patientTail($a),
            'override_reason' => $a->Override_Reason,
            'allocated_at' => $a->Allocated_At?->format('Y-m-d H:i'),
            'transfused_at' => $a->Transfused_At?->format('Y-m-d H:i'),
        ];
    }
}
