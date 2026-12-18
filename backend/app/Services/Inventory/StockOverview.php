<?php

namespace App\Services\Inventory;

use App\Services\Rescue\RescueSourceService;
use App\Support\DonationRules;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** One facility's stock: per blood type and product, against its safety thresholds. */
class StockOverview
{
    /** Products kept in stock (the bags made by DonationRules::PRODUCTS). */
    public const PRODUCTS = ['RBC', 'Plasma', 'Platelets'];

    /** Why a bag was lost: expired, failed screening (contamination), damaged in transport, or a defective bag. */
    public const WASTE_REASON_SQL = "CASE WHEN Status = 'Expired' THEN 'expired'
        WHEN Rejection_Reason LIKE 'Positive screening%' OR Rejection_Reason LIKE 'Inconclusive%' THEN 'screening'
        WHEN Rejection_Reason LIKE 'Damaged in transfer%' THEN 'transport' ELSE 'defect' END";

    /**
     * Lost bags of a query on blood_unit, counted by reason.
     *
     * @return array{expired: int, screening: int, transport: int, defect: int}
     */
    public static function wasteReasons(Builder $units): array
    {
        $counts = $units->whereIn('Status', ['Expired', 'Discarded'])
            ->selectRaw(self::WASTE_REASON_SQL.' AS reason, COUNT(*) AS n')->groupBy('reason')->pluck('n', 'reason');

        return collect(['expired', 'screening', 'transport', 'defect'])->mapWithKeys(fn ($r) => [$r => (int) ($counts[$r] ?? 0)])->all();
    }

    /**
     * @return array<int, array{blood_type: string, product: string, available: int, expiring: int, incoming: int, min: int, status: string}>
     */
    public function matrix(int $facilityId): array
    {
        $available = $this->grouped(DB::table('blood_unit')
            ->where(['Current_Facility_ID' => $facilityId, 'Status' => 'Available'])
            ->where('Expiration_Date', '>', now()));
        $expiring = $this->grouped(DB::table('blood_unit')
            ->where(['Current_Facility_ID' => $facilityId, 'Status' => 'Available'])
            ->whereBetween('Expiration_Date', [now(), now()->addDays(config('qatra.inventory.expiring_days'))]));
        $incoming = $this->grouped(DB::table('blood_unit')
            ->join('transfer', 'transfer.Blood_Unit_ID', '=', 'blood_unit.Blood_Unit_ID')
            ->where('transfer.To_Facility_ID', $facilityId)
            ->whereIn('transfer.Status', RescueSourceService::OPEN_TRANSFER));
        $min = DB::table('safety_threshold')->where('Facility_ID', $facilityId)->get()
            ->mapWithKeys(fn ($t) => ["{$t->Blood_Type}|{$t->Product_Type}" => (int) $t->Min_Units]);

        $rows = [];
        foreach (self::PRODUCTS as $product) {
            foreach (DonationRules::BLOOD_TYPES as $type) {
                $key = "{$type}|{$product}";
                $have = $available[$key] ?? 0;
                $needed = $min[$key] ?? 0;
                $rows[] = [
                    'blood_type' => $type, 'product' => $product,
                    'available' => $have, 'expiring' => $expiring[$key] ?? 0, 'incoming' => $incoming[$key] ?? 0, 'min' => $needed,
                    'status' => match (true) {
                        $needed > 0 && $have === 0 => 'critical',
                        $have < $needed => 'low',
                        default => 'ok',
                    },
                ];
            }
        }

        return $rows;
    }

    /** Rows below the threshold even after counting the bags already on their way. */
    public function shortages(int $facilityId): array
    {
        return array_values(array_map(
            fn ($r) => $r + ['missing' => $r['min'] - $r['available'] - $r['incoming']],
            array_filter($this->matrix($facilityId), fn ($r) => $r['available'] + $r['incoming'] < $r['min']),
        ));
    }

    private function grouped($query): array
    {
        return $query->groupBy('blood_unit.Blood_Type', 'blood_unit.Product_Type')
            ->selectRaw('blood_unit.Blood_Type AS t, blood_unit.Product_Type AS p, COUNT(*) AS n')
            ->get()
            ->mapWithKeys(fn ($r) => ["{$r->t}|{$r->p}" => (int) $r->n])
            ->all();
    }
}
