<?php

namespace App\Models\Concerns;

use App\Models\Staff;
use Illuminate\Database\Eloquent\Builder;

/**
 * Multi-tenancy: hospital staff only see the rows of their own facility.
 * Staff without a facility (Ministry, System Admin) and donors are not filtered.
 * Models set the column with `protected string $facilityColumn`.
 */
trait BelongsToFacility
{
    public static function bootBelongsToFacility(): void
    {
        static::addGlobalScope('facility', function (Builder $query) {
            $user = auth()->user();
            if ($user instanceof Staff && $user->Facility_ID) {
                $query->where($query->getModel()->qualifyColumn($query->getModel()->facilityColumn), $user->Facility_ID);
            }
        });
    }
}
