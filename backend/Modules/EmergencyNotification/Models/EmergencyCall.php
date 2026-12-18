<?php

namespace Modules\EmergencyNotification\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Emergency & Notification module: no foreign keys to the core tables. */
class EmergencyCall extends Model
{
    protected $table = 'emergency_call';

    protected $primaryKey = 'Emergency_ID';

    const CREATED_AT = 'Created_At';

    const UPDATED_AT = null;

    protected $guarded = ['Emergency_ID'];

    protected function casts(): array
    {
        return [
            'Created_At' => 'datetime',
            'Closed_At' => 'datetime',
        ];
    }

    public function emergencyResponses(): HasMany
    {
        return $this->hasMany(EmergencyResponse::class, 'Emergency_ID', 'Emergency_ID');
    }
}
