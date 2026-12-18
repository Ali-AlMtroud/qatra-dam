<?php

namespace Modules\EmergencyNotification\Contracts;

/**
 * Books the emergency appointment of a donor who accepted a call (implemented by the core, which owns appointments).
 * Throws a ValidationException when the donor cannot donate (eligibility, self-assessment).
 */
interface EmergencyBooking
{
    /** @return array{appointment_id: int, scheduled_time: string, facility: string} */
    public function book(int $donorId, int $facilityId, int $emergencyId, string $product, array $selfAssessment): array;

    /**
     * A donor who came to the facility without an appointment during the call: checked in at once, outside the shift capacity.
     *
     * @return array{appointment_id: int, scheduled_time: string, facility: string}
     */
    public function walkIn(int $donorId, int $facilityId, int $emergencyId, string $product, string $bloodType, int $nurseId): array;
}
