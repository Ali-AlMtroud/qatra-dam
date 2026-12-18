<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Something the inventory staff of a facility must know: a shortage, a transfer to prepare or to receive,
 * a late transfer. The core resolves the staff IDs, so the notification module only gets plain values.
 *
 * Types: shortage, transfer_requested, transfer_sent, transfer_late, bags_to_test (for the laboratory staff)
 *
 * @param  int[]  $staffIds
 */
class InventoryEvent
{
    use Dispatchable;

    public function __construct(
        public readonly string $type,
        public readonly array $staffIds,
        public readonly array $data = [],
    ) {}
}
