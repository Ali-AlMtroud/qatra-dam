<?php

namespace Modules\EmergencyNotification\Services;

use Illuminate\Support\Facades\Log;
use Modules\EmergencyNotification\Contracts\PushGateway;

/** Development gateway used while Firebase is not configured: writes the message to storage/logs instead of sending. */
class LogPushGateway implements PushGateway
{
    public function send(array $tokens, string $title, string $body, array $data = []): array
    {
        Log::info('[push] '.$title.' | '.$body, ['devices' => count($tokens), 'data' => $data]);

        return ['sent' => count($tokens), 'failed' => 0, 'invalid' => []];
    }
}
