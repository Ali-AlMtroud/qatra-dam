<?php

namespace App\Services\Inventory;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Grouped stock figures for many facilities at once (one query each, no N+1). */
class StockReader
{
    /** Available units per facility. */
    public function available(Collection $facilityIds, string $bloodType, string $product): Collection
    {
        return DB::table('blood_unit')
            ->whereIn('Current_Facility_ID', $facilityIds)
            ->where(['Blood_Type' => $bloodType, 'Product_Type' => $product, 'Status' => 'Available'])
            ->where('Expiration_Date', '>', now())   // a bag past its expiry is not stock even before the expiry job marks it
            ->groupBy('Current_Facility_ID')
            ->selectRaw("Current_Facility_ID AS k, COUNT(*) AS n")
            ->pluck('n', 'k');
    }

    /** Minimum safe stock per facility. */
    public function minUnits(Collection $facilityIds, string $bloodType, string $product): Collection
    {
        return DB::table('safety_threshold')
            ->whereIn('Facility_ID', $facilityIds)
            ->where(['Blood_Type' => $bloodType, 'Product_Type' => $product])
            ->pluck('Min_Units', 'Facility_ID');
    }

    /** Expected use over the next $days days = average daily allocations of the last 30 days x $days. */
    public function expectedUse(Collection $facilityIds, string $bloodType, string $product, float $days): Collection
    {
        return DB::table('allocation as a')
            ->join('blood_unit as u', 'u.Blood_Unit_ID', '=', 'a.Blood_Unit_ID')
            ->whereIn('u.Current_Facility_ID', $facilityIds)
            ->where(['u.Blood_Type' => $bloodType, 'u.Product_Type' => $product])
            ->where('a.Allocated_At', '>=', now()->subDays(30))
            ->groupBy('u.Current_Facility_ID')
            ->selectRaw("u.Current_Facility_ID AS k, COUNT(*) / 30 * {$days} AS n")
            ->pluck('n', 'k');
    }

    /** Units on their way to each facility. */
    public function inTransit(Collection $facilityIds, string $bloodType, string $product): Collection
    {
        return DB::table('transfer as t')
            ->join('blood_unit as u', 'u.Blood_Unit_ID', '=', 't.Blood_Unit_ID')
            ->whereIn('t.To_Facility_ID', $facilityIds)
            ->whereIn('t.Status', ['Initiated', 'In Transit'])
            ->where(['u.Blood_Type' => $bloodType, 'u.Product_Type' => $product])
            ->groupBy('t.To_Facility_ID')
            ->selectRaw("t.To_Facility_ID AS k, COUNT(*) AS n")
            ->pluck('n', 'k');
    }
}
