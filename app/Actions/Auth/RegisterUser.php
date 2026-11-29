<?php

namespace App\Actions\Auth;

use App\Auth\AccountCreator;
use App\Auth\AuthErrors;
use App\Auth\AuthResult;
use App\Auth\AuthRules;
use App\Auth\PasswordHasher;
use App\Models\User;

/**
 * POST /auth/register : e-mail pris (comparé normalisé) → 409 email_taken, puis pseudo pris (sans tenir compte
 * de la casse) → 409 username_taken ; sinon compte créé avec le rôle « user », un code ami et un refresh token.
 */
final class RegisterUser
{
    public function __construct(
        private readonly AccountCreator $accounts,
        private readonly PasswordHasher $passwords,
        private readonly CheckUsernameAvailability $usernames,
    ) {}

    public function handle(string $email, string $username, string $password): AuthResult
    {
        $email = AuthRules::normalizeEmail($email);
        if (User::query()->where('email', $email)->exists()) {
            throw AuthErrors::emailTaken();
        }

        $this->usernames->ensureAvailable($username);

        $user = new User;
        $user->forceFill([
            'email' => $email,
            'username' => $username, // casse saisie conservée
            'password_hash' => $this->passwords->hash($password),
        ]);

        return $this->accounts->create($user);
    }
}
