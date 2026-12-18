<?php

namespace Modules\EmergencyNotification\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\EmergencyNotification\Models\DeviceToken;
use Modules\EmergencyNotification\Services\PushSender;

/**
 * Registers the FCM token of the browser or phone the user is signed in on.
 * The user is identified by its morph alias ('donor' / 'staff') and ID, not by core model classes.
 */
class DeviceTokenController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'token' => 'required|string|max:255',
            'platform' => 'required|in:Web,Android,iOS',
        ]);
        [$column, $other] = $this->columns($request);

        // the same browser may have been used by another account before: the token now belongs to this user
        DeviceToken::updateOrCreate(['Token' => $data['token']], [
            $column => $request->user()->getKey(),
            $other => null,
            'Platform' => $data['platform'],
            'Last_Seen_At' => now(),
        ]);

        return response()->json(['message' => __('Device registered.')], 201);
    }

    /** Called on logout so a shared computer stops receiving the previous user's notifications. */
    public function destroy(Request $request)
    {
        $data = $request->validate(['token' => 'required|string|max:255']);
        [$column] = $this->columns($request);
        DeviceToken::where('Token', $data['token'])->where($column, $request->user()->getKey())->delete();

        return response()->noContent();
    }

    /** Sends a test notification to all devices of the signed-in user. */
    public function test(Request $request, PushSender $push)
    {
        $result = $push->send(
            $request->user()->getMorphClass(),
            $request->user()->getKey(),
            'System',
            __('Test notification'),
            __('Notifications are working on this device.'),
        );
        abort_if($result['devices'] === 0, 422, __('No device is registered for notifications.'));

        return response()->json($result);
    }

    private function columns(Request $request): array
    {
        return $request->user()->getMorphClass() === 'donor' ? ['Donor_ID', 'Staff_ID'] : ['Staff_ID', 'Donor_ID'];
    }
}
