<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\SafetyThreshold;
use App\Models\ShiftCapacity;
use App\Models\Staff;
use App\Models\SystemLog;
use App\Services\Inventory\StockOverview;
use App\Support\DonationRules;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Blood bank manager dashboard: key figures, safety thresholds, shift capacity, staff accounts (activate /
 * deactivate) and the audit trail of the facility. Every query is limited to the manager's facility.
 */
class BankController extends Controller
{
    public function overview(Request $request, StockOverview $stock)
    {
        $facility = $request->user()->Facility_ID;
        $since = now()->subDays(30);
        $matrix = collect($stock->matrix($facility));
        $collected = DB::table('blood_unit')->where('Collected_At_Facility_ID', $facility)->where('Collection_Date', '>=', $since)->count();
        $wasted = DB::table('blood_unit')->where('Current_Facility_ID', $facility)->whereIn('Status', ['Expired', 'Discarded'])
            ->where('Expiration_Date', '>=', $since)->count();
        $pipeline = DB::table('blood_unit')->where('Current_Facility_ID', $facility)->whereIn('Status', ['Reserved', 'Collected', 'Under Testing', 'In Transit'])
            ->groupBy('Status')->pluck(DB::raw('COUNT(*)'), 'Status');

        return [
            'available' => $matrix->sum('available'),
            'reserved' => (int) ($pipeline['Reserved'] ?? 0),
            'under_testing' => (int) (($pipeline['Collected'] ?? 0) + ($pipeline['Under Testing'] ?? 0)),
            'in_transit' => (int) ($pipeline['In Transit'] ?? 0),
            'below_threshold' => $matrix->where('status', '!=', 'ok')->count(),
            'expiring' => $matrix->sum('expiring'),
            'today_appointments' => DB::table('appointment')->where('Facility_ID', $facility)->where('Scheduled_Time', '>=', today())->where('Scheduled_Time', '<', today()->addDay())
                ->whereIn('Status', ['Scheduled', 'Checked In', 'In Progress', 'Completed'])->count(),
            'donations_30d' => DB::table('appointment')->where('Facility_ID', $facility)->where('Scheduled_Time', '>=', $since)
                ->whereIn('Outcome', ['Completed', 'Complication'])->count(),
            'transfused_30d' => DB::table('allocation as a')->join('blood_unit as u', 'u.Blood_Unit_ID', '=', 'a.Blood_Unit_ID')
                ->where('u.Current_Facility_ID', $facility)->where('a.Transfused_At', '>=', $since)->count(),
            'wasted_30d' => $wasted,
            'waste_rate' => $collected ? round($wasted / $collected * 100, 1) : 0,
            'waste_reasons' => StockOverview::wasteReasons(DB::table('blood_unit')->where('Current_Facility_ID', $facility)->where('Expiration_Date', '>=', $since)),
            'active_staff' => Staff::where(['Facility_ID' => $facility, 'Is_Active' => true])->count(),
            'daily' => $this->dailyDonations($facility),
        ];
    }

