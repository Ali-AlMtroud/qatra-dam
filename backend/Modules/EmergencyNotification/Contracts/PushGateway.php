<?php

namespace Modules\EmergencyNotification\Contracts;

/** Delivers one push message to device tokens (Firebase Cloud Messaging in production). */
interface PushGateway
{
    /**
     * @param  string[]  $tokens
     * @param  array<string, string>  $data
     * @return array{sent: int, failed: int, invalid: string[]}  invalid = tokens that no longer exist
     */
    public function send(array $tokens, string $title, string $body, array $data = []): array;
}
