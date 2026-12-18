<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PermissionDelegation extends Model
{
    protected $table = 'permission_delegation';

    protected $primaryKey = 'Delegation_ID';

    const CREATED_AT = 'Created_At';

    const UPDATED_AT = null;

    protected $guarded = ['Delegation_ID'];

    protected function casts(): array
    {
        return [
            'Start_At' => 'datetime',
            'End_At' => 'datetime',
            'Created_At' => 'datetime',
        ];
    }

    public function fromStaff(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'From_Staff_ID', 'Staff_ID');
    }

    public function toStaff(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'To_Staff_ID', 'Staff_ID');
    }
}
