<?php

namespace Modules\EmergencyNotification\Console;

use Illuminate\Console\Command;
use Modules\EmergencyNotification\Jobs\SendEmergencyBatchJob;
use Modules\EmergencyNotification\Models\EmergencyCall;
use Modules\EmergencyNotification\Services\EmergencyCoordinator;

/** Every minute: the next batch for open calls whose last batch had its waiting time; calls older than a day close. */
class SendDueEmergencyBatches extends Command
{
    protected $signature = 'qatra:emergency-batches';

    protected $description = 'Send the next batch of open emergency calls and close stale ones';

    public function handle(EmergencyCoordinator $coordinator): int
    {
        EmergencyCall::whereIn('Status', EmergencyCoordinator::OPEN)->where('Created_At', '<', now()->subDay())
            ->get()->each(fn ($call) => $coordinator->close($call));

        $due = $coordinator->dueCalls();
        foreach ($due as $call) {
            SendEmergencyBatchJob::dispatchSync($call->Emergency_ID);
        }
        $this->info("Batches sent for {$due->count()} call(s).");

        return self::SUCCESS;
    }
}
