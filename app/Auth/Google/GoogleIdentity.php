<?php

namespace App\Auth\Google;

/** Identité extraite d'un idToken Google valide. */
final readonly class GoogleIdentity
{
    public function __construct(
        public string $subject,
        public string $email,
        public bool $emailVerified,
    ) {}
}
