<?php

namespace App\Services\Donation;

use App\Support\DonationRules;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Free appointment times of a facility on one day: every 30 minutes inside each shift,
 * as long as fewer donors overlap that time than the shift can take (beds and nurses on duty).
 */
class SlotFinder
{
    public const STEP_MINUTES = 30;

    /** @return array<int, array{time: string, free: int}> */
    public function slots(int $facilityId, CarbonImmutable $date, string $donationType, ?int $ignoreAppointmentId = null): array
    {
        $duration = DonationRules::DURATION[$donationType];
        $busy = $this->busyIntervals($facilityId, $date, $ignoreAppointmentId);
        $slots = [];

        foreach ($this->shifts($facilityId, $date) as $shift) {
            $start = $date->setTimeFromTimeString($shift->Shift_Start);
            $end = $date->setTimeFromTimeString($shift->Shift_End);
            for ($t = $start; $t->addMinutes($duration) <= $end; $t = $t->addMinutes(self::STEP_MINUTES)) {
                if ($t <= now()) {
                    continue;
                }
                $free = $this->capacity($shift) - $this->overlapping($busy, $t, $t->addMinutes($duration));
                if ($free > 0) {
                    $slots[] = ['time' => $t->format('H:i'), 'free' => $free];
                }
            }
        }

        return $slots;
    }

    /** Donors at the same time: limited by the beds and by the nurses on duty (each supervises a few donors). */
    public function capacity(object $shift): int
    {
        $byNurses = $shift->Nurses_Count === null ? PHP_INT_MAX : (int) $shift->Nurses_Count * config('qatra.booking.donors_per_nurse');

        return min((int) $shift->Beds_Count, $byNurses);
    }

    /** Re-checked inside the booking transaction, after the shift rows are locked. */
    public function isFree(int $facilityId, CarbonImmutable $start, string $donationType, ?int $ignoreAppointmentId = null): bool
    {
        return in_array($start->format('H:i'), array_column(
            $this->slots($facilityId, $start->startOfDay(), $donationType, $ignoreAppointmentId), 'time',
        ), true);
    }

    /** Locks the day's shift rows so two donors cannot take the last bed at the same moment. */
    public function lockDay(int $facilityId, CarbonImmutable $date): void
    {
        DB::table('shift_capacity')
            ->where(['Facility_ID' => $facilityId, 'Shift_Date' => $date->toDateString()])
            ->lockForUpdate()
            ->get();
    }

    private function shifts(int $facilityId, CarbonImmutable $date)
    {
        return DB::table('shift_capacity')
            ->where(['Facility_ID' => $facilityId, 'Shift_Date' => $date->toDateString()])
            ->orderBy('Shift_Start')
            ->get();
    }

    private function busyIntervals(int $facilityId, CarbonImmutable $date, ?int $ignore): array
    {
        return DB::table('appointment')
            ->where('Facility_ID', $facilityId)
            // a range on the column (not DATE(...)) so MySQL uses the (Facility_ID, Scheduled_Time, Status) index
            ->where('Scheduled_Time', '>=', $date->startOfDay())->where('Scheduled_Time', '<', $date->startOfDay()->addDay())
            ->whereIn('Status', ['Scheduled', 'Checked In', 'In Progress'])
            ->when($ignore, fn ($q) => $q->where('Appointment_ID', '!=', $ignore))
            ->get(['Scheduled_Time', 'Duration'])
            ->map(fn ($a) => [CarbonImmutable::parse($a->Scheduled_Time), CarbonImmutable::parse($a->Scheduled_Time)->addMinutes($a->Duration)])
            ->all();
    }

    private function overlapping(array $busy, CarbonImmutable $from, CarbonImmutable $to): int
    {
        return count(array_filter($busy, fn ($b) => $b[0] < $to && $b[1] > $from));
    }
}
