<?php

namespace App\Listeners;

use App\Events\DonationEvent;
use App\Models\Appointment;
use App\Models\Donor;
use App\Services\Rewards\RewardService;

/**
 * Gamification reacts to donation events (Observer): nothing in the donation, laboratory or inventory code
 * calls the rewards directly.
 *  - tested + passed: 100 points (x2 for an emergency donation) and the donation badges
 *  - transfused:      50 points and the Life Saver badge
 * New badges are announced with a 'badge' event that the notification module turns into a push.
 */
class AwardDonationRewards
{
    public function __construct(private RewardService $rewards) {}

    public function handle(DonationEvent $event): void
    {
        if (! in_array($event->type, ['tested', 'transfused'], true)) {
            return;
        }
        $donor = Donor::find($event->donorId);
        $cfg = config('qatra.rewards');

        if ($event->type === 'tested') {
            if (! ($event->data['passed'] ?? false) || empty($event->data['appointment_id'])) {
                return;
            }
            $donation = Appointment::withoutGlobalScope('facility')->find($event->data['appointment_id']);
            $emergency = (bool) $donation->Is_Emergency;
            $this->rewards->award($donor, $cfg['donation'], $emergency ? $cfg['emergency_multiplier'] : 1,
                $emergency ? 'Emergency donation' : 'Completed donation', 'Appointment', $donation->Appointment_ID);
            $badges = $this->rewards->grantBadges($donor, $donation);
        } else {
            $this->rewards->award($donor, $cfg['transfusion'], 1, 'Your blood was transfused to a patient', 'Allocation', $event->data['allocation_id']);
            $badges = $this->rewards->grantBadges($donor, transfused: true);
        }

        if ($badges) {
            DonationEvent::dispatch('badge', $donor->Donor_ID, ['badges' => array_map(fn ($b) => __($b, [], 'ar'), $badges)]);
        }
    }
}
