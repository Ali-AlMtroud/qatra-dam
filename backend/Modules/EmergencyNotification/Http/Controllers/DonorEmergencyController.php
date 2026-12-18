<?php

namespace Modules\EmergencyNotification\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\EmergencyNotification\Contracts\FacilityDirectory;
use Modules\EmergencyNotification\Models\EmergencyResponse;
use Modules\EmergencyNotification\Models\NotificationPreference;
use Modules\EmergencyNotification\Services\EmergencyCoordinator;

/** Donor side: open calls addressed to me, accept (books an emergency appointment) or decline, my call preferences. */
class DonorEmergencyController extends Controller
{
    public function __construct(private EmergencyCoordinator $coordinator, private FacilityDirectory $facilities) {}

    public function index(Request $request)
    {
        return EmergencyResponse::with('emergency')
            ->where('Donor_ID', $request->user()->getKey())
            ->where('Notified_At', '>=', now()->subDay())
            ->whereIn('Response', ['Pending', 'Accepted'])
            ->orderByDesc('Response_ID')->get()
            ->filter(fn ($r) => $r->Response === 'Accepted' || in_array($r->emergency->Status, EmergencyCoordinator::OPEN, true))
            ->map(fn ($r) => [
                'id' => $r->Response_ID,
                'response' => $r->Response,
                'facility' => $this->facilities->find($r->emergency->Facility_ID)?->name,
                'blood_type' => $r->emergency->Blood_Type,
                'product' => $r->emergency->Product_Type,
                'urgency' => $r->emergency->Urgency_Level,
                'notified_at' => $r->Notified_At->format('Y-m-d H:i'),
            ])->values();
    }

    public function respond(Request $request, int $id)
    {
        $data = $request->validate(['accept' => 'required|boolean', 'self_assessment' => 'array', 'self_assessment.*' => 'boolean']);

        return $this->coordinator->respond($request->user()->getKey(), $id, $data['accept'], $data['self_assessment'] ?? []);
    }

    public function preferences(Request $request)
    {
        return $this->presentPreferences(NotificationPreference::firstWhere('Donor_ID', $request->user()->getKey()));
    }

    public function updatePreferences(Request $request)
    {
        $data = $request->validate([
            'emergency_enabled' => 'required|boolean',
            'quiet_start' => 'nullable|date_format:H:i|required_with:quiet_end',
            'quiet_end' => 'nullable|date_format:H:i|required_with:quiet_start|different:quiet_start',
        ]);
        $pref = NotificationPreference::updateOrCreate(['Donor_ID' => $request->user()->getKey()], [
            'Emergency_Enabled' => $data['emergency_enabled'],
            'Quiet_Start' => $data['quiet_start'] ?? null,
            'Quiet_End' => $data['quiet_end'] ?? null,
        ]);

        return $this->presentPreferences($pref);
    }

    private function presentPreferences(?NotificationPreference $p): array
    {
        return [
            'emergency_enabled' => $p?->Emergency_Enabled ?? true,
            'quiet_start' => $p?->Quiet_Start ? substr($p->Quiet_Start, 0, 5) : null,
            'quiet_end' => $p?->Quiet_End ? substr($p->Quiet_End, 0, 5) : null,
        ];
    }
}
