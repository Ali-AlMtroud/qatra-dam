<?php

namespace App\Services\Emergency;

use App\Models\Appointment;
use App\Models\Donor;
use App\Services\Donation\AppointmentBooking;
use Modules\EmergencyNotification\Contracts\EmergencyBooking;

/** The module asks for an emergency appointment; the core books it with its own rules. */
class CoreEmergencyBooking implements EmergencyBooking
{
    /** The product a call asks for -> the donation that gives it. */
    private const DONATION_FOR = [
        'RBC' => 'Whole Blood', 'Whole Blood' => 'Whole Blood', 'Plasma' => 'Plasma',
        'Cryoprecipitate' => 'Plasma', 'Platelets' => 'Platelets',
    ];

    public function __construct(private AppointmentBooking $booking) {}

    public function book(int $donorId, int $facilityId, int $emergencyId, string $product, array $selfAssessment): array
    {
        $appointment = $this->booking->bookEmergency(
            Donor::findOrFail($donorId), $facilityId, $emergencyId, self::DONATION_FOR[$product] ?? 'Whole Blood', $selfAssessment,
        );

        return $this->present($appointment);
    }

    public function walkIn(int $donorId, int $facilityId, int $emergencyId, string $product, string $bloodType, int $nurseId): array
    {
        $appointment = $this->booking->bookWalkIn(
            Donor::findOrFail($donorId), $facilityId, $emergencyId, self::DONATION_FOR[$product] ?? 'Whole Blood', $bloodType, $nurseId,
        );

        return $this->present($appointment);
    }

    private function present(Appointment $appointment): array
    {
        return [
            'appointment_id' => $appointment->Appointment_ID,
            'scheduled_time' => $appointment->Scheduled_Time->format('Y-m-d H:i'),
            'facility' => $appointment->facility->Name,
        ];
    }
}