    /** The rows behind one figure of the overview (opened by clicking its tile), at most 100. */
    public function overviewDetails(Request $request, StockOverview $stock, string $key)
    {
        $facility = $request->user()->Facility_ID;
        $since = now()->subDays(30);
        $units = fn () => DB::table('blood_unit')->where('Current_Facility_ID', $facility)
            ->select('Barcode as barcode', 'Blood_Type as blood_type', 'Product_Type as product', 'Status as status', 'Expiration_Date as expires');
        $appointments = fn () => DB::table('appointment as a')->join('donor as d', 'd.Donor_ID', '=', 'a.Donor_ID')
            ->where('a.Facility_ID', $facility)
            ->select('a.Scheduled_Time as time', 'd.Full_Name as donor', 'd.Blood_Type as blood_type', 'a.Donation_Type as type', 'a.Status as status', 'a.Outcome as outcome');

        $rows = match ($key) {
            'available' => collect($stock->matrix($facility))->where('available', '>', 0)->values(),
            'belowThreshold' => collect($stock->matrix($facility))->where('status', '!=', 'ok')->values(),
            'reserved' => $units()->where('Status', 'Reserved')->orderBy('Expiration_Date')->limit(100)->get(),
            'underTesting' => $units()->whereIn('Status', ['Collected', 'Under Testing'])->orderBy('Expiration_Date')->limit(100)->get(),
            'expiring' => $units()->where('Status', 'Available')
                ->whereBetween('Expiration_Date', [now(), now()->addDays(config('qatra.inventory.expiring_days'))])
                ->orderBy('Expiration_Date')->limit(100)->get(),
            'today' => $appointments()->where('a.Scheduled_Time', '>=', today())->where('a.Scheduled_Time', '<', today()->addDay())
                ->whereIn('a.Status', ['Scheduled', 'Checked In', 'In Progress', 'Completed'])->orderBy('a.Scheduled_Time')->limit(100)->get(),
            'donations30' => $appointments()->where('a.Scheduled_Time', '>=', $since)
                ->whereIn('a.Outcome', ['Completed', 'Complication'])->orderByDesc('a.Scheduled_Time')->limit(100)->get(),
            'transfused30' => DB::table('allocation as a')->join('blood_unit as u', 'u.Blood_Unit_ID', '=', 'a.Blood_Unit_ID')
                ->where('u.Current_Facility_ID', $facility)->where('a.Transfused_At', '>=', $since)
                ->select('a.Transfused_At as time', 'u.Barcode as barcode', 'u.Blood_Type as blood_type', 'u.Product_Type as product')
                ->orderByDesc('a.Transfused_At')->limit(100)->get(),
            'wasteRate' => $units()->whereIn('Status', ['Expired', 'Discarded'])->where('Expiration_Date', '>=', $since)
                ->addSelect(DB::raw(StockOverview::WASTE_REASON_SQL.' AS reason'), 'Rejection_Reason as note')
                ->orderByDesc('Expiration_Date')->limit(100)->get(),
            'staff' => Staff::with('role')->where(['Facility_ID' => $facility, 'Is_Active' => true])->orderBy('Role_ID')->orderBy('Full_Name')->get()
                ->map(fn (Staff $s) => ['name' => $s->Full_Name, 'role' => $s->roleKey(), 'last_login' => $s->Last_Login?->format('Y-m-d H:i')]),
            default => abort(404),
        };

        return $rows->map(function ($row) {
            $row = (array) $row;
            foreach (['time', 'expires'] as $field) {
                if (! empty($row[$field])) {
                    $row[$field] = substr((string) $row[$field], 0, 16);   // Y-m-d H:i
                }
            }

            return $row;
        })->values();
    }

    /** Safety thresholds (minimum stock) for every blood type and product. */
    public function thresholds(Request $request)
    {
        return collect($this->matrixOfThresholds($request->user()->Facility_ID))->values();
    }

    public function saveThresholds(Request $request)
    {
        $data = $request->validate([
            'thresholds' => 'required|array|max:40',
            'thresholds.*.blood_type' => ['required', Rule::in(DonationRules::BLOOD_TYPES)],
            'thresholds.*.product' => ['required', Rule::in(StockOverview::PRODUCTS)],
            'thresholds.*.min_units' => 'required|integer|min:0|max:500',
        ]);
        $facility = $request->user()->Facility_ID;
        DB::transaction(function () use ($data, $facility) {
            foreach ($data['thresholds'] as $t) {
                // through the model so every change reaches the audit trail
                SafetyThreshold::updateOrCreate(
                    ['Facility_ID' => $facility, 'Blood_Type' => $t['blood_type'], 'Product_Type' => $t['product']],
                    ['Min_Units' => $t['min_units']],
                );
            }
        });

        return collect($this->matrixOfThresholds($facility))->values();
    }

    /** The shifts of the next 14 days (beds and nurses decide the free appointment times). */
    public function shifts(Request $request)
    {
        return ShiftCapacity::where('Facility_ID', $request->user()->Facility_ID)
            ->whereBetween('Shift_Date', [today()->toDateString(), today()->addDays(14)->toDateString()])
            ->orderBy('Shift_Date')->orderBy('Shift_Start')->get()
            ->map(fn ($s) => [
                'id' => $s->Capacity_ID, 'date' => substr((string) $s->Shift_Date, 0, 10),
                'start' => substr($s->Shift_Start, 0, 5), 'end' => substr($s->Shift_End, 0, 5),
                'beds' => $s->Beds_Count, 'nurses' => $s->Nurses_Count,
                'booked' => DB::table('appointment')->where('Facility_ID', $s->Facility_ID)
                    ->where('Scheduled_Time', '>=', Carbon::parse($s->Shift_Date)->startOfDay())->where('Scheduled_Time', '<', Carbon::parse($s->Shift_Date)->startOfDay()->addDay())
                    ->whereIn('Status', ['Scheduled', 'Checked In', 'In Progress'])->count(),
            ]);
    }

