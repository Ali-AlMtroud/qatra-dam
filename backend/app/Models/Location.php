<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Location extends Model
{
    protected $table = 'location';

    protected $primaryKey = 'Location_ID';

    public $timestamps = false;

    protected $guarded = ['Location_ID'];

    protected function casts(): array
    {
        return [
            'Latitude' => 'decimal:6',
            'Longitude' => 'decimal:6',
        ];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'Parent_ID', 'Location_ID');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Location::class, 'Parent_ID', 'Location_ID');
    }

    public function facilities(): HasMany
    {
        return $this->hasMany(Facility::class, 'Location_ID', 'Location_ID');
    }

    public function donors(): HasMany
    {
        return $this->hasMany(Donor::class, 'Location_ID', 'Location_ID');
    }
}
