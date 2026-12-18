<?php

namespace App\Services\Recommendation;

use App\Models\Donor;
use App\Models\Facility;
use App\Services\Inventory\StockReader;
use App\Support\DonationRules;
use App\Support\Geo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class HospitalRecommendationService
{
    /** Product whose need a donation type covers. */
    private const PRODUCT = [
        'Whole Blood' => 'RBC', 'Double Red Cells' => 'RBC', 'Plasma' => 'Plasma', 'Platelets' => 'Platelets',
    ];

    private const BLOOD_TYPE_SHARE = [
        'A+' => 0.335, 'A-' => 0.04, 'B+' => 0.16, 'B-' => 0.02, 'AB+' => 0.06, 'AB-' => 0.01, 'O+' => 0.34, 'O-' => 0.035,
    ];

    public function __construct(private StockReader $stock) {}

    public function recommend(Donor $donor, string $donationType): array
    {
        $cfg = config('qatra.recommendation');
        $candidates = $this->candidates($donor, $donationType, $cfg['radius_km']);
        if ($candidates->isEmpty()) {
            $candidates = $this->candidates($donor, $donationType, $cfg['extended_radius_km']);
        }
        if ($candidates->isEmpty()) {
            return [];
        }

        $product = self::PRODUCT[$donationType];
        $need = $donor->Blood_Type === 'Unknown'
            ? $this->averageNeed($candidates, $product)
            : $this->need($candidates, $donor->Blood_Type, $product);
        $availability = $this->availability($candidates);

        return $candidates
            ->map(function ($f) use ($need, $availability, $cfg) {
                $proximity = exp(-$f->distance_km / $cfg['distance_scale_km']);
                $n = $need[$f->Facility_ID] ?? 0.0;
                $a = $availability[$f->Facility_ID] ?? 0.0;

                return [
                    'facility_id'  => $f->Facility_ID,
                    'name'         => $f->Name,
                    'distance_km'  => round($f->distance_km, 1),
                    'need'         => round($n, 2),
                    'proximity'    => round($proximity, 2),
                    'availability' => round($a, 2),
                    'score'        => round(self::score($n, $proximity, $a, $cfg['weights']), 2),
                    'reason'       => self::reason($n, $proximity, $a),
                ];
            })
            ->sortByDesc('score')
            ->take($cfg['top'])
            ->values()
            ->all();
    }

    /** Weighted score; kept static and pure so it is easy to unit test. */
    public static function score(float $need, float $proximity, float $availability, array $w): float
    {
        return $w['need'] * $need + $w['proximity'] * $proximity + $w['availability'] * $availability;
    }

    /** Need = (Min + ExpectedUse - Stock - Incoming) / (Min + ExpectedUse), clamped to [0, 1]. */
    public static function needValue(float $min, float $use, float $stock, float $incoming): float
    {
        $target = $min + $use;
        if ($target <= 0) {
            return 0.0;
        }

        return max(0.0, min(1.0, ($target - $stock - $incoming) / $target));
    }

    public static function reason(float $need, float $proximity, float $availability): string
    {
        return match (true) {
            $need >= 0.6         => 'urgent_need',
            $proximity >= 0.7    => 'nearest',
            $availability >= 0.7 => 'free_slots',
            default              => 'balanced',
        };
    }

    private function candidates(Donor $donor, string $donationType, float $radius): Collection
    {
        $home = $donor->location;   // LOCATION row with Latitude / Longitude

        return Facility::query()
            ->where('Status', 'Active')
            ->whereIn('Type', DonationRules::FACILITY_TYPES[$donationType])
            ->whereExists(fn ($q) => $q->from('shift_capacity')
                ->whereColumn('shift_capacity.Facility_ID', 'facility.Facility_ID')
                ->whereBetween('Shift_Date', [today(), today()->addDays(7)]))
            ->get()
            ->each(fn ($f) => $f->distance_km = Geo::km($home->Latitude, $home->Longitude, $f->Latitude, $f->Longitude))
            ->filter(fn ($f) => $f->distance_km <= $radius)
            ->values();
    }

    /** Need of every candidate facility for one blood type and product. */
    private function need(Collection $facilities, string $bloodType, string $product): array
    {
        $ids = $facilities->pluck('Facility_ID');
        $stock = $this->stock->available($ids, $bloodType, $product);
        $min = $this->stock->minUnits($ids, $bloodType, $product);
        $use = $this->stock->expectedUse($ids, $bloodType, $product, 7);
        $transit = $this->stock->inTransit($ids, $bloodType, $product);
        $booked = DB::table('appointment as a')
            ->join('donor as d', 'd.Donor_ID', '=', 'a.Donor_ID')
            ->whereIn('a.Facility_ID', $ids)
            ->where('a.Status', 'Scheduled')
            ->where('d.Blood_Type', $bloodType)
            ->whereBetween('a.Scheduled_Time', [now(), now()->addDays(7)])
            ->groupBy('a.Facility_ID')
            ->selectRaw("a.Facility_ID AS k, COUNT(*) AS n")
            ->pluck('n', 'k');

        $need = [];
        foreach ($ids as $id) {
            $incoming = ($booked[$id] ?? 0) + ($transit[$id] ?? 0);
            $need[$id] = self::needValue($min[$id] ?? 0, $use[$id] ?? 0, $stock[$id] ?? 0, $incoming);
        }

        return $need;
    }

    /** Donor with an unknown blood type: need averaged over all types by how common they are. */
    private function averageNeed(Collection $facilities, string $product): array
    {
        $total = [];
        foreach (self::BLOOD_TYPE_SHARE as $type => $share) {
            foreach ($this->need($facilities, $type, $product) as $id => $value) {
                $total[$id] = ($total[$id] ?? 0) + $share * $value;
            }
        }

        return $total;
    }

    /** Free share of the bed slots in the next three days. */
    private function availability(Collection $facilities): array
    {
        $ids = $facilities->pluck('Facility_ID');
        $capacity = DB::table('shift_capacity')
            ->whereIn('Facility_ID', $ids)
            ->whereBetween('Shift_Date', [today(), today()->addDays(3)])
            ->groupBy('Facility_ID')
            // beds x number of 30-minute slots in the shift
            ->selectRaw("Facility_ID AS k, SUM(Beds_Count * TIMESTAMPDIFF(MINUTE, Shift_Start, Shift_End) / 30) AS n")
            ->pluck('n', 'k');
        $booked = DB::table('appointment')
            ->whereIn('Facility_ID', $ids)
            ->whereIn('Status', ['Scheduled', 'Checked In'])
            ->whereBetween('Scheduled_Time', [now(), now()->addDays(3)])
            ->groupBy('Facility_ID')
            ->selectRaw("Facility_ID AS k, COUNT(*) AS n")
            ->pluck('n', 'k');

        $result = [];
        foreach ($ids as $id) {
            $cap = (float) ($capacity[$id] ?? 0);
            $result[$id] = $cap > 0 ? max(0.0, 1 - ($booked[$id] ?? 0) / $cap) : 0.0;
        }

        return $result;
    }
}
