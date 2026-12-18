<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Role extends Model
{
    protected $table = 'role';

    protected $primaryKey = 'Role_ID';

    public $timestamps = false;

    protected $guarded = ['Role_ID'];

    public function staffMembers(): HasMany
    {
        return $this->hasMany(Staff::class, 'Role_ID', 'Role_ID');
    }
}
