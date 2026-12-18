<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Badge extends Model
{
    protected $table = 'badge';

    protected $primaryKey = 'Badge_ID';

    public $timestamps = false;

    protected $guarded = ['Badge_ID'];

    public function donorBadges(): HasMany
    {
        return $this->hasMany(DonorBadge::class, 'Badge_ID', 'Badge_ID');
    }
}
