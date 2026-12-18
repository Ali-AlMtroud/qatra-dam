<?php

namespace App\Http\Controllers\Donor;

use App\Http\Controllers\Controller;
use App\Models\Badge;
use App\Models\Reward;
use App\Services\Rewards\RewardService;
use Illuminate\Http\Request;

/** The donor's points, level, badges (earned and still to earn) and the history of rewards. */
class RewardController extends Controller
{
    public function show(Request $request)
    {
        $donor = $request->user();
        $earned = $donor->donorBadges()->pluck('Awarded_At', 'Badge_ID');

        return response()->json([
            'points' => $donor->Points_Balance,
            'level' => $donor->Level,
            'next_level' => RewardService::nextLevel($donor->Points_Balance),
            'badges' => Badge::orderBy('Badge_ID')->get()->map(fn (Badge $b) => [
                'code' => $b->Code,
                'name' => __($b->Name),
                'criteria' => __($b->Criteria),
                'earned_at' => isset($earned[$b->Badge_ID]) ? substr((string) $earned[$b->Badge_ID], 0, 10) : null,
            ]),
            'history' => Reward::where('Donor_ID', $donor->Donor_ID)->orderByDesc('Reward_ID')->limit(20)->get()
                ->map(fn (Reward $r) => [
                    'points' => $r->Points * $r->Multiplier,
                    'multiplier' => $r->Multiplier,
                    'reason' => __($r->Reason),
                    'date' => $r->Created_At?->toDateString(),
                ]),
        ]);
    }
}
