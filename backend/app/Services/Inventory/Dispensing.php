<?php

namespace App\Services\Inventory;

use App\Events\DonationEvent;
use App\Models\Allocation;
use App\Models\Appointment;
use App\Models\BloodUnit;
use App\Models\Staff;
use App\Models\SystemLog;
use App\Services\Rescue\RescueSourceService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Dispensing a bag to a patient: FEFO (first expiry, first out) reservation, transfusion, release.
 * The reservation runs in a transaction with the bag rows locked, so one bag is never given twice.
 */
class Dispensing
{
    /** Bags of this facility that can be dispensed now, nearest expiry first. */
    public function fefoQuery(int $facilityId, string $bloodType, string $product)
    {
        return BloodUnit::where(['Current_Facility_ID' => $facilityId, 'Blood_Type' => $bloodType, 'Product_Type' => $product, 'Status' => 'Available'])
            ->where('Expiration_Date', '>', now())
            ->whereDoesntHave('transfers', fn ($q) => $q->whereIn('Status', RescueSourceService::OPEN_TRANSFER))   // promised to another facility
            ->orderBy('Expiration_Date')
            ->orderBy('Blood_Unit_ID');
    }

    /**
     * Reserves a bag for a patient. Without a barcode the system picks the FEFO bag; another bag needs a reason.
     *
     * @param  array{blood_type: string, product: string, patient_national_id: string, patient_phone: string, ambassador_consent?: bool, barcode?: ?string, override_reason?: ?string}  $d
     */
    public function reserve(Staff $staff, array $d): Allocation
    {
        return DB::transaction(function () use ($staff, $d) {
            $fefo = $this->fefoQuery($staff->Facility_ID, $d['blood_type'], $d['product'])->lockForUpdate()->first();
            if (! $fefo) {
                throw ValidationException::withMessages(['blood_type' => __('No available bag of this type and product. Request a transfer.')]);
            }
            $unit = $fefo;
            $override = null;
            if (! empty($d['barcode']) && $d['barcode'] !== $fefo->Barcode) {
                $unit = $this->fefoQuery($staff->Facility_ID, $d['blood_type'], $d['product'])->where('Barcode', $d['barcode'])->lockForUpdate()->first();
                if (! $unit) {
                    throw ValidationException::withMessages(['barcode' => __('This bag is not available for this blood type and product.')]);
                }
                $override = trim((string) ($d['override_reason'] ?? ''));
                if ($override === '') {
                    throw ValidationException::withMessages(['override_reason' => __('Bag :fefo expires first. Give a reason to dispense another bag.', ['fefo' => $fefo->Barcode])]);
                }
            }

            $unit->moveTo('Reserved');

            return Allocation::create([
                'Blood_Unit_ID' => $unit->Blood_Unit_ID,
                'Patient_National_ID' => $d['patient_national_id'],   // encrypted by the model cast
                'Patient_Phone' => $d['patient_phone'],
                'Ambassador_Consent' => (bool) ($d['ambassador_consent'] ?? false),
                'Allocated_By' => $staff->Staff_ID,
                'Override_Reason' => $override,
                'Allocated_At' => now(),
            ]);
        });
    }

    /** The patient received the bag: final state, points and the "your blood saved a life" message for the donor. */
    public function transfuse(Staff $staff, Allocation $allocation): Allocation
    {
        $unit = $this->ownUnit($staff, $allocation);
        DB::transaction(function () use ($unit, $allocation) {
            $unit->moveTo('Transfused');
            $allocation->update(['Transfused_At' => now()]);
        });

        $donorId = Appointment::withoutGlobalScope('facility')->whereKey($unit->Appointment_ID)->value('Donor_ID');
        DonationEvent::dispatch('transfused', $donorId, [
            'allocation_id' => $allocation->Allocation_ID,
            'facility' => $staff->facility->Name,
            'points' => config('qatra.rewards.transfusion'),
        ]);

        return $allocation->refresh();
    }

    /** Not used (failed crossmatch, patient no longer needs it): the bag goes back to stock. */
    public function release(Staff $staff, Allocation $allocation, string $reason): void
    {
        $unit = $this->ownUnit($staff, $allocation);
        DB::transaction(function () use ($staff, $unit, $allocation, $reason) {
            $unit->moveTo('Available');
            SystemLog::create([
                'Staff_ID' => $staff->Staff_ID, 'Facility_ID' => $staff->Facility_ID, 'Action' => 'Released a reserved bag',
                'Entity_Affected' => 'blood_unit', 'Entity_ID' => $unit->Blood_Unit_ID, 'Timestamp' => now(),
                'Details' => ['barcode' => $unit->Barcode, 'reason' => $reason],
            ]);
            $allocation->delete();   // Blood_Unit_ID is unique in ALLOCATION: the bag can be reserved again
        });
    }

    private function ownUnit(Staff $staff, Allocation $allocation): BloodUnit
    {
        $unit = BloodUnit::where('Current_Facility_ID', $staff->Facility_ID)->find($allocation->Blood_Unit_ID);
        if (! $unit || $unit->Status !== 'Reserved') {
            throw ValidationException::withMessages(['allocation' => __('This reservation is not open in your facility.')]);
        }

        return $unit;
    }
}
