<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFacility;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Unique together: (Facility_ID, Blood_Type, Product_Type). */
class SafetyThreshold extends Model
{
    use BelongsToFacility;

    protected string $facilityColumn = 'Facility_ID';

    protected $table = 'safety_threshold';

    protected $primaryKey = 'Threshold_ID';

    public $timestamps = false;

    protected $guarded = ['Threshold_ID'];

    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class, 'Facility_ID', 'Facility_ID');
    }
}
