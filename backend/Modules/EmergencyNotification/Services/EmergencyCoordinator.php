<?php

namespace Modules\EmergencyNotification\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\EmergencyNotification\Contracts\EmergencyBooking;
use Modules\EmergencyNotification\Contracts\FacilityDirectory;
use Modules\EmergencyNotification\Jobs\SendEmergencyBatchJob;
use Modules\EmergencyNotification\Models\EmergencyCall;
use Modules\EmergencyNotification\Models\EmergencyResponse;

/**
 * Launch Emergency Call (use case of chapter 3): the call is created, service 3 ranks the donors and the first batch
 * is notified at once; more batches follow until enough donors accept. Accepting books an emergency appointment.
 */
class EmergencyCoordinator
{
    /** Search radius by scope (km): around the hospital, the governorate, the whole country. */
    public const RADIUS = ['Hospital' => 10, 'Regional' => 40, 'National' => 500];

    public const OPEN = ['Open', 'In Progress'];

    public function __construct(private FacilityDirectory $facilities, private EmergencyBooking $booking, private PushSender $push) {}

    /** @param array{scope: string, blood_type: string, product: string, urgency: string, target: int} $d */
    public function launch(int $staffId, int $facilityId, array $d): EmergencyCall
    {
        $facility = $this->facilities->find($facilityId);
        if (EmergencyCall::where(['Facility_ID' => $facilityId, 'Blood_Type' => $d['blood_type'], 'Product_Type' => $d['product']])
            ->whereIn('Status', self::OPEN)->exists()) {
            throw ValidationException::withMessages(['blood_type' => __('An emergency call for this blood type is already open.')]);
        }

        $call = EmergencyCall::create([
            'Scope' => $d['scope'], 'Facility_ID' => $facilityId, 'Location_ID' => $facility->location_id, 'Created_By' => $staffId,
            'Blood_Type' => $d['blood_type'], 'Product_Type' => $d['product'], 'Urgency_Level' => $d['urgency'],
            'Target_Donors' => $d['target'], 'Radius_KM' => self::RADIUS[$d['scope']],
            'Accepted_Count' => 0, 'Current_Batch' => 0, 'Status' => 'Open', 'Created_At' => now(),
        ]);
        SendEmergencyBatchJob::dispatchSync($call->Emergency_ID);   // the first batch goes out now, not in 30 minutes

        return $call->refresh();
    }

    /** The donor answers. Accepting books the emergency appointment; when the target is reached the call is fulfilled. */
    public function respond(int $donorId, int $responseId, bool $accept, array $selfAssessment = []): array
    {
        $result = DB::transaction(function () use ($donorId, $responseId, $accept, $selfAssessment) {
            $response = EmergencyResponse::where('Donor_ID', $donorId)->lockForUpdate()->findOrFail($responseId);
            $call = EmergencyCall::lockForUpdate()->findOrFail($response->Emergency_ID);
            if ($response->Response === 'Accepted') {
                throw ValidationException::withMessages(['response' => __('You already accepted this call.')]);
            }
            if (! in_array($call->Status, self::OPEN, true)) {
                throw ValidationException::withMessages(['response' => __('Thank you! Enough donors have already answered this call.')]);
            }
            if (! $accept) {
                $response->update(['Response' => 'Declined', 'Responded_At' => now()]);

                return ['accepted' => false];
            }

            $appointment = $this->booking->book($donorId, $call->Facility_ID, $call->Emergency_ID, $call->Product_Type, $selfAssessment);
            $response->update(['Response' => 'Accepted', 'Responded_At' => now()]);
            $call->Accepted_Count++;
            if ($call->Accepted_Count >= $call->Target_Donors) {
                $call->Status = 'Fulfilled';
                $call->Closed_At = now();
            }
            $call->save();

            return ['accepted' => true, 'appointment' => $appointment, 'call' => $call];
        });
        if (isset($result['call'])) {
            $this->thankIfFulfilled($result['call']);
            unset($result['call']);
        }

        return $result;
    }

