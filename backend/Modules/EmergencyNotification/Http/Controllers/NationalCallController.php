<?php

namespace Modules\EmergencyNotification\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use Modules\EmergencyNotification\Contracts\FacilityDirectory;
use Modules\EmergencyNotification\Models\EmergencyCall;
use Modules\EmergencyNotification\Services\EmergencyCoordinator;

/**
 * Ministry of Health: a regional or national emergency call for a facility in need (a disaster, a rare type).
 * The donors who accept are booked at that facility, exactly as for a call launched by its manager.
 */
class NationalCallController extends Controller
{
    public function __construct(private EmergencyCoordinator $coordinator, private FacilityDirectory $facilities) {}

    public function index()
    {
        return EmergencyCall::orderByDesc('Emergency_ID')->limit(30)->get()->map(fn ($call) => $this->present($call));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'facility_id' => 'required|integer',
            'scope' => 'required|in:Regional,National',
            'blood_type' => 'required|in:A+,A-,B+,B-,AB+,AB-,O+,O-',
            'product' => 'required|in:RBC,Whole Blood,Platelets,Plasma',
            'urgency' => 'required|in:Low,Medium,High,Critical',
            'target' => 'required|integer|min:1|max:500',
        ]);
        if (! $this->facilities->find($data['facility_id'])) {
            throw ValidationException::withMessages(['facility_id' => __('This facility does not exist.')]);
        }
        $call = $this->coordinator->launch($request->user()->getKey(), $data['facility_id'], $data);

        return response()->json($this->present($call), 201);
    }

    public function close(int $id)
    {
        return $this->present($this->coordinator->close(EmergencyCall::findOrFail($id)));
    }

    private function present(EmergencyCall $call): array
    {
        return $this->coordinator->summary($call) + ['facility' => $this->facilities->find((int) $call->Facility_ID)?->name];
    }
}
