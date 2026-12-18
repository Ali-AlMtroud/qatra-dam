<?php

namespace App\Services\Auth;

use App\Contracts\PhoneVerifier;
use App\Exceptions\InvalidPhoneToken;
use Kreait\Firebase\Contract\Auth;
use Kreait\Firebase\Exception\Auth\FailedToVerifyToken;
use Kreait\Firebase\Exception\FirebaseException;

/**
 * Production verifier: checks the Firebase ID token's signature, expiry and project,
 * then returns the phone number Firebase confirmed by SMS.
 */
class FirebasePhoneVerifier implements PhoneVerifier
{
    public function __construct(private Auth $auth) {}

    public function verify(string $idToken): string
    {
        try {
            $phone = $this->auth->verifyIdToken($idToken)->claims()->get('phone_number');
        } catch (FailedToVerifyToken|FirebaseException|\InvalidArgumentException) {
            throw new InvalidPhoneToken(__('Invalid or expired verification code.'));
        }
        if (! is_string($phone) || $phone === '') {   // a token from another sign-in method (e-mail, Google)
            throw new InvalidPhoneToken(__('Invalid or expired verification code.'));
        }

        return $phone;
    }
}
