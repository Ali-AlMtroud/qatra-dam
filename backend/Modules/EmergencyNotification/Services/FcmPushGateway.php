<?php

namespace Modules\EmergencyNotification\Services;

use Kreait\Firebase\Contract\Messaging;
use Kreait\Firebase\Messaging\CloudMessage;
use Kreait\Firebase\Messaging\Notification;
use Modules\EmergencyNotification\Contracts\PushGateway;

/** Firebase Cloud Messaging: one multicast request for up to 500 devices. */
class FcmPushGateway implements PushGateway
{
    private const BATCH = 500;

    public function __construct(private Messaging $messaging) {}

    public function send(array $tokens, string $title, string $body, array $data = []): array
    {
        $result = ['sent' => 0, 'failed' => 0, 'invalid' => []];
        $message = CloudMessage::new()
            ->withNotification(Notification::create($title, $body))
            ->withData(array_map('strval', $data));

        foreach (array_chunk(array_values(array_unique($tokens)), self::BATCH) as $chunk) {
            $report = $this->messaging->sendMulticast($message, $chunk);
            $result['sent'] += $report->successes()->count();
            $result['failed'] += $report->failures()->count();
            $result['invalid'] = [...$result['invalid'], ...$report->invalidTokens(), ...$report->unknownTokens()];
        }

        return $result;
    }
}
