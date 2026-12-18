<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Moves the five-year synthetic data forward so that it ends yesterday (bags, stock, recent use and eligibility
 * become current again). The shift is a whole number of weeks, so weekdays (Friday closures) stay the same.
 *
 * Only rows imported from ../data are touched (primary key within the CSV row count) and only values written by the
 * generator (before APP_ACTIVITY_FROM), never what the application wrote since. Dates of birth are not shifted.
 * Running it again shifts only the remaining gap, so it is safe to repeat; --back undoes a shift.
 */
class ShiftDataDates extends Command
{
    protected $signature = 'qatra:shift-dates {--dry-run : Show the plan without changing anything} {--back= : Shift back by this number of days}';

    protected $description = 'Shift the five-year data dates so the data ends yesterday';

    /** Values from this moment on were written by the application, not by the data generator. */
    private const APP_ACTIVITY_FROM = '2026-11-01';

    private const SKIP_COLUMNS = ['donor.DOB'];

    public function handle(): int
    {
        $last = DB::table('shift_capacity')->where('Capacity_ID', '<=', $this->dataRows('shift_capacity'))->max('Shift_Date');
        $days = $this->option('back') !== null
            ? -abs((int) $this->option('back'))
            : intdiv((int) now()->subDay()->startOfDay()->diffInDays($last, true), 7) * 7;
        if ($days === 0) {
            $this->info("The data already ends on {$last}: nothing to shift.");

            return self::SUCCESS;
        }
        $this->info(sprintf('Data ends on %s; shifting by %d days (%d weeks).', $last, $days, intdiv($days, 7)));

        $db = DB::getDatabaseName();
        $columns = collect(DB::select(
            "SELECT TABLE_NAME t, COLUMN_NAME c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND DATA_TYPE IN ('date', 'datetime', 'timestamp')",
            [$db],
        ))->reject(fn ($r) => in_array("{$r->t}.{$r->c}", self::SKIP_COLUMNS, true))->groupBy('t');

        foreach ($columns as $table => $cols) {
            $rows = $this->dataRows($table);
            if ($rows === null) {
                continue;   // framework tables (tokens, jobs...) are not part of the data
            }
            $pk = DB::selectOne("SELECT COLUMN_NAME c FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND CONSTRAINT_NAME = 'PRIMARY'", [$db, $table])->c;
            $limit = $days > 0 ? self::APP_ACTIVITY_FROM : now()->addYears(5)->toDateString();
            // each value moves only if it came from the generator; NULLs and application values stay as they are
            $sets = $cols->map(fn ($r) => "`{$r->c}` = IF(`{$r->c}` < '{$limit}', DATE_ADD(`{$r->c}`, INTERVAL {$days} DAY), `{$r->c}`)")->implode(', ');
            if ($this->option('dry-run')) {
                $this->line("  {$table}: {$cols->pluck('c')->implode(', ')} (rows 1..{$rows})");

                continue;
            }
            $started = microtime(true);
            $changed = DB::update("UPDATE `{$table}` SET {$sets} WHERE `{$pk}` <= ?", [$rows]);
            $this->line(sprintf('  %-22s %8d rows  %.1fs', $table, $changed, microtime(true) - $started));
        }

        if (! $this->option('dry-run')) {
            DB::table('system_log')->insert([
                'Action' => 'Shifted the five-year data dates', 'Entity_Affected' => 'database', 'Timestamp' => now(),
                'Details' => json_encode(['days' => $days, 'data_ended' => $last]),
            ]);
        }

        return self::SUCCESS;
    }

    /** Rows imported from the CSV of this table (their IDs are 1..n), or null when the table has no data file. */
    private function dataRows(string $table): ?int
    {
        $file = base_path("../data/{$table}.csv");
        if (! is_file($file)) {
            return null;
        }
        $lines = 0;
        $h = fopen($file, 'r');
        while (fgets($h) !== false) {
            $lines++;
        }
        fclose($h);

        return $lines - 1;   // header
    }
}
