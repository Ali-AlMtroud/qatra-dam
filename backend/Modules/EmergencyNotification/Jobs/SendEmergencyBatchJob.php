<?php

namespace Modules\EmergencyNotification\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;
use Modules\EmergencyNotification\Contracts\DonorDirectory;
use Modules\EmergencyNotification\Contracts\FacilityDirectory;
use Modules\EmergencyNotification\Models\NotificationPreference;
use Modules\EmergencyNotification\Services\DonorRankingService;
use Modules\EmergencyNotification\Services\PushSender;

/**
 * Sends one batch of an emergency call: eligible donors in the radius, ranked by service 3, minus those already
 * notified, those who turned calls off and those in their quiet hours. The first batch is sent when the call is
 * launched; `qatra:emergency-batches` sends the next ones (every 30 minutes) until enough donors accept.
 */
class SendEmergencyBatchJob implements ShouldQueue
{
    use Dispatchable, Queueable;

    public function __construct(public int $emergencyId) {}

    public function handle(DonorDirectory $directory, FacilityDirectory $facilities, DonorRankingService $ranking, PushSender $push): void
    {
        $call = DB::table('emergency_call')->where('Emergency_ID', $this->emergencyId)->first();
        if (! in_array($call->Status, ['Open', 'In Progress'], true)) {
            return;
        }
        $remaining = $call->Target_Donors - $call->Accepted_Count;
        if ($remaining <= 0) {
            DB::table('emergency_call')->where('Emergency_ID', $call->Emergency_ID)->update(['Status' => 'Fulfilled', 'Closed_At' => now()]);

            return;
        }
        // the previous batch had its chance: its silent donors count as "no response" (this feeds the model's accept rate)
        DB::table('emergency_response')->where(['Emergency_ID' => $call->Emergency_ID, 'Response' => 'Pending'])->update(['Response' => 'No Response']);

        $facility = $facilities->find($call->Facility_ID);
        $alreadyNotified = DB::table('emergency_response')->where('Emergency_ID', $call->Emergency_ID)->pluck('Donor_ID');
        $candidates = $directory->findEligible($call->Blood_Type, $facility->latitude, $facility->longitude, $call->Radius_KM)
            ->reject(fn ($d) => $alreadyNotified->contains($d->donor_id));

        $prefs = NotificationPreference::whereIn('Donor_ID', $candidates->pluck('donor_id'))->get()->keyBy('Donor_ID');
        $candidates = $candidates->reject(fn ($d) => isset($prefs[$d->donor_id])
            && (! $prefs[$d->donor_id]->Emergency_Enabled || $prefs[$d->donor_id]->isQuietAt(now())));

        $queue = $ranking->rank($candidates, $call, $facility->latitude, $facility->longitude);
        if ($queue->isEmpty()) {   // nobody left in the radius: widen it for the next batch
            DB::table('emergency_call')->where('Emergency_ID', $call->Emergency_ID)
                ->update(['Radius_KM' => min(500, (int) ceil($call->Radius_KM * 1.5)), 'Status' => 'In Progress']);

            return;
        }

        $batch = $queue->take($ranking->batchSize($queue, $remaining));
        $batchNo = $call->Current_Batch + 1;
        DB::table('emergency_response')->insert($batch->map(fn ($donor) => [
            'Emergency_ID' => $call->Emergency_ID, 'Donor_ID' => $donor->donor_id, 'Batch_No' => $batchNo,
            'Response' => 'Pending', 'Notified_At' => now(), 'Rank_Score' => round($donor->score, 4),
        ])->all());
        $push->emergency($batch->pluck('donor_id'), $call, $facility->name);   // Firebase + NOTIFICATION rows
        DB::table('emergency_call')->where('Emergency_ID', $call->Emergency_ID)->update(['Current_Batch' => $batchNo, 'Status' => 'In Progress']);
    }
}
