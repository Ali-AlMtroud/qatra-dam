<?php

namespace Modules\EmergencyNotification\Models;

use Illuminate\Database\Eloquent\Model;

/** Emergency & Notification module: no foreign keys to the core tables. */
class Notification extends Model
{
    protected $table = 'notification';

    protected $primaryKey = 'Notification_ID';

    public $timestamps = false;

    protected $guarded = ['Notification_ID'];

    protected function casts(): array
    {
        return [
            'Sent_At' => 'datetime',
            'Read_At' => 'datetime',
        ];
    }
}
