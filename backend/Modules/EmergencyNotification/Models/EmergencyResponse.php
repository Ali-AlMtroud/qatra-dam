<?php

namespace Modules\EmergencyNotification\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Emergency & Notification module: no foreign keys to the core tables. */
class EmergencyResponse extends Model
{
    protected $table = 'emergency_response';

    protected $primaryKey = 'Response_ID';

    public $timestamps = false;

    protected $guarded = ['Response_ID'];

    protected function casts(): array
    {
        return [
            'Notified_At' => 'datetime',
            'Responded_At' => 'datetime',
        ];
    }

    public function emergency(): BelongsTo
    {
        return $this->belongsTo(EmergencyCall::class, 'Emergency_ID', 'Emergency_ID');
    }
}
