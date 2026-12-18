<?php

namespace App\Http\Controllers\Ministry;

use App\Http\Controllers\Controller;
use App\Models\BloodUnit;
use App\Services\Inventory\StockOverview;
use App\Support\DonationRules;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;

/**
 * Ministry of Health: the national picture. Stock by blood type, rare (negative) types, the efficiency of each
 * facility, the waste trend across the five years, and the full lifecycle of one bag for an audit.
 * Donor identities never appear here.
 */
class DashboardController extends Controller
{
    public function overview()
    {
        $stock = DB::table('blood_unit')->where('Status', 'Available')->where('Expiration_Date', '>', now())
            ->groupBy('Blood_Type', 'Product_Type')->selectRaw('Blood_Type AS t, Product_Type AS p, COUNT(*) AS n')->get();
        $eligible = DB::table('donor')->where('Medical_Status', 'Eligible')
            ->where(fn ($q) => $q->whereNull('Next_Eligibility_Date')->orWhere('Next_Eligibility_Date', '<=', today()))
            ->groupBy('Blood_Type')->pluck(DB::raw('COUNT(*)'), 'Blood_Type');
        $month = now()->startOfMonth();
        $pipeline = DB::table('blood_unit')->whereIn('Status', ['Reserved', 'Collected', 'Under Testing'])
            ->groupBy('Blood_Type', 'Status')->selectRaw('Blood_Type AS t, Status AS s, COUNT(*) AS n')->get();

        return [
            'by_type' => collect(DonationRules::BLOOD_TYPES)->map(fn ($type) => [
                'blood_type' => $type,
                'rbc' => (int) $stock->where('t', $type)->where('p', 'RBC')->sum('n'),
                'total' => (int) $stock->where('t', $type)->sum('n'),
                'reserved' => (int) $pipeline->where('t', $type)->where('s', 'Reserved')->sum('n'),
                'under_testing' => (int) $pipeline->where('t', $type)->whereIn('s', ['Collected', 'Under Testing'])->sum('n'),
                'eligible_donors' => (int) ($eligible[$type] ?? 0),
                'rare' => str_ends_with($type, '-'),
            ]),
            'by_product' => $stock->groupBy('p')->map(fn ($g) => (int) $g->sum('n')),
            'donors' => DB::table('donor')->count(),
            'eligible_donors' => (int) $eligible->sum(),
            'facilities' => DB::table('facility')->where('Status', 'Active')->count(),
            'donations_month' => DB::table('appointment')->where('Scheduled_Time', '>=', $month)->whereIn('Outcome', ['Completed', 'Complication'])->count(),
            'transfused_month' => DB::table('allocation')->where('Transfused_At', '>=', $month)->count(),
            'shortages' => $this->shortageCount(),
            'waste_reasons' => StockOverview::wasteReasons(DB::table('blood_unit')->where('Expiration_Date', '>=', now()->subYear())),
        ];
    }

