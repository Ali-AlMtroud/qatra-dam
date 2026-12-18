<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Something happened in a donor's donation journey. Listeners (the Emergency & Notification module, the rewards)
 * get only plain values, never core models, so the module stays independent of the core.
 *
 * Types: booked, rescheduled, cancelled, reminder, completed, deferred, tested, transfused, badge
 */
class DonationEvent
{
    use Dispatchable;

    public function __construct(
        public readonly string $type,
        public readonly int $donorId,
        public readonly array $data = [],
    ) {}
}
