<?php

namespace App\Providers;

use App\Contracts\PhoneVerifier;
use App\Models\Allocation;
use App\Models\Appointment;
use App\Models\BloodUnit;
use App\Models\DeferralRecord;
use App\Models\Donor;
use App\Models\Facility;
use App\Models\Institution;
use App\Models\InstitutionRequest;
use App\Models\SafetyThreshold;
use App\Models\ShiftCapacity;
use App\Models\Staff;
use App\Models\Transfer;
use App\Observers\AuditObserver;
use App\Services\Auth\FirebasePhoneVerifier;
use App\Services\Auth\LocalPhoneVerifier;
use App\Services\Emergency\CoreDonorDirectory;
use App\Services\Emergency\CoreEmergencyBooking;
use Modules\EmergencyNotification\Contracts\DonorDirectory;
use Modules\EmergencyNotification\Contracts\EmergencyBooking;
use Modules\EmergencyNotification\Contracts\FacilityDirectory;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;
use Kreait\Firebase\Contract\Auth;
use Kreait\Firebase\Contract\Messaging;
use Kreait\Firebase\Factory;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $credentials = config('services.firebase.credentials');
        if ($credentials && ! is_file($credentials)) {
            $credentials = base_path($credentials);   // relative paths are relative to the backend folder
        }

        if ($credentials && is_file($credentials)) {
            $this->app->singleton(Factory::class, fn () => (new Factory)->withServiceAccount($credentials));
            $this->app->singleton(Auth::class, fn ($app) => $app->make(Factory::class)->createAuth());
            $this->app->singleton(Messaging::class, fn ($app) => $app->make(Factory::class)->createMessaging());
            $this->app->bind(PhoneVerifier::class, FirebasePhoneVerifier::class);
        } elseif ($this->app->environment(['local', 'testing'])) {
            // development without a Firebase project: accepts "local:+9639XXXXXXXX"; never bound in production
            $this->app->bind(PhoneVerifier::class, LocalPhoneVerifier::class);
        }

        // what the Emergency & Notification module may ask the core (contracts, no shared models)
        $this->app->bind(DonorDirectory::class, CoreDonorDirectory::class);
        $this->app->bind(FacilityDirectory::class, CoreDonorDirectory::class);
        $this->app->bind(EmergencyBooking::class, CoreEmergencyBooking::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // short, stable names in personal_access_tokens.tokenable_type instead of class names
        Relation::enforceMorphMap([
            'staff' => Staff::class,
            'donor' => Donor::class,
        ]);

        // audit trail: the tables whose changes by staff must be traceable
        foreach ([BloodUnit::class, Allocation::class, Transfer::class, Appointment::class, DeferralRecord::class,
            SafetyThreshold::class, ShiftCapacity::class, Staff::class, Facility::class, Institution::class, InstitutionRequest::class] as $model) {
            $model::observe(AuditObserver::class);
        }
    }
}
