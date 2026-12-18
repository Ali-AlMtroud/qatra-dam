<?php

namespace Modules\EmergencyNotification\Models;

use Illuminate\Database\Eloquent\Model;

/** Emergency & Notification module: a donor's choice about emergency calls (no foreign key to the core). */
class NotificationPreference extends Model
{
    protected $table = 'notification_preference';

    protected $primaryKey = 'Preference_ID';

    const CREATED_AT = null;

    const UPDATED_AT = 'Updated_At';

    protected $guarded = ['Preference_ID'];

    protected function casts(): array
    {
        return ['Emergency_Enabled' => 'boolean', 'Updated_At' => 'datetime'];
    }

    /** True when $time falls in the quiet hours (which may pass midnight). */
    public function isQuietAt(\DateTimeInterface $time): bool
    {
        if (! $this->Quiet_Start || ! $this->Quiet_End) {
            return false;
        }
        $now = $time->format('H:i:s');
        $start = substr($this->Quiet_Start, 0, 8);
        $end = substr($this->Quiet_End, 0, 8);

        return $start <= $end ? ($now >= $start && $now < $end) : ($now >= $start || $now < $end);
    }
}
