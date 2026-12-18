<?php

namespace Modules\EmergencyNotification\Providers;

use App\Events\DonationEvent;
use App\Events\InventoryEvent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Modules\EmergencyNotification\Listeners\NotifyDonorOfDonationEvent;
use Modules\EmergencyNotification\Listeners\NotifyStaffOfInventoryEvent;
use Illuminate\Support\ServiceProvider;
use Kreait\Firebase\Contract\Messaging;
use Modules\EmergencyNotification\Console\SendDueEmergencyBatches;
use Modules\EmergencyNotification\Contracts\PushGateway;
use Modules\EmergencyNotification\Services\FcmPushGateway;
use Modules\EmergencyNotification\Services\LogPushGateway;

/**
 * Entry point of the isolated Emergency & Notification module.
 * The module talks to the core only through contracts and events, so it can later move to its own server.
 */
class EmergencyNotificationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // real FCM when the Firebase credentials are configured (AppServiceProvider binds Messaging), else the log
        $this->app->bind(PushGateway::class, fn ($app) => $app->bound(Messaging::class)
            ? new FcmPushGateway($app->make(Messaging::class))
            : new LogPushGateway);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->commands([SendDueEmergencyBatches::class]);
        Route::middleware('api')->prefix('api')->group(__DIR__.'/../routes/api.php');
        // the module reacts to core events (Observer pattern) instead of being called by the core
        Event::listen(DonationEvent::class, NotifyDonorOfDonationEvent::class);
        Event::listen(InventoryEvent::class, NotifyStaffOfInventoryEvent::class);
    }
}
