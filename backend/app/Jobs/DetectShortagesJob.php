<?php

namespace App\Jobs;

use App\Models\Facility;
use App\Notifications\ShortageDetected;
use App\Services\Rescue\RescueSourceService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;

/** Every hour: find (facility, blood type, product) below the safety threshold and propose sources. */
class DetectShortagesJob implements ShouldQueue
{
    use Dispatchable, Queueable;

    public function handle(RescueSourceService $rescue): void
    {
        $shortages = DB::table('safety_threshold as s')
            ->join('facility as f', 'f.Facility_ID', '=', 's.Facility_ID')
            ->leftJoin('blood_unit as u', function ($j) {
                $j->on('u.Current_Facility_ID', '=', 's.Facility_ID')
                  ->on('u.Blood_Type', '=', 's.Blood_Type')
                  ->on('u.Product_Type', '=', 's.Product_Type')
                  ->where('u.Status', '=', 'Available');
            })
            ->where('f.Status', 'Active')
            ->groupBy('s.Facility_ID', 's.Blood_Type', 's.Product_Type', 's.Min_Units')
            ->havingRaw('COUNT(u.Blood_Unit_ID) < s.Min_Units')
            ->get(['s.Facility_ID', 's.Blood_Type', 's.Product_Type', 's.Min_Units',
                   DB::raw('COUNT(u.Blood_Unit_ID) AS stock')]);

        foreach ($shortages as $s) {
            $facility = Facility::find($s->Facility_ID);
            $quantity = $s->Min_Units - $s->stock;
            $result = $rescue->plan($facility, $s->Blood_Type, $s->Product_Type, $quantity, 'High');
            $facility->inventorySupervisors()->each->notify(new ShortageDetected($s, $result));
        }
    }
}
