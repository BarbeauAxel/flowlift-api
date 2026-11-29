<?php

namespace App\Actions\Auth;

use App\Auth\AuthErrors;
use App\Auth\AuthResult;
use App\Auth\AuthRules;
use App\Auth\AuthTokens;
use App\Auth\PasswordHasher;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * POST /auth/login : e-mail inconnu, mauvais mot de passe ou compte Google sans mot de passe → le même 401
 * invalid_credentials, au même coût (vérification de hash factice). Un hash périmé est recalculé. Un nouveau
 * refresh token est émis ; les autres sessions restent actives.
 */
final class LoginUser
{
    public function __construct(
        private readonly PasswordHasher $passwords,
        private readonly AuthTokens $tokens,
    ) {}

    public function handle(string $email, string $password): AuthResult
    {
        $user = User::query()->where('email', AuthRules::normalizeEmail($email))->first();

        if ($user === null) {
            $this->passwords->verifyDummy($password);

            throw AuthErrors::invalidCredentials();
        }

        if (! $this->passwords->verify($user, $password)) {
            throw AuthErrors::invalidCredentials();
        }

        return DB::transaction(function () use ($user): AuthResult {
            $user->save(); // hash recalculé s'il était périmé (sinon aucune écriture)

            return $this->tokens->issue($user);
        });
    }
}
