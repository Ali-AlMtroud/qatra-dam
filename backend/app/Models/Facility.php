<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Facility extends Model
{
    protected $table = 'facility';

    protected $primaryKey = 'Facility_ID';

    const CREATED_AT = 'Created_At';

    const UPDATED_AT = null;

    protected $guarded = ['Facility_ID'];

    protected function casts(): array
    {
        return [
            'Latitude' => 'decimal:6',
            'Longitude' => 'decimal:6',
            'Config_Settings' => 'array',
            'Created_At' => 'datetime',
        ];
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'Location_ID', 'Location_ID');
    }

    public function staffMembers(): HasMany
    {
        return $this->hasMany(Staff::class, 'Facility_ID', 'Facility_ID');
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class, 'Facility_ID', 'Facility_ID');
    }

    public function collectedAtFacilityBloodUnits(): HasMany
    {
        return $this->hasMany(BloodUnit::class, 'Collected_At_Facility_ID', 'Facility_ID');
    }

    public function currentFacilityBloodUnits(): HasMany
    {
        return $this->hasMany(BloodUnit::class, 'Current_Facility_ID', 'Facility_ID');
    }

    public function fromFacilityTransfers(): HasMany
    {
        return $this->hasMany(Transfer::class, 'From_Facility_ID', 'Facility_ID');
    }

    public function toFacilityTransfers(): HasMany
    {
        return $this->hasMany(Transfer::class, 'To_Facility_ID', 'Facility_ID');
    }

    public function systemLogs(): HasMany
    {
        return $this->hasMany(SystemLog::class, 'Facility_ID', 'Facility_ID');
    }

    public function safetyThresholds(): HasMany
    {
        return $this->hasMany(SafetyThreshold::class, 'Facility_ID', 'Facility_ID');
    }

    public function shiftCapacities(): HasMany
    {
        return $this->hasMany(ShiftCapacity::class, 'Facility_ID', 'Facility_ID');
    }

    public function deferralRecords(): HasMany
    {
        return $this->hasMany(DeferralRecord::class, 'Facility_ID', 'Facility_ID');
    }
}