    /** A walk-in donor at the call's facility counts as an accepted response (a new one when the donor was never notified). */
    public function walkIn(int $nurseId, int $facilityId, int $callId, int $donorId): array
    {
        $call = null;
        $appointment = DB::transaction(function () use ($nurseId, $facilityId, $callId, $donorId, &$call) {
            $call = EmergencyCall::where('Facility_ID', $facilityId)->lockForUpdate()->findOrFail($callId);
            if (! in_array($call->Status, self::OPEN, true)) {
                throw ValidationException::withMessages(['emergency_id' => __('This emergency call is no longer open.')]);
            }
            $appointment = $this->booking->walkIn($donorId, $facilityId, $call->Emergency_ID, $call->Product_Type, $call->Blood_Type, $nurseId);

            $response = EmergencyResponse::firstOrNew(['Emergency_ID' => $call->Emergency_ID, 'Donor_ID' => $donorId]);
            $counted = $response->exists && $response->Response === 'Accepted';
            $response->fill(['Batch_No' => $response->Batch_No ?? 0, 'Response' => 'Accepted', 'Responded_At' => now()]);
            $response->Notified_At ??= now();
            $response->save();
            if (! $counted) {
                $call->Accepted_Count++;
                if ($call->Accepted_Count >= $call->Target_Donors) {
                    $call->Status = 'Fulfilled';
                    $call->Closed_At = now();
                }
                $call->save();
            }

            return $appointment;
        });
        $this->thankIfFulfilled($call);

        return $appointment;
    }

    /** When the target is reached, the donors who have not answered yet are thanked and told they are no longer needed. */
    private function thankIfFulfilled(EmergencyCall $call): void
    {
        if ($call->Status !== 'Fulfilled') {
            return;
        }
        $title = __('Thank you!', [], 'ar');
        $message = __('Enough donors answered the :type call. Thank you for being ready to help.', ['type' => $call->Blood_Type], 'ar');
        EmergencyResponse::where(['Emergency_ID' => $call->Emergency_ID, 'Response' => 'Pending'])->pluck('Donor_ID')
            ->each(fn ($donorId) => $this->push->send('donor', (int) $donorId, 'Emergency', $title, $message));
    }

    public function close(EmergencyCall $call, string $status = 'Closed'): EmergencyCall
    {
        if (in_array($call->Status, self::OPEN, true)) {
            $call->update(['Status' => $status, 'Closed_At' => now()]);
            EmergencyResponse::where(['Emergency_ID' => $call->Emergency_ID, 'Response' => 'Pending'])->update(['Response' => 'No Response']);
        }

        return $call;
    }

    /** Figures for the manager's live screen. */
    public function summary(EmergencyCall $call): array
    {
        $counts = EmergencyResponse::where('Emergency_ID', $call->Emergency_ID)
            ->groupBy('Response')->selectRaw('Response, COUNT(*) AS n')->pluck('n', 'Response');
        $batches = EmergencyResponse::where('Emergency_ID', $call->Emergency_ID)
            ->groupBy('Batch_No')->orderBy('Batch_No')
            ->selectRaw("Batch_No, COUNT(*) AS notified, SUM(Response = 'Accepted') AS accepted, MIN(Notified_At) AS sent_at")
            ->get()->map(fn ($b) => ['batch' => (int) $b->Batch_No, 'notified' => (int) $b->notified, 'accepted' => (int) $b->accepted,
                'sent_at' => substr((string) $b->sent_at, 11, 5)]);

        return [
            'id' => $call->Emergency_ID,
            'scope' => $call->Scope,
            'blood_type' => $call->Blood_Type,
            'product' => $call->Product_Type,
            'urgency' => $call->Urgency_Level,
            'target' => $call->Target_Donors,
            'accepted' => $call->Accepted_Count,
            'notified' => (int) $counts->sum(),
            'declined' => (int) ($counts['Declined'] ?? 0),
            'pending' => (int) ($counts['Pending'] ?? 0),
            'radius_km' => $call->Radius_KM,
            'status' => $call->Status,
            'created_at' => $call->Created_At->format('Y-m-d H:i'),
            'closed_at' => $call->Closed_At?->format('Y-m-d H:i'),
            'batches' => $batches,
        ];
    }

    /** Open calls whose last batch is older than the waiting time: they get the next batch. */
    public function dueCalls(): Collection
    {
        $wait = now()->subMinutes(config('qatra.ranking.wait_minutes'));

        return EmergencyCall::whereIn('Status', self::OPEN)->get()->filter(function (EmergencyCall $call) use ($wait) {
            $last = EmergencyResponse::where('Emergency_ID', $call->Emergency_ID)->max('Notified_At');

            return $last === null || $last <= $wait;
        });
    }
}
