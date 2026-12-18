<?php

namespace App\Services\Rescue;

use App\Models\Facility;
use App\Services\Inventory\StockReader;
use App\Support\Geo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class RescueSourceService
{
    /** Transfers that still hold their bag (it cannot be offered or dispensed elsewhere). */
    public const OPEN_TRANSFER = ['Requested', 'Initiated', 'In Transit'];

    public function __construct(private StockReader $stock) {}

    /**
     * Plans where $quantity bags should come from.
     * Returns ['plan' => [...], 'covered' => n, 'missing' => n, 'suggest_emergency_call' => bool].
     */
    public function plan(Facility $requester, string $bloodType, string $product, int $quantity, string $urgency): array
    {
        $cfg = config('qatra.rescue');
        $plan = [];
        $missing = $quantity;

        foreach (BloodCompatibility::sources($bloodType, $product) as $type) {
            $candidates = $this->candidates($requester, $type, $product, $urgency, $cfg);
            foreach ($candidates->sortByDesc('score') as $c) {
                $allowed = $c['surplus'] > 0 ? $c['surplus'] : ($urgency === 'Critical' ? 1 : 0);
                $take = min($missing, $allowed, count($c['units']));
                if ($take <= 0) {
                    continue;
                }
                $units = array_slice($c['units'], 0, $take);   // nearest expiry first (FEFO)
                $this->hold($units, $requester->Facility_ID, $cfg['hold_minutes']);
                $plan[] = [
                    'facility_id'     => $c['facility']->Facility_ID,
                    'name'            => $c['facility']->Name,
                    'blood_type'      => $type,
                    'score'           => round($c['score'], 2),
                    'travel_minutes'  => (int) round($c['travel']),
                    'surplus'         => $c['surplus'],
                    'units'           => $units,
                    'needs_approval'  => $c['surplus'] <= 0,   // Critical request from a facility without surplus
                    'substitute'      => $type !== $bloodType,
                ];
                $missing -= $take;
                if ($missing === 0) {
                    break 2;
                }
            }
        }

        return [
            'plan'                   => $plan,
            'covered'                => $quantity - $missing,
            'missing'                => $missing,
            'suggest_emergency_call' => $missing > 0,
        ];
    }

    /** Score = 0.35 Surplus_n + 0.25 Expiry urgency + 0.30 (1 - Travel_n) + 0.10 Reliability. */
    public static function score(float $surplusN, float $expiryUrgency, float $travelN, float $reliability, array $w): float
    {
        return $w['surplus'] * $surplusN + $w['expiry'] * $expiryUrgency
             + $w['travel'] * (1 - $travelN) + $w['reliability'] * $reliability;
    }

    /** 1 - days left / horizon (10 days for red cells, 5 for platelets), clamped to [0, 1]. */
    public static function expiryUrgency(float $daysLeft, string $product): float
    {
        $horizon = $product === 'Platelets' ? 5 : 10;

        return max(0.0, min(1.0, 1 - $daysLeft / $horizon));
    }

    private function candidates(Facility $requester, string $type, string $product, string $urgency, array $cfg): Collection
    {
        $others = Facility::query()
            ->where('Status', 'Active')
            ->whereIn('Type', ['Hospital', 'Blood Bank'])
            ->where('Facility_ID', '!=', $requester->Facility_ID)
            ->get();
        $ids = $others->pluck('Facility_ID');
        $min = $this->stock->minUnits($ids, $type, $product);

        $rows = $others->map(function ($f) use ($requester, $type, $product, $min, $cfg) {
            $travel = $this->travelMinutes($f, $requester, $cfg);
            $margin = $cfg['margin_hours'][$product] * 60;
            $units = DB::table('blood_unit')
                ->where(['Current_Facility_ID' => $f->Facility_ID, 'Blood_Type' => $type,
                         'Product_Type' => $product, 'Status' => 'Available'])
                ->where('Expiration_Date', '>=', now()->addMinutes($travel + $margin))
                ->whereNotExists(fn ($q) => $q->from('transfer')   // already promised to another facility
                    ->whereColumn('transfer.Blood_Unit_ID', 'blood_unit.Blood_Unit_ID')
                    ->whereIn('transfer.Status', self::OPEN_TRANSFER))
                ->orderBy('Expiration_Date')
                ->get(['Blood_Unit_ID', 'Expiration_Date'])
                ->reject(fn ($u) => ! in_array(Cache::get("rescue:hold:{$u->Blood_Unit_ID}"), [null, $requester->Facility_ID], true))   // held for another request
                ->values();
            if ($units->isEmpty()) {
                return null;
            }
            $use = $this->stock->expectedUse(collect([$f->Facility_ID]), $type, $product, $travel / 1440)[$f->Facility_ID] ?? 0;
            $surplus = (int) floor($units->count() - ($min[$f->Facility_ID] ?? 0) - $use);
            $daysLeft = now()->diffInHours($units->first()->Expiration_Date) / 24;

            return [
                'facility' => $f,
                'units'    => $units->pluck('Blood_Unit_ID')->all(),
                'surplus'  => $surplus,
                'travel'   => $travel,
                'expiry'   => self::expiryUrgency($daysLeft, $product),
                'reliability' => $this->reliability($f->Facility_ID),
            ];
        })->filter()->filter(fn ($c) => $c['surplus'] > 0 || $urgency === 'Critical');

        $maxSurplus = max(1, $rows->max('surplus') ?? 1);

        return $rows->map(function ($c) use ($maxSurplus, $cfg) {
            $c['score'] = self::score(
                max(0, $c['surplus']) / $maxSurplus,
                $c['expiry'],
                min($c['travel'] / 100, 1),
                $c['reliability'],
                $cfg['weights'],
            );

            return $c;
        });
    }

    /** Average real duration of past transfers between the two facilities, else an estimate from the distance. */
    private function travelMinutes(Facility $from, Facility $to, array $cfg): float
    {
        // averaged in PHP over the last 50 transfers, so the query runs on MySQL and on the SQLite used by the tests
        $avg = DB::table('transfer')
            ->where(['From_Facility_ID' => $from->Facility_ID, 'To_Facility_ID' => $to->Facility_ID, 'Status' => 'Confirmed'])
            ->whereNotNull('Initiated_At')->whereNotNull('Confirmed_At')
            ->latest('Confirmed_At')->limit(50)
            ->get(['Initiated_At', 'Confirmed_At'])
            ->avg(fn ($t) => (strtotime($t->Confirmed_At) - strtotime($t->Initiated_At)) / 60);

        return $avg ?: $cfg['prepare_minutes']
            + $cfg['minutes_per_km'] * Geo::km($from->Latitude, $from->Longitude, $to->Latitude, $to->Longitude);
    }

    /** 1 - share of cancelled or damaged transfers sent by this facility. */
    private function reliability(int $facilityId): float
    {
        $row = DB::table('transfer')
            ->where('From_Facility_ID', $facilityId)
            ->selectRaw("COUNT(*) AS total, SUM(Status IN ('Cancelled', 'Damaged')) AS failed")
            ->first();

        return $row->total ? 1 - $row->failed / $row->total : 1.0;
    }

    /** Hide the proposed bags from other requests for a few minutes. */
    private function hold(array $unitIds, int $requesterId, int $minutes): void
    {
        foreach ($unitIds as $id) {
            Cache::put("rescue:hold:{$id}", $requesterId, now()->addMinutes($minutes));
        }
    }
}