    /** Last 90 days per hospital / blood bank: collected, transfused, wasted, waste rate, current stock and shortages. */
    public function facilities()
    {
        $since = now()->subDays(90);
        $collected = DB::table('blood_unit')->where('Collection_Date', '>=', $since)->groupBy('Collected_At_Facility_ID')
            ->pluck(DB::raw('COUNT(*)'), 'Collected_At_Facility_ID');
        $transfused = DB::table('allocation as a')->join('blood_unit as u', 'u.Blood_Unit_ID', '=', 'a.Blood_Unit_ID')
            ->where('a.Transfused_At', '>=', $since)->groupBy('u.Current_Facility_ID')->pluck(DB::raw('COUNT(*)'), 'u.Current_Facility_ID');
        $wasted = DB::table('blood_unit')->whereIn('Status', ['Expired', 'Discarded'])->where('Expiration_Date', '>=', $since)
            ->groupBy('Current_Facility_ID')->pluck(DB::raw('COUNT(*)'), 'Current_Facility_ID');
        $stock = DB::table('blood_unit')->where('Status', 'Available')->where('Expiration_Date', '>', now())
            ->groupBy('Current_Facility_ID')->pluck(DB::raw('COUNT(*)'), 'Current_Facility_ID');
        $shortages = $this->shortagesByFacility();

        return DB::table('facility as f')->join('location as l', 'l.Location_ID', '=', 'f.Location_ID')
            ->whereIn('f.Type', ['Hospital', 'Blood Bank'])->orderBy('f.Name')
            ->get(['f.Facility_ID', 'f.Name', 'f.Type', 'f.Status', 'l.Name as city'])
            ->map(function ($f) use ($collected, $transfused, $wasted, $stock, $shortages) {
                $used = ($transfused[$f->Facility_ID] ?? 0) + ($wasted[$f->Facility_ID] ?? 0);

                return [
                    'id' => $f->Facility_ID, 'name' => $f->Name, 'type' => $f->Type, 'status' => $f->Status, 'city' => $f->city,
                    'collected' => (int) ($collected[$f->Facility_ID] ?? 0),
                    'transfused' => (int) ($transfused[$f->Facility_ID] ?? 0),
                    'wasted' => (int) ($wasted[$f->Facility_ID] ?? 0),
                    'waste_rate' => $used ? round(($wasted[$f->Facility_ID] ?? 0) / $used * 100, 1) : 0,
                    'stock' => (int) ($stock[$f->Facility_ID] ?? 0),
                    'shortages' => (int) ($shortages[$f->Facility_ID] ?? 0),
                ];
            })->values();
    }

