<?php

namespace App\Domain\Profile\Support;

/** A credential that a verifier (id_token / OTP) has proven. */
final class VerifiedIdentity
{
    public function __construct(
        public readonly string $provider,
        public readonly string $subject,
        public readonly ?string $email = null,
        public readonly bool $emailVerified = false,
        public readonly ?string $name = null,
        public readonly ?string $label = null,
        public readonly ?string $appleAuthorizationCode = null,
    ) {
    }
}
