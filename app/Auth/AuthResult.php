<?php

namespace App\Auth;

use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Jetons émis pour un utilisateur (AuthResponse en C#), rendus par AuthResource.
 */
final readonly class AuthResult
{
    public function __construct(
        public string $accessToken,
        public CarbonImmutable $accessTokenExpiresAt,
        public string $refreshToken,
        public CarbonImmutable $refreshTokenExpiresAt,
        public User $user,
    ) {}
}
