<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DonorBadge extends Model
{
    protected $table = 'donor_badge';

    protected $primaryKey = 'Donor_Badge_ID';

    public $timestamps = false;

    protected $guarded = ['Donor_Badge_ID'];

    protected function casts(): array
    {
        return [
            'Awarded_At' => 'datetime',
        ];
    }

    public function donor(): BelongsTo
    {
        return $this->belongsTo(Donor::class, 'Donor_ID', 'Donor_ID');
    }

    public function badge(): BelongsTo
    {
        return $this->belongsTo(Badge::class, 'Badge_ID', 'Badge_ID');
    }
}
