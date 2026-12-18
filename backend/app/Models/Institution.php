<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Institution extends Model
{
    protected $table = 'institution';

    protected $primaryKey = 'Institution_ID';

    const CREATED_AT = null;

    const UPDATED_AT = 'Updated_At';

    protected $guarded = ['Institution_ID'];

    protected function casts(): array
    {
        return [
            'Updated_At' => 'datetime',
        ];
    }

    /** A new unused join code: 6 letters and digits without look-alikes (0/O, 1/I). */
    public static function newJoinCode(): string
    {
        $letters = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        do {
            $code = collect(range(1, 6))->map(fn () => $letters[random_int(0, strlen($letters) - 1)])->implode('');
        } while (self::where('Join_Code', $code)->exists());

        return $code;
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'Admin_ID', 'Staff_ID');
    }

    public function donors(): HasMany
    {
        return $this->hasMany(Donor::class, 'Institution_ID', 'Institution_ID');
    }

    public function rewards(): HasMany
    {
        return $this->hasMany(Reward::class, 'Institution_ID', 'Institution_ID');
    }
}
