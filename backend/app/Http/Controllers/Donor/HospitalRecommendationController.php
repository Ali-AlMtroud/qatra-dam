<?php

namespace App\Http\Controllers\Donor;

use App\Http\Controllers\Controller;
use App\Services\Recommendation\HospitalRecommendationService;
use Illuminate\Http\Request;

class HospitalRecommendationController extends Controller
{
    public function index(Request $request, HospitalRecommendationService $service)
    {
        $data = $request->validate([
            'donation_type' => 'required|in:Whole Blood,Plasma,Platelets,Double Red Cells',
        ]);
        $donor = $request->user();   // donors sign in as themselves (App\Models\Donor)

        if (! $donor->isEligible()) {   // recovery period and deferrals, already used by booking
            return response()->json([
                'eligible'       => false,
                'remaining_days' => $donor->remainingDays(),
            ], 422);
        }

        return response()->json([
            'eligible'         => true,
            'donor_blood_type' => $donor->Blood_Type,
            'hospitals'        => $service->recommend($donor, $data['donation_type']),
        ]);
    }
}
