<?php

namespace Modules\EmergencyNotification\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\EmergencyNotification\Models\EmergencyCall;
use Modules\EmergencyNotification\Services\EmergencyCoordinator;

/** Blood bank manager: launch an emergency call for the facility, follow the responders live, close it. Nurse: walk-in donors. */
class EmergencyCallController extends Controller
{
    public function __construct(private EmergencyCoordinator $coordinator) {}

    public function index(Request $request)
    {
        return EmergencyCall::where('Facility_ID', $request->user()->Facility_ID)
            ->orderByDesc('Emergency_ID')->limit(20)->get()
            ->map(fn ($call) => $this->coordinator->summary($call));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'scope' => 'required|in:Hospital,Regional,National',
            'blood_type' => 'required|in:A+,A-,B+,B-,AB+,AB-,O+,O-',
            'product' => 'required|in:RBC,Whole Blood,Platelets,Plasma',
            'urgency' => 'required|in:Low,Medium,High,Critical',
            'target' => 'required|integer|min:1|max:100',
        ]);
        $user = $request->user();
        $call = $this->coordinator->launch($user->getKey(), $user->Facility_ID, $data);

        return response()->json($this->coordinator->summary($call), 201);
    }

    /** Nurse: the facility's open calls, for a donor who comes without an appointment. */
    public function open(Request $request)
    {
        return EmergencyCall::where('Facility_ID', $request->user()->Facility_ID)->whereIn('Status', EmergencyCoordinator::OPEN)
            ->orderByDesc('Emergency_ID')->get()
            ->map(fn ($call) => ['id' => $call->Emergency_ID, 'blood_type' => $call->Blood_Type, 'product' => $call->Product_Type,
                'urgency' => $call->Urgency_Level, 'accepted' => $call->Accepted_Count, 'target' => $call->Target_Donors]);
    }

    public function walkIn(Request $request)
    {
        $data = $request->validate(['emergency_id' => 'required|integer', 'donor_id' => 'required|integer']);
        $user = $request->user();

        return response()->json($this->coordinator->walkIn($user->getKey(), $user->Facility_ID, $data['emergency_id'], $data['donor_id']), 201);
    }

    public function close(Request $request, int $id)
    {
        $call = EmergencyCall::where('Facility_ID', $request->user()->Facility_ID)->findOrFail($id);

        return $this->coordinator->summary($this->coordinator->close($call));
    }
}
