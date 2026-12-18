<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Transfer extends Model
{
    protected $table = 'transfer';

    protected $primaryKey = 'Transfer_ID';

    public $timestamps = false;

    protected $guarded = ['Transfer_ID'];

    protected function casts(): array
    {
        return [
            'Initiated_At' => 'datetime',
            'Confirmed_At' => 'datetime',
            'Cancelled_At' => 'datetime',
        ];
    }

    public function bloodUnit(): BelongsTo
    {
        return $this->belongsTo(BloodUnit::class, 'Blood_Unit_ID', 'Blood_Unit_ID');
    }

    public function fromFacility(): BelongsTo
    {
        return $this->belongsTo(Facility::class, 'From_Facility_ID', 'Facility_ID');
    }

    public function toFacility(): BelongsTo
    {
        return $this->belongsTo(Facility::class, 'To_Facility_ID', 'Facility_ID');
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'Requested_By', 'Staff_ID');
    }

    public function sentBy(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'Sent_By', 'Staff_ID');
    }

    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'Received_By', 'Staff_ID');
    }
}
