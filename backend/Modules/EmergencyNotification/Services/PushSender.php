<?php

namespace Modules\EmergencyNotification\Services;

use Illuminate\Support\Collection;
use Modules\EmergencyNotification\Contracts\PushGateway;
use Modules\EmergencyNotification\Models\DeviceToken;
use Modules\EmergencyNotification\Models\Notification;

/**
 * Sends push notifications to donors or staff and records each one in NOTIFICATION.
 * Recipients are plain IDs ('donor' / 'staff' + number): the module never touches the core models.
 */
class PushSender
{
    public function __construct(private PushGateway $gateway) {}

    /** @return array{sent: int, failed: int, devices: int} */
    public function send(string $recipientType, int $recipientId, string $type, string $title, string $message, array $data = []): array
    {
        $column = $recipientType === 'donor' ? 'Donor_ID' : 'Staff_ID';
        $tokens = DeviceToken::where($column, $recipientId)->pluck('Token')->all();

        $result = $tokens ? $this->gateway->send($tokens, $title, $message, $data + ['type' => $type]) : ['sent' => 0, 'failed' => 0, 'invalid' => []];
        if ($result['invalid']) {
            DeviceToken::whereIn('Token', $result['invalid'])->delete();   // uninstalled app / revoked permission
        }

        Notification::create([
            $column => $recipientId,
            'Channel' => 'Push',
            'Type' => $type,
            'Title' => $title,
            'Message' => $message,
            'Status' => $result['sent'] > 0 ? 'Sent' : 'Failed',
            'Sent_At' => $result['sent'] > 0 ? now() : null,
        ]);

        return ['sent' => $result['sent'], 'failed' => $result['failed'], 'devices' => count($tokens)];
    }

    /**
     * One emergency call to a batch of donors (used by SendEmergencyBatchJob): all their devices in one multicast
     * request (one round trip instead of one per donor), then one NOTIFICATION row per donor.
     */
    public function emergency(Collection $donorIds, object $call, string $facility = ''): void
    {
        $title = __('Urgent: :type donors needed', ['type' => $call->Blood_Type], 'ar');
        $message = $facility
            ? __(':facility urgently needs :type blood. Open the app to respond.', ['facility' => $facility, 'type' => $call->Blood_Type], 'ar')
            : __('A hospital near you urgently needs :type blood. Tap to respond.', ['type' => $call->Blood_Type], 'ar');

        $tokens = DeviceToken::whereIn('Donor_ID', $donorIds)->get(['Donor_ID', 'Token'])->groupBy('Donor_ID');
        $all = $tokens->flatten()->pluck('Token')->all();
        $result = $all ? $this->gateway->send($all, $title, $message, ['type' => 'Emergency', 'emergency_id' => $call->Emergency_ID])
            : ['sent' => 0, 'failed' => 0, 'invalid' => []];
        if ($result['invalid']) {
            DeviceToken::whereIn('Token', $result['invalid'])->delete();
        }

        $now = now();
        Notification::insert($donorIds->map(function ($donorId) use ($tokens, $result, $title, $message, $now) {
            // delivered when the donor has at least one device that Firebase did not reject
            $valid = collect($tokens[$donorId] ?? [])->pluck('Token')->diff($result['invalid'])->isNotEmpty();
            $sent = $valid && $result['sent'] > 0;

            return [
                'Donor_ID' => $donorId, 'Channel' => 'Push', 'Type' => 'Emergency', 'Title' => $title, 'Message' => $message,
                'Status' => $sent ? 'Sent' : 'Failed', 'Sent_At' => $sent ? $now : null,
            ];
        })->values()->all());
    }
}