    /** Where a blood type is in stock (the rare negative types by default): facilities with valid bags, most first. */
    public function rareStock(Request $request)
    {
        $data = $request->validate(['blood_type' => ['nullable', Rule::in(DonationRules::BLOOD_TYPES)]]);
        $types = isset($data['blood_type']) ? [$data['blood_type']] : array_values(array_filter(DonationRules::BLOOD_TYPES, fn ($t) => str_ends_with($t, '-')));

        return DB::table('blood_unit as u')->join('facility as f', 'f.Facility_ID', '=', 'u.Current_Facility_ID')
            ->join('location as l', 'l.Location_ID', '=', 'f.Location_ID')
            ->whereIn('u.Blood_Type', $types)->where('u.Status', 'Available')->where('u.Expiration_Date', '>', now())
            ->groupBy('f.Facility_ID', 'f.Name', 'f.Status', 'l.Name', 'u.Blood_Type')
            ->selectRaw("f.Facility_ID AS id, f.Name AS facility, f.Status AS status, l.Name AS city, u.Blood_Type AS blood_type,
                SUM(u.Product_Type = 'RBC') AS rbc, SUM(u.Product_Type = 'Platelets') AS platelets, SUM(u.Product_Type = 'Plasma') AS plasma,
                COUNT(*) AS total, MIN(u.Expiration_Date) AS first_expiry")
            ->orderByDesc('total')->get()
            ->map(fn ($r) => ['id' => (int) $r->id, 'facility' => $r->facility, 'status' => $r->status, 'city' => $r->city,
                'blood_type' => $r->blood_type, 'rbc' => (int) $r->rbc, 'platelets' => (int) $r->platelets, 'plasma' => (int) $r->plasma,
                'total' => (int) $r->total, 'first_expiry' => substr((string) $r->first_expiry, 0, 10)]);
    }

    /** Bags per collection year: how many reached a patient and how many were lost (expired or discarded). */
    public function wasteTrend()
    {
        return DB::table('blood_unit')
            ->selectRaw("SUBSTR(Collection_Date, 1, 4) AS y, COUNT(*) AS total,
                SUM(CASE WHEN Status = 'Transfused' THEN 1 ELSE 0 END) AS transfused,
                SUM(CASE WHEN Status = 'Expired' THEN 1 ELSE 0 END) AS expired,
                SUM(CASE WHEN Status = 'Discarded' THEN 1 ELSE 0 END) AS discarded")
            ->groupBy('y')->orderBy('y')->get()
            ->map(fn ($r) => [
                'year' => $r->y, 'total' => (int) $r->total, 'transfused' => (int) $r->transfused,
                'expired' => (int) $r->expired, 'discarded' => (int) $r->discarded,
                'waste_rate' => $r->total ? round(($r->expired + $r->discarded) / $r->total * 100, 1) : 0,
            ]);
    }

    /** Lifecycle of one bag: collection, tests, transfers, dispensing and every audited event (no donor identity). */
    public function unit(string $barcode)
    {
        $u = BloodUnit::withoutGlobalScopes()->with(['collectedAtFacility:Facility_ID,Name', 'currentFacility:Facility_ID,Name', 'tester:Staff_ID,Full_Name'])
            ->where('Barcode', $barcode)->firstOrFail();
        $names = DB::table('facility')->pluck('Name', 'Facility_ID');
        $events = collect([['time' => $u->Collection_Date, 'event' => 'collected', 'where' => $u->collectedAtFacility?->Name]]);
        if ($u->Test_Date) {
            $events->push(['time' => $u->Test_Date, 'event' => 'tested', 'where' => $u->collectedAtFacility?->Name, 'note' => $u->Test_Result, 'by' => $u->tester?->Full_Name]);
        }
        foreach (DB::table('transfer')->where('Blood_Unit_ID', $u->Blood_Unit_ID)->orderBy('Transfer_ID')->get() as $t) {
            $route = ($names[$t->From_Facility_ID] ?? '?').' → '.($names[$t->To_Facility_ID] ?? '?');
            $t->Initiated_At && $events->push(['time' => $t->Initiated_At, 'event' => 'sent', 'where' => $route]);
            $t->Confirmed_At && $events->push(['time' => $t->Confirmed_At, 'event' => strtolower($t->Status), 'where' => $route, 'note' => $t->Damage_Note]);
            $t->Cancelled_At && $events->push(['time' => $t->Cancelled_At, 'event' => 'cancelled', 'where' => $route]);
        }
        $a = DB::table('allocation')->where('Blood_Unit_ID', $u->Blood_Unit_ID)->first();
        if ($a) {
            $events->push(['time' => $a->Allocated_At, 'event' => 'reserved', 'where' => $u->currentFacility?->Name, 'note' => $a->Override_Reason]);
            $a->Transfused_At && $events->push(['time' => $a->Transfused_At, 'event' => 'transfused', 'where' => $u->currentFacility?->Name]);
        }
        if (in_array($u->Status, ['Expired', 'Discarded'], true)) {
            $events->push(['time' => $u->Status === 'Expired' ? $u->Expiration_Date : null, 'event' => strtolower($u->Status), 'where' => $u->currentFacility?->Name, 'note' => $u->Rejection_Reason]);
        }

        return [
            'barcode' => $u->Barcode, 'blood_type' => $u->Blood_Type, 'product' => $u->Product_Type, 'status' => $u->Status,
            'test_result' => $u->Test_Result, 'expires' => $u->Expiration_Date?->format('Y-m-d H:i'), 'at' => $u->currentFacility?->Name,
            'events' => $events->map(fn ($e) => ['time' => $e['time'] ? substr((string) $e['time'], 0, 16) : null] + $e)
                ->sortBy(fn ($e) => $e['time'] ?? '9999')->values(),
        ];
    }

    private function shortagesByFacility()
    {
        $available = DB::table('blood_unit')->where('Status', 'Available')->where('Expiration_Date', '>', now())
            ->groupBy('Current_Facility_ID', 'Blood_Type', 'Product_Type')
            ->selectRaw('Current_Facility_ID AS f, Blood_Type AS t, Product_Type AS p, COUNT(*) AS n')->get()
            ->keyBy(fn ($r) => "{$r->f}|{$r->t}|{$r->p}");

        return DB::table('safety_threshold')->where('Min_Units', '>', 0)->get()
            ->filter(fn ($t) => ($available["{$t->Facility_ID}|{$t->Blood_Type}|{$t->Product_Type}"]->n ?? 0) < $t->Min_Units)
            ->countBy('Facility_ID');
    }

    private function shortageCount(): int
    {
        return (int) $this->shortagesByFacility()->sum();
    }
}
