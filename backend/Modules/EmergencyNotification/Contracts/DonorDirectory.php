<?php

namespace Modules\EmergencyNotification\Contracts;

use Illuminate\Support\Collection;

/** The only way the isolated module reads donors (implemented by the core, no foreign keys). */
interface DonorDirectory
{
    /**
     * Eligible donors around a point. Each item: donor_id, latitude, longitude, last_donation_date,
     * total_donations, is_ambassador, has_institution.
     */
    public function findEligible(string $bloodType, float $lat, float $lon, float $radiusKm): Collection;
}
