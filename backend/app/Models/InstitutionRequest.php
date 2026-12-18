<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A registration sent by an institution, waiting for the system admin's decision. */
class InstitutionRequest extends Model
{
    protected $table = 'institution_request';

    protected $primaryKey = 'Request_ID';

    const CREATED_AT = 'Created_At';

    const UPDATED_AT = null;

    protected $guarded = ['Request_ID'];

    protected function casts(): array
    {
        return [
            'Created_At' => 'datetime',
            'Reviewed_At' => 'datetime',
        ];
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'Location_ID', 'Location_ID');
    }
}