    public function saveShift(Request $request, int $id)
    {
        $shift = ShiftCapacity::where('Facility_ID', $request->user()->Facility_ID)->findOrFail($id);
        $data = $request->validate([
            'beds' => 'required|integer|min:0|max:'.max(1, (int) $request->user()->facility->Bed_Count),
            'nurses' => 'required|integer|min:0|max:100',
            'start' => 'required|date_format:H:i',
            'end' => 'required|date_format:H:i|after:start',
        ]);
        $shift->update(['Beds_Count' => $data['beds'], 'Nurses_Count' => $data['nurses'], 'Shift_Start' => $data['start'].':00', 'Shift_End' => $data['end'].':00']);

        return ['id' => $shift->Capacity_ID, 'beds' => $shift->Beds_Count, 'nurses' => $shift->Nurses_Count];
    }

    /** Staff of the facility (the manager's colleagues): role, status, last login. */
    public function staff(Request $request)
    {
        return Staff::with('role')->where('Facility_ID', $request->user()->Facility_ID)
            ->where('Staff_ID', '!=', $request->user()->Staff_ID)
            ->orderBy('Role_ID')->orderBy('Full_Name')->get()
            ->map(fn (Staff $s) => [
                'id' => $s->Staff_ID, 'name' => $s->Full_Name, 'username' => $s->Username, 'role' => $s->roleKey(),
                'active' => $s->Is_Active, 'two_factor' => $s->Two_Factor_Enabled, 'last_login' => $s->Last_Login?->format('Y-m-d H:i'),
            ]);
    }

    /** Deactivated accounts cannot sign in and lose their open sessions at once. */
    public function setActive(Request $request, int $id)
    {
        $data = $request->validate(['active' => 'required|boolean']);
        $target = Staff::with('role')->where('Facility_ID', $request->user()->Facility_ID)->findOrFail($id);
        if ($target->is($request->user()) || $target->hasRole('manager', 'admin', 'ministry')) {
            throw ValidationException::withMessages(['active' => __('You cannot change this account.')]);
        }
        $target->update(['Is_Active' => $data['active']]);
        if (! $data['active']) {
            $target->tokens()->delete();
        }

        return ['id' => $target->Staff_ID, 'active' => $target->Is_Active];
    }

    /** Audit trail of the facility, newest first, 50 per page; `q` filters on the action. */
    public function audit(Request $request)
    {
        $page = SystemLog::with('staff:Staff_ID,Full_Name')
            ->where('Facility_ID', $request->user()->Facility_ID)
            ->when($request->query('q'), fn ($q, $term) => $q->where('Action', 'like', '%'.$term.'%'))
            ->orderByDesc('Log_ID')
            ->paginate(50);

        return [
            'page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'items' => collect($page->items())->map(fn (SystemLog $l) => [
                'id' => $l->Log_ID, 'time' => $l->Timestamp?->format('Y-m-d H:i'), 'staff' => $l->staff?->Full_Name,
                'action' => $l->Action, 'entity' => $l->Entity_Affected, 'entity_id' => $l->Entity_ID, 'details' => $l->Details,
            ]),
        ];
    }

    private function matrixOfThresholds(int $facility): array
    {
        $saved = DB::table('safety_threshold')->where('Facility_ID', $facility)->get()
            ->keyBy(fn ($t) => "{$t->Blood_Type}|{$t->Product_Type}");
        $rows = [];
        foreach (StockOverview::PRODUCTS as $product) {
            foreach (DonationRules::BLOOD_TYPES as $type) {
                $rows[] = ['blood_type' => $type, 'product' => $product, 'min_units' => (int) ($saved["{$type}|{$product}"]->Min_Units ?? 0)];
            }
        }

        return $rows;
    }

    /** Donations per day for the last 30 days (for the chart). */
    private function dailyDonations(int $facility): array
    {
        $counts = DB::table('appointment')->where('Facility_ID', $facility)->where('Scheduled_Time', '>=', today()->subDays(29))
            ->whereIn('Outcome', ['Completed', 'Complication'])
            ->selectRaw('DATE(Scheduled_Time) AS d, COUNT(*) AS n')->groupBy('d')->pluck('n', 'd');
        $days = [];
        for ($i = 29; $i >= 0; $i--) {
            $d = today()->subDays($i)->toDateString();
            $days[] = ['date' => $d, 'value' => (int) ($counts[$d] ?? 0)];
        }

        return $days;
    }
}
