<?php

namespace Modules\EmergencyNotification\Models;

use Illuminate\Database\Eloquent\Model;

/** Emergency & Notification module: no foreign keys to the core tables. */
class DeviceToken extends Model
{
    protected $table = 'device_token';

    protected $primaryKey = 'Token_ID';

    public $timestamps = false;

    protected $guarded = ['Token_ID'];

    protected function casts(): array
    {
        return [
            'Topics' => 'array',
            'Last_Seen_At' => 'datetime',
        ];
    }
}
