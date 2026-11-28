<?php

namespace App\Actions\Me;

use App\Auth\AuthErrors;
use App\Auth\AuthResult;
use App\Auth\AuthTokens;
use App\Auth\PasswordHasher;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * PUT /me/password : change le mot de passe (ou le définit, pour un compte Google seul : currentPassword est
 * alors ignoré). En une transaction : révocation de tous les refresh tokens, suppression de tous les jetons
 * d'accès Sanctum (écart assumé : un JWT restait valable jusqu'à son expiration), nouveau hash, nouvelle paire.
 */
final class ChangePassword
{
    public function __construct(
        private readonly PasswordHasher $passwords,
        private readonly AuthTokens $tokens,
    ) {}

    public function handle(User $user, ?string $currentPassword, string $newPassword): AuthResult
    {
        if ($user->password_hash !== null && ! $this->passwords->verify($user, $currentPassword ?? '')) {
            throw AuthErrors::invalidCredentials();
        }

        return DB::transaction(function () use ($user, $newPassword): AuthResult {
            $this->tokens->revokeAll($user->id);
            $user->tokens()->delete();

            $user->password_hash = $this->passwords->hash($newPassword);
            $user->save();

            return $this->tokens->issue($user);
        });
    }
}
