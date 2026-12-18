<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

/** Central donor record. Donors have no password: they sign in with an OTP sent to their phone. */
class Donor extends Authenticatable
{
    use HasApiTokens;

    protected $table = 'donor';

    protected $primaryKey = 'Donor_ID';

    const CREATED_AT = 'Created_At';

    const UPDATED_AT = null;

    protected $guarded = ['Donor_ID'];

    protected $hidden = ['National_ID', 'Password_Hash'];

    protected function casts(): array
    {
        return [
            'DOB' => 'date',
            'Password_Hash' => 'hashed',
            'Deferral_Expiry_Date' => 'date',
            'Last_Donation_Date' => 'date',
            'Next_Eligibility_Date' => 'date',
            'Consent_Flag' => 'boolean',
            'Is_Ambassador' => 'boolean',
            'Created_At' => 'datetime',
        ];
    }

    public function getAuthPassword(): string
    {
        return $this->Password_Hash ?? '';
    }

    /** Can donate today: not permanently deferred and the recovery period / temporary deferral has ended. */
    public function isEligible(): bool
    {
        return $this->Medical_Status !== 'Permanent Deferral' && $this->remainingDays() === 0;
    }

    public function remainingDays(): int
    {
        $until = collect([$this->Next_Eligibility_Date, $this->Deferral_Expiry_Date])->filter()->max();

        return $until && $until->isFuture() ? (int) ceil(now()->startOfDay()->diffInDays($until)) : 0;
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'Location_ID', 'Location_ID');
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class, 'Institution_ID', 'Institution_ID');
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class, 'Donor_ID', 'Donor_ID');
    }

    public function rewards(): HasMany
    {
        return $this->hasMany(Reward::class, 'Donor_ID', 'Donor_ID');
    }

    public function donorBadges(): HasMany
    {
        return $this->hasMany(DonorBadge::class, 'Donor_ID', 'Donor_ID');
    }

    public function deferralRecords(): HasMany
    {
        return $this->hasMany(DeferralRecord::class, 'Donor_ID', 'Donor_ID');
    }
}
