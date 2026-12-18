<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Reward extends Model
{
    protected $table = 'reward';

    protected $primaryKey = 'Reward_ID';

    const CREATED_AT = 'Created_At';

    const UPDATED_AT = null;

    protected $guarded = ['Reward_ID'];

    protected function casts(): array
    {
        return [
            'Created_At' => 'datetime',
        ];
    }

    public function donor(): BelongsTo
    {
        return $this->belongsTo(Donor::class, 'Donor_ID', 'Donor_ID');
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class, 'Institution_ID', 'Institution_ID');
    }
}
