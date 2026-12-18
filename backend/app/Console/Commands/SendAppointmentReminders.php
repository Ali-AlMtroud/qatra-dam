<?php

namespace App\Console\Commands;

use App\Events\DonationEvent;
use App\Models\Appointment;
use Illuminate\Console\Command;

/** Every evening: reminds donors of tomorrow's appointments (the notification module sends the push). */
class SendAppointmentReminders extends Command
{
    protected $signature = 'qatra:send-reminders';

    protected $description = 'Send a reminder to every donor who has an appointment tomorrow';

    public function handle(): int
    {
        $appointments = Appointment::with('facility:Facility_ID,Name')
            ->where('Status', 'Scheduled')
            ->where('Scheduled_Time', '>=', today()->addDay())->where('Scheduled_Time', '<', today()->addDays(2))
            ->get();

        foreach ($appointments as $a) {
            DonationEvent::dispatch('reminder', $a->Donor_ID, [
                'appointment_id' => $a->Appointment_ID, 'facility' => $a->facility->Name, 'time' => $a->Scheduled_Time->format('H:i'),
            ]);
        }
        $this->info("Reminders sent: {$appointments->count()}");

        return self::SUCCESS;
    }
}
