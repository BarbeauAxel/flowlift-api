<?php

namespace App\Actions\Auth;

use App\Auth\AccountCreator;
use App\Auth\AuthErrors;
use App\Auth\AuthResult;
use App\Auth\AuthRules;
use App\Auth\AuthTokens;
use App\Auth\Google\GoogleTokenVerifier;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * POST /auth/google (docs/spec/01-auth.md), dans l'ordre :
 * 1. GoogleId connu : connexion, le pseudo est ignoré ;
 * 2. compte existant avec cet e-mail : liaison si Google certifie l'e-mail et que le compte n'a pas encore de
 *    GoogleId (la connexion par mot de passe reste possible) ; sinon 409 email_taken, jamais de liaison ;
 * 3. nouveau compte sans mot de passe : pseudo absent → 400 username_required (l'appli rappelle avec le même
 *    idToken), pseudo pris → 409 username_taken, sinon compte créé comme à l'inscription (200).
 */
final class GoogleLogin
{
    public function __construct(
        private readonly GoogleTokenVerifier $verifier,
        private readonly AuthTokens $tokens,
        private readonly AccountCreator $accounts,
        private readonly CheckUsernameAvailability $usernames,
    ) {}

    public function handle(string $idToken, ?string $username): AuthResult
    {
        $identity = $this->verifier->verify($idToken) ?? throw AuthErrors::invalidGoogleToken();

        $linked = User::query()->where('google_id', $identity->subject)->first();
        if ($linked !== null) {
            return DB::transaction(fn (): AuthResult => $this->tokens->issue($linked));
        }

        $email = AuthRules::normalizeEmail($identity->email);
        $existing = User::query()->where('email', $email)->first();
        if ($existing !== null) {
            if (! $identity->emailVerified || $existing->google_id !== null) {
                throw AuthErrors::emailTaken();
            }

            return DB::transaction(function () use ($existing, $identity): AuthResult {
                $existing->google_id = $identity->subject;
                $existing->save();
                Log::info("Compte {$existing->id} lié à un compte Google");

                return $this->tokens->issue($existing);
            });
        }

        if ($username === null) {
            throw AuthErrors::usernameRequired();
        }

        $this->usernames->ensureAvailable($username);

        $user = new User;
        $user->forceFill(['email' => $email, 'username' => $username, 'google_id' => $identity->subject]);

        return $this->accounts->create($user);
    }
}
