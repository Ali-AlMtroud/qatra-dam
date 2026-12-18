<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFacility;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Appointment extends Model
{
    use BelongsToFacility;

    protected string $facilityColumn = 'Facility_ID';

    protected $table = 'appointment';

    protected $primaryKey = 'Appointment_ID';

    const CREATED_AT = 'Created_At';

    const UPDATED_AT = null;

    protected $guarded = ['Appointment_ID'];

    protected function casts(): array
    {
        return [
            'Scheduled_Time' => 'datetime',
            'Draw_Started_At' => 'datetime',
            'Bed_Released_At' => 'datetime',
            'Is_Emergency' => 'boolean',
            'Self_Assessment' => 'array',
            'Hemoglobin' => 'decimal:2',
            'Temperature' => 'decimal:1',
            'Created_At' => 'datetime',
        ];
    }

    public function donor(): BelongsTo
    {
        return $this->belongsTo(Donor::class, 'Donor_ID', 'Donor_ID');
    }

    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class, 'Facility_ID', 'Facility_ID');
    }

    public function nurse(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'Nurse_ID', 'Staff_ID');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'Recorded_By', 'Staff_ID');
    }

    public function bloodUnits(): HasMany
    {
        return $this->hasMany(BloodUnit::class, 'Appointment_ID', 'Appointment_ID');
    }
}
