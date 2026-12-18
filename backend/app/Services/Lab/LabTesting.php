<?php

namespace App\Services\Lab;

use App\Events\DonationEvent;
use App\Models\BloodUnit;
use App\Models\DeferralRecord;
use App\Models\Staff;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Record Viral Test Results (Table 3-4). The technician works "blind": only barcodes and products, never the donor.
 * The results belong to the donation, so they are applied to every bag collected from it.
 */
class LabTesting
{
    private const MARKERS = ['hiv' => 'HIV', 'hbv' => 'HBV', 'hcv' => 'HCV', 'syphilis' => 'Syphilis'];

    /** Bags of this laboratory waiting for results, oldest first. */
    public function queue(): Collection
    {
        return BloodUnit::whereIn('Status', ['Collected', 'Under Testing'])
            ->orderBy('Collection_Date')
            ->get(['Blood_Unit_ID', 'Barcode', 'Appointment_ID', 'Product_Type', 'Collection_Date', 'Status']);
    }

    /** Opens a bag by its barcode; the donation's bags move to Under Testing. */
    public function open(string $barcode): BloodUnit
    {
        $unit = BloodUnit::where('Barcode', $barcode)->first();
        if (! $unit) {
            throw ValidationException::withMessages(['barcode' => __('No bag with this barcode in your laboratory.')]);
        }
        foreach ($this->siblings($unit) as $bag) {
            if ($bag->Status === 'Collected') {
                $bag->moveTo('Under Testing');
            }
        }

        return $unit->refresh();
    }

    /** @return array{passed: bool, status: string, bags: string[]} */
    public function record(Staff $technician, string $barcode, array $r): array
    {
        $unit = $this->open($barcode);
        if ($unit->Status !== 'Under Testing') {
            throw ValidationException::withMessages(['barcode' => __('The results of this bag were already recorded.')]);
        }
        $bags = $this->siblings($unit);
        $positive = array_values(array_map(fn ($k) => self::MARKERS[$k], array_keys(array_filter(
            array_intersect_key($r, self::MARKERS), fn ($v) => $v === 'Positive',
        ))));
        $inconclusive = ! empty($r['inconclusive']);
        [$result, $status, $reason] = match (true) {
            $inconclusive => ['Inconclusive', 'Discarded', 'Inconclusive screening result, bag discarded by policy'],
            (bool) $positive => ['Failed', 'Discarded', 'Positive screening: '.implode(', ', $positive)],
            default => ['Passed', 'Available', null],
        };

        DB::transaction(function () use ($technician, $unit, $bags, $r, $result, $status, $reason, $positive) {
            foreach ($bags as $bag) {
                $bag->moveTo($status, [
                    'Confirmed_Blood_Type' => $r['blood_type'], 'Blood_Type' => $r['blood_type'],
                    'HIV_Result' => $r['hiv'], 'HBV_Result' => $r['hbv'], 'HCV_Result' => $r['hcv'], 'Syphilis_Result' => $r['syphilis'],
                    'Test_Result' => $result, 'Test_Date' => now(), 'Tested_By' => $technician->Staff_ID,   // electronic signature
                    'Rejection_Reason' => $reason,
                ]);
            }
            $donor = $this->donorOf($unit);
            if ($donor->Blood_Type !== $r['blood_type']) {
                $donor->update(['Blood_Type' => $r['blood_type']]);   // the laboratory's grouping is the reference
            }
            if ($positive && $donor->Medical_Status !== 'Permanent Deferral') {
                DeferralRecord::create([
                    'Donor_ID' => $donor->Donor_ID, 'Facility_ID' => $technician->Facility_ID, 'Created_By' => $technician->Staff_ID,
                    'Type' => 'Permanent', 'Reason' => "Positive {$positive[0]} screening test", 'Start_Date' => today(),
                ]);
                $donor->update(['Medical_Status' => 'Permanent Deferral', 'Next_Eligibility_Date' => null]);
            }
        });

        if (! $inconclusive) {
            DonationEvent::dispatch('tested', $this->donorOf($unit)->Donor_ID, ['passed' => ! $positive, 'appointment_id' => $unit->Appointment_ID]);
        }

        return ['passed' => $result === 'Passed', 'status' => $status, 'bags' => $bags->pluck('Barcode')->all()];
    }

    /** Defective bag (torn, clotted, wrong volume): removed from use without touching the donor. */
    public function dispose(string $barcode, string $reason): BloodUnit
    {
        $unit = BloodUnit::where('Barcode', $barcode)->first();
        if (! $unit || ! $unit->canMoveTo('Discarded')) {
            throw ValidationException::withMessages(['barcode' => __('This bag cannot be discarded.')]);
        }
        $unit->moveTo('Discarded', ['Rejection_Reason' => $reason]);

        return $unit;
    }

    /** The bag may have been collected at another facility (a collection center sends bags to its blood bank). */
    private function donorOf(BloodUnit $unit)
    {
        return $unit->appointment()->withoutGlobalScope('facility')->first()->donor;
    }

    /** All bags collected in the same donation (scoped to this laboratory). */
    private function siblings(BloodUnit $unit): Collection
    {
        return BloodUnit::where('Appointment_ID', $unit->Appointment_ID)->get();
    }
}
