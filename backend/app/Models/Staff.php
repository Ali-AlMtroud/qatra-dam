<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

/** Every user who is not a donor: hospital staff, Ministry officials, institution admins and system admins. */
class Staff extends Authenticatable
{
    use HasApiTokens;

    public const ROLES = [
        'nurse' => 'Nurse',
        'lab' => 'Lab Technician',
        'inventory' => 'Inventory Supervisor',
        'manager' => 'Blood Bank Manager',
        'ministry' => 'Ministry Official',
        'institution' => 'Institution Admin',
        'admin' => 'System Admin',
    ];

    protected $table = 'staff';

    protected $primaryKey = 'Staff_ID';

    const CREATED_AT = 'Created_At';

    const UPDATED_AT = null;

    protected $guarded = ['Staff_ID'];

    protected $hidden = ['Password_Hash', 'Two_Factor_Secret'];

    protected function casts(): array
    {
        return [
            'Password_Hash' => 'hashed',
            'Two_Factor_Secret' => 'encrypted',
            'Is_Default_Password' => 'boolean',
            'Is_Active' => 'boolean',
            'Two_Factor_Enabled' => 'boolean',
            'Last_Login' => 'datetime',
            'Created_At' => 'datetime',
        ];
    }

    public function getAuthPasswordName(): string
    {
        return 'Password_Hash';
    }

    /** Short role key (nurse, lab, inventory, manager, ministry, institution, admin). */
    public function roleKey(): ?string
    {
        return array_search($this->role?->Role_Name, self::ROLES, true) ?: null;
    }

    public function hasRole(string ...$keys): bool
    {
        return in_array($this->roleKey(), $keys, true);
    }

    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class, 'Facility_ID', 'Facility_ID');
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'Role_ID', 'Role_ID');
    }

    public function administeredInstitutions(): HasMany
    {
        return $this->hasMany(Institution::class, 'Admin_ID', 'Staff_ID');
    }

    public function systemLogs(): HasMany
    {
        return $this->hasMany(SystemLog::class, 'Staff_ID', 'Staff_ID');
    }
}
