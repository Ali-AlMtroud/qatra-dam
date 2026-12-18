<?php

namespace App\Services\Auth;

use PragmaRX\Google2FA\Google2FA;

/** Time-based one-time codes (authenticator apps) for staff two-factor authentication. */
class TwoFactor
{
    public function __construct(private Google2FA $google2fa = new Google2FA) {}

    public function newSecret(): string
    {
        return $this->google2fa->generateSecretKey(32);
    }

    /** URI shown as a QR code so the staff member can add the account to an authenticator app. */
    public function otpauthUri(string $username, string $secret): string
    {
        return $this->google2fa->getQRCodeUrl(config('app.name'), $username, $secret);
    }

    public function verify(string $secret, string $code): bool
    {
        return (bool) $this->google2fa->verifyKey($secret, $code, 1);   // accept one 30-second step of clock drift
    }
}
