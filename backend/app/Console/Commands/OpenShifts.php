<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Opens the coming days' shifts of every active facility, copying each facility's latest shift pattern
 * (beds, nurses, hours). Managers adjust them later from their dashboard (week 3).
 */
class OpenShifts extends Command
{
    protected $signature = 'qatra:open-shifts {--days=14 : how many days ahead}';

    protected $description = 'Create shift capacity for the coming days so donors can book appointments';

    public function handle(): int
    {
        $created = 0;
        $facilities = DB::table('facility')->where('Status', 'Active')->where('Type', '!=', 'Mobile Unit')->get();

        foreach ($facilities as $facility) {
            $lastDate = DB::table('shift_capacity')->where('Facility_ID', $facility->Facility_ID)->max('Shift_Date');
            if (! $lastDate) {
                continue;
            }
            $pattern = DB::table('shift_capacity')
                ->where(['Facility_ID' => $facility->Facility_ID, 'Shift_Date' => $lastDate])
                ->get(['Shift_Start', 'Shift_End', 'Beds_Count', 'Nurses_Count']);

            for ($i = 0; $i <= (int) $this->option('days'); $i++) {
                $day = today()->addDays($i);
                if ($day->isFriday() && $facility->Type !== 'Blood Bank') {
                    continue;   // weekly holiday except at blood banks
                }
                foreach ($pattern as $shift) {
                    $exists = DB::table('shift_capacity')->where([
                        'Facility_ID' => $facility->Facility_ID, 'Shift_Date' => $day->toDateString(), 'Shift_Start' => $shift->Shift_Start,
                    ])->exists();
                    if (! $exists) {
                        DB::table('shift_capacity')->insert([
                            'Facility_ID' => $facility->Facility_ID, 'Shift_Date' => $day->toDateString(),
                            'Shift_Start' => $shift->Shift_Start, 'Shift_End' => $shift->Shift_End,
                            'Beds_Count' => $shift->Beds_Count, 'Nurses_Count' => $shift->Nurses_Count,
                        ]);
                        $created++;
                    }
                }
            }
        }
        $this->info("Shifts created: {$created}");

        return self::SUCCESS;
    }
}
