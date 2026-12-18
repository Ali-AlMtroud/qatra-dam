<?php

namespace App\Contracts;

/** Checks the token the browser got from Firebase phone authentication and returns the verified phone number. */
interface PhoneVerifier
{
    /** @throws \App\Exceptions\InvalidPhoneToken */
    public function verify(string $idToken): string;
}
