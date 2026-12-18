<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Imports the five-year CSV dataset (one file per ERD table) into the database.
 * The folder is QATRA_DATA_PATH, or ../data next to the backend. Empty cells become NULL.
 */
class FiveYearDataSeeder extends Seeder
{
    /** Parents before children, so the data also loads with foreign key checks on. */
    private const TABLES = [
        'role', 'location', 'facility', 'staff', 'institution', 'donor', 'recovery_period_rule', 'badge',
        'safety_threshold', 'shift_capacity', 'appointment', 'blood_unit', 'transfer', 'allocation', 'reward',
        'donor_badge', 'deferral_record', 'permission_delegation', 'system_log',
        'emergency_call', 'emergency_response', 'notification', 'device_token',
    ];

    private const CHUNK = 1000;

    public function run(): void
    {
        $dir = env('QATRA_DATA_PATH', base_path('../data'));
        DB::connection()->disableQueryLog();
        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        try {
            foreach (self::TABLES as $table) {
                $file = "{$dir}/{$table}.csv";
                if (! is_file($file)) {
                    throw new RuntimeException("Missing data file: {$file}");
                }
                DB::table($table)->truncate();
                $started = microtime(true);
                $rows = $this->import($table, $file);
                $this->command?->info(sprintf('%-22s %10s rows  %5.1fs', $table, number_format($rows), microtime(true) - $started));
            }
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }
    }

    private function import(string $table, string $file): int
    {
        $handle = fopen($file, 'r');
        $header = fgetcsv($handle, escape: '');
        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]);   // UTF-8 BOM
        $batch = [];
        $count = 0;

        while (($row = fgetcsv($handle, escape: '')) !== false) {
            if ($row === [null]) {
                continue;   // blank line
            }
            $batch[] = array_combine($header, array_map(fn ($v) => $v === '' ? null : $v, $row));
            if (count($batch) === self::CHUNK) {
                DB::table($table)->insert($batch);
                $count += count($batch);
                $batch = [];
            }
        }
        if ($batch) {
            DB::table($table)->insert($batch);
            $count += count($batch);
        }
        fclose($handle);

        return $count;
    }
}
