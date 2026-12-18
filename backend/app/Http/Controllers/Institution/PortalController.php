<?php

namespace App\Http\Controllers\Institution;

use App\Http\Controllers\Controller;
use App\Models\Institution;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Institution portal (university, company...): the join code to share with members, the members' contribution
 * and the leaderboards (national and in the institution's city, by points or by points per member so a small
 * institution can compete with a large one). Only aggregated figures: no member is ever named here.
 */
class PortalController extends Controller
{
    public function overview(Request $request)
    {
        $institution = $this->mine($request);
        $year = now()->startOfYear();
        $cities = DB::table('location')->pluck('Name', 'Location_ID');

        $leaderboard = Institution::orderByDesc('Total_Points')->orderBy('Name')
            ->get(['Institution_ID', 'Name', 'Type', 'Total_Points', 'Member_Size', 'Location_ID'])
            ->map(fn ($i) => [
                'name' => $i->Name, 'type' => $i->Type, 'points' => $i->Total_Points, 'per_member' => $this->perMember($i),
                'city_id' => $i->Location_ID, 'city' => $cities[$i->Location_ID] ?? null,
                'mine' => $i->Institution_ID === $institution->Institution_ID,
            ])->values();
        $rankIn = fn ($rows, $key) => $rows->sortByDesc($key)->values()->search(fn ($r) => $r['mine']) + 1;
        $inCity = $leaderboard->where('city_id', $institution->Location_ID)->values();

        return [
            'name' => $institution->Name,
            'type' => $institution->Type,
            'city' => $cities[$institution->Location_ID] ?? null,
            'join_code' => $institution->Join_Code,
            'members' => DB::table('donor')->where('Institution_ID', $institution->Institution_ID)->count(),
            'member_size' => $institution->Member_Size,
            'total_points' => $institution->Total_Points,
            'points_per_member' => $this->perMember($institution),
            'bags_donated' => DB::table('blood_unit as u')
                ->join('reward as r', fn ($j) => $j->on('r.Source_ID', '=', 'u.Appointment_ID')->where('r.Source_Type', 'Appointment'))
                ->where('r.Institution_ID', $institution->Institution_ID)->distinct()->count('u.Blood_Unit_ID'),
            'rank' => $rankIn($leaderboard, 'points'),
            'ratio_rank' => $rankIn($leaderboard, 'per_member'),
            'city_rank' => $institution->Location_ID ? $rankIn($inCity, 'points') : null,
            'institutions' => $leaderboard->count(),
            'points_this_year' => (int) DB::table('reward')->where('Institution_ID', $institution->Institution_ID)
                ->where('Created_At', '>=', $year)->sum(DB::raw('Points * Multiplier')),
            'leaderboard' => $leaderboard->map(fn ($r) => array_diff_key($r, ['city_id' => 0]) + ['same_city' => $institution->Location_ID && $r['city_id'] === $institution->Location_ID]),
        ];
    }

    /** A new join code (the old one stops working at once), for example after it was shared too widely. */
    public function newJoinCode(Request $request)
    {
        $institution = $this->mine($request);
        $code = Institution::newJoinCode();
        $institution->update(['Join_Code' => $code]);

        return ['join_code' => $code];
    }

    private function mine(Request $request): Institution
    {
        return Institution::where('Admin_ID', $request->user()->Staff_ID)->firstOrFail();
    }

    /** Points per declared member: the fair comparison between institutions of different sizes. */
    private function perMember(Institution $i): float
    {
        return round($i->Total_Points / max(1, $i->Member_Size), 2);
    }
}
