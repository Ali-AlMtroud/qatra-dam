<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Allocation extends Model
{
    protected $table = 'allocation';

    protected $primaryKey = 'Allocation_ID';

    public $timestamps = false;

    protected $guarded = ['Allocation_ID'];

    protected function casts(): array
    {
        return [
            'Patient_National_ID' => 'encrypted',   // the patient's identity is stored encrypted (security requirement)
            'Ambassador_Consent' => 'boolean',
            'Allocated_At' => 'datetime',
            'Transfused_At' => 'datetime',
        ];
    }

    public function bloodUnit(): BelongsTo
    {
        return $this->belongsTo(BloodUnit::class, 'Blood_Unit_ID', 'Blood_Unit_ID');
    }

    public function allocatedBy(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'Allocated_By', 'Staff_ID');
    }
}
