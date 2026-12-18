<?php

namespace App\Services\Auth;

use App\Contracts\PhoneVerifier;
use App\Exceptions\InvalidPhoneToken;

/**
 * Development and test verifier, used until the Firebase project is configured.
 * It accepts tokens of the form "local:+9639XXXXXXXX" and is never bound in production.
 */
class LocalPhoneVerifier implements PhoneVerifier
{
    public function verify(string $idToken): string
    {
        if (! preg_match('/^local:(\+9639\d{8})$/', $idToken, $m)) {
            throw new InvalidPhoneToken(__('Invalid or expired verification code.'));
        }

        return $m[1];
    }
}
