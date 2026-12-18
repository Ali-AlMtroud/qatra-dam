<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFacility;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeferralRecord extends Model
{
    use BelongsToFacility;

    protected string $facilityColumn = 'Facility_ID';

    protected $table = 'deferral_record';

    protected $primaryKey = 'Deferral_ID';

    public $timestamps = false;

    protected $guarded = ['Deferral_ID'];

    protected function casts(): array
    {
        return [
            'Start_Date' => 'date',
            'End_Date' => 'date',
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

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'Created_By', 'Staff_ID');
    }
}
