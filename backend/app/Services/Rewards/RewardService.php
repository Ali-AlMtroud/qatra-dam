<?php

namespace App\Services\Rewards;

use App\Models\Appointment;
use App\Models\Badge;
use App\Models\Donor;
use App\Models\DonorBadge;
use App\Models\Reward;
use Illuminate\Support\Facades\DB;

/** Points, levels and badges (Gamification). Every award is tied to its source, so it is never given twice. */
class RewardService
{
    /**
     * Adds points for one source (Source_Type + Source_ID are unique in REWARD).
     * Returns the points added, or 0 when this source was already rewarded.
     */
    public function award(Donor $donor, int $points, int $multiplier, string $reason, string $sourceType, int $sourceId): int
    {
        return DB::transaction(function () use ($donor, $points, $multiplier, $reason, $sourceType, $sourceId) {
            if (Reward::where(['Source_Type' => $sourceType, 'Source_ID' => $sourceId])->lockForUpdate()->exists()) {
                return 0;
            }
            Reward::create([
                'Donor_ID' => $donor->Donor_ID, 'Institution_ID' => $donor->Institution_ID,
                'Points' => $points, 'Multiplier' => $multiplier, 'Reason' => $reason,
                'Source_Type' => $sourceType, 'Source_ID' => $sourceId, 'Created_At' => now(),
            ]);
            $total = $points * $multiplier;
            $donor->Points_Balance += $total;
            $donor->Level = self::levelFor($donor->Points_Balance);
            $donor->save();
            if ($donor->Institution_ID) {
                DB::table('institution')->where('Institution_ID', $donor->Institution_ID)->increment('Total_Points', $total);
            }

            return $total;
        });
    }

    public static function levelFor(int $points): string
    {
        foreach (config('qatra.rewards.levels') as $level => $from) {   // highest first
            if ($points >= $from) {
                return $level;
            }
        }

        return 'Bronze';
    }

    /** The next level and the points it starts at, or null at the top level. */
    public static function nextLevel(int $points): ?array
    {
        $next = null;
        foreach (config('qatra.rewards.levels') as $level => $from) {
            if ($points < $from) {
                $next = ['level' => $level, 'at' => $from];
            }
        }

        return $next;
    }

    /**
     * Gives the badges whose criteria are now met. $donation is the donation that was just accepted,
     * $transfused is true when one of the donor's bags reached a patient.
     *
     * @return string[] names of the new badges
     */
    public function grantBadges(Donor $donor, ?Appointment $donation = null, bool $transfused = false): array
    {
        $donations = $donor->appointments()->withoutGlobalScope('facility')->whereIn('Outcome', ['Completed', 'Complication']);
        $count = (clone $donations)->count();
        $date = $donation?->Scheduled_Time ?? now();

        $earned = array_keys(array_filter([
            'FIRST_DROP' => $count >= 1,
            'HERO_5' => $count >= 5,
            'HERO_10' => $count >= 10,
            'HERO_20' => $count >= 20,
            'REGULAR_DONOR' => (clone $donations)->where('Scheduled_Time', '>', $date->copy()->subYear())->count() >= 3,
            'PLATELET_DONOR' => $donation?->Donation_Type === 'Platelets',
            'EMERGENCY_RESPONDER' => (bool) $donation?->Is_Emergency,
            'WORLD_DONOR_DAY' => $donation && $date->month === 6 && abs($date->day - 14) <= 3,   // World Blood Donor Day week (14 June)
            'RARE_BLOOD' => $count >= 1 && str_ends_with($donor->Blood_Type, '-'),
            'AMBASSADOR' => $count >= 1 && $donor->Is_Ambassador,
            'LIFE_SAVER' => $transfused,
        ]));

        $have = DonorBadge::where('Donor_ID', $donor->Donor_ID)->pluck('Badge_ID');
        $new = Badge::whereIn('Code', $earned)->whereNotIn('Badge_ID', $have)->get();
        foreach ($new as $badge) {
            DonorBadge::create(['Donor_ID' => $donor->Donor_ID, 'Badge_ID' => $badge->Badge_ID, 'Awarded_At' => now()]);
        }

        return $new->pluck('Name')->all();
    }
}
