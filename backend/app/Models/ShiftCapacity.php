<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFacility;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShiftCapacity extends Model
{
    use BelongsToFacility;

    protected string $facilityColumn = 'Facility_ID';

    protected $table = 'shift_capacity';

    protected $primaryKey = 'Capacity_ID';

    public $timestamps = false;

    protected $guarded = ['Capacity_ID'];

    protected function casts(): array
    {
        return [
            'Shift_Date' => 'date',
        ];
    }

    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class, 'Facility_ID', 'Facility_ID');
    }
}
