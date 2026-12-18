<?php

namespace App\Http\Controllers\Donor;

use App\Http\Controllers\Controller;
use App\Models\Institution;
use App\Models\Reward;
use App\Models\SystemLog;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The donor's institution (university, company...) from the account settings: join with a code, switch, or leave.
 * Each reward keeps the institution of the moment it was earned, so an old institution keeps the points
 * given while the donor was a member; only future points go to the new one.
 */
class InstitutionController extends Controller
{
    public function show(Request $request)
    {
        return $this->present($request->user());
    }

    /** PUT {join_code} joins or switches; {join_code: null} leaves. */
    public function update(Request $request)
    {
        $data = $request->validate(['join_code' => 'present|nullable|string|max:20']);
        $donor = $request->user();
        $new = null;
        if ($data['join_code'] !== null) {
            $new = Institution::where('Join_Code', strtoupper(trim($data['join_code'])))->first();
            if (! $new) {
                throw ValidationException::withMessages(['join_code' => __('No institution has this join code.')]);
            }
            if ($new->Institution_ID === $donor->Institution_ID) {
                throw ValidationException::withMessages(['join_code' => __('You are already a member of this institution.')]);
            }
        }

        $old = $donor->Institution_ID;
        $donor->update(['Institution_ID' => $new?->Institution_ID]);
        SystemLog::create([
            'Donor_ID' => $donor->Donor_ID, 'Action' => $new ? 'Joined an institution' : 'Left the institution',
            'Entity_Affected' => 'donor', 'Entity_ID' => $donor->Donor_ID, 'Timestamp' => now(),
            'Details' => ['from' => $old, 'to' => $new?->Institution_ID],
        ]);

        return $this->present($donor->refresh());
    }

    private function present($donor): array
    {
        $institution = $donor->institution;

        return [
            'institution' => $institution ? [
                'name' => $institution->Name,
                'type' => $institution->Type,
                'rank' => $institution->Rank,
                'total_points' => $institution->Total_Points,
                // points this donor earned while a member (the rewards keep their institution)
                'my_points' => (int) Reward::where(['Donor_ID' => $donor->Donor_ID, 'Institution_ID' => $institution->Institution_ID])
                    ->selectRaw('COALESCE(SUM(Points * Multiplier), 0) AS p')->value('p'),
            ] : null,
        ];
    }
}
