<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SystemLog extends Model
{
    protected $table = 'system_log';

    protected $primaryKey = 'Log_ID';

    public $timestamps = false;

    protected $guarded = ['Log_ID'];

    protected function casts(): array
    {
        return [
            'Timestamp' => 'datetime',
            'Details' => 'array',
        ];
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'Staff_ID', 'Staff_ID');
    }

    public function donor(): BelongsTo
    {
        return $this->belongsTo(Donor::class, 'Donor_ID', 'Donor_ID');
    }

    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class, 'Facility_ID', 'Facility_ID');
    }
}
