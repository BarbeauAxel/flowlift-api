<?php

namespace Tests\Support;

use App\Auth\Google\GoogleIdentity;
use App\Auth\Google\GoogleTokenVerifier;
use Illuminate\Support\Str;

/**
 * Vérificateur Google simulé (FakeGoogleTokenValidator en C#) : seuls les idTokens émis par issue() sont acceptés.
 */
final class FakeGoogleTokenVerifier implements GoogleTokenVerifier
{
    /** @var array<string, GoogleIdentity> */
    private array $tokens = [];

    public function issue(GoogleIdentity $identity): string
    {
        $idToken = 'google-id-token-'.Str::uuid7()->getHex();
        $this->tokens[$idToken] = $identity;

        return $idToken;
    }

    public function verify(string $idToken): ?GoogleIdentity
    {
        return $this->tokens[$idToken] ?? null;
    }
}
