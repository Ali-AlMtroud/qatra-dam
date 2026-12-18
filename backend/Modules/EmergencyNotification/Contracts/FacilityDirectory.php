<?php

namespace Modules\EmergencyNotification\Contracts;

/** Where a facility is (implemented by the core, so the module keeps no copy of facilities). */
interface FacilityDirectory
{
    /** @return object{facility_id: int, name: string, latitude: float, longitude: float, location_id: int}|null */
    public function find(int $facilityId): ?object;
}
