<?php

namespace App\Models;

use App\Exceptions\InvalidBagTransition;
use App\Models\Concerns\BelongsToFacility;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** A blood bag. Its lifecycle is a state machine (State pattern, Figure 4-2): only listed transitions are allowed. */
class BloodUnit extends Model
{
    use BelongsToFacility;

    public const TRANSITIONS = [
        'Collected' => ['Under Testing', 'Discarded'],
        'Under Testing' => ['Available', 'Discarded'],
        'Available' => ['Reserved', 'In Transit', 'Expired', 'Discarded'],
        'Reserved' => ['Available', 'Transfused'],
        'In Transit' => ['Available', 'Discarded'],
        'Transfused' => [],
        'Expired' => [],
        'Discarded' => [],
    ];

    protected string $facilityColumn = 'Current_Facility_ID';

    protected $table = 'blood_unit';

    protected $primaryKey = 'Blood_Unit_ID';

    const CREATED_AT = 'Created_At';

    const UPDATED_AT = null;

    protected $guarded = ['Blood_Unit_ID'];

    protected function casts(): array
    {
        return [
            'Collection_Date' => 'datetime',
            'Expiration_Date' => 'datetime',
            'Test_Date' => 'datetime',
            'Created_At' => 'datetime',
        ];
    }

    public function canMoveTo(string $status): bool
    {
        return in_array($status, self::TRANSITIONS[$this->Status] ?? [], true);
    }

    public function moveTo(string $status, array $attributes = []): void
    {
        if (! $this->canMoveTo($status)) {
            throw new InvalidBagTransition((string) $this->Barcode, (string) $this->Status, $status);
        }
        $this->update(['Status' => $status] + $attributes);
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class, 'Appointment_ID', 'Appointment_ID');
    }

    public function collectedAtFacility(): BelongsTo
    {
        return $this->belongsTo(Facility::class, 'Collected_At_Facility_ID', 'Facility_ID');
    }

    public function currentFacility(): BelongsTo
    {
        return $this->belongsTo(Facility::class, 'Current_Facility_ID', 'Facility_ID');
    }

    public function tester(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'Tested_By', 'Staff_ID');
    }

    public function transfers(): HasMany
    {
        return $this->hasMany(Transfer::class, 'Blood_Unit_ID', 'Blood_Unit_ID');
    }

    public function allocation(): HasOne
    {
        return $this->hasOne(Allocation::class, 'Blood_Unit_ID', 'Blood_Unit_ID');
    }
}
