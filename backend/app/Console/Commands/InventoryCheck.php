<?php

namespace App\Console\Commands;

use App\Events\InventoryEvent;
use App\Models\BloodUnit;
use App\Models\Facility;
use App\Models\Transfer;
use App\Services\Inventory\CustodyTransfer;
use App\Services\Inventory\StockOverview;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Hourly inventory job:
 *  1. bags past their expiry date become Expired (they already stopped counting as stock);
 *  2. shortages below the safety threshold are announced to the facility's inventory staff (once a day per item);
 *  3. transfers in transit for too long are announced to the receiving inventory staff and to the managers of both
 *     facilities (once per transfer).
 */
class InventoryCheck extends Command
{
    protected $signature = 'qatra:inventory-check';

    protected $description = 'Expire old bags, detect shortages and late transfers';

    public function handle(StockOverview $stock, CustodyTransfer $transfers): int
    {
        $expired = 0;
        BloodUnit::where('Status', 'Available')->where('Expiration_Date', '<=', now())
            ->chunkById(500, function ($units) use (&$expired) {
                foreach ($units as $unit) {
                    $unit->moveTo('Expired');
                    $expired++;
                }
            }, 'Blood_Unit_ID');

        $shortages = 0;
        foreach (Facility::where('Status', 'Active')->whereIn('Type', ['Hospital', 'Blood Bank'])->get() as $facility) {
            $items = collect($stock->shortages($facility->Facility_ID))
                ->reject(fn ($s) => Cache::has("shortage:{$facility->Facility_ID}:{$s['blood_type']}:{$s['product']}:".today()->toDateString()));
            if ($items->isEmpty()) {
                continue;
            }
            foreach ($items as $s) {
                Cache::put("shortage:{$facility->Facility_ID}:{$s['blood_type']}:{$s['product']}:".today()->toDateString(), true, now()->endOfDay());
            }
            $shortages += $items->count();
            InventoryEvent::dispatch('shortage', $transfers->inventoryStaff($facility->Facility_ID), [
                'items' => $items->map(fn ($s) => "{$s['blood_type']} {$s['product']} ({$s['available']}/{$s['min']})")->implode('، '),
            ]);
        }

        $hours = config('qatra.inventory.late_transfer_hours');
        $late = 0;
        Transfer::with(['bloodUnit' => fn ($q) => $q->withoutGlobalScope('facility'), 'fromFacility:Facility_ID,Name', 'toFacility:Facility_ID,Name'])
            ->where('Status', 'In Transit')->where('Initiated_At', '<', now()->subHours($hours))->get()
            ->reject(fn ($t) => Cache::has("transfer:late:{$t->Transfer_ID}"))
            ->each(function ($t) use ($transfers, $hours, &$late) {
                Cache::put("transfer:late:{$t->Transfer_ID}", true, now()->addDay());
                $staff = array_unique(array_merge($transfers->inventoryStaff($t->To_Facility_ID),
                    $transfers->managers($t->To_Facility_ID), $transfers->managers($t->From_Facility_ID)));
                InventoryEvent::dispatch('transfer_late', $staff, ['barcode' => $t->bloodUnit->Barcode, 'hours' => $hours,
                    'from' => $t->fromFacility?->Name, 'to' => $t->toFacility?->Name]);
                $late++;
            });

        $this->info("Expired: {$expired}, new shortages: {$shortages}, late transfers: {$late}");

        return self::SUCCESS;
    }
}
