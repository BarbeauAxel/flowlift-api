<?php

namespace App\Auth;

use App\Models\User;
use Database\Seeders\ReferenceData;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Création d'un compte (inscription, ou première connexion Google) : utilisateur, rôle « user », code ami et
 * premier refresh token, dans une seule transaction (un seul SaveChanges en C#).
 * - code ami déjà pris (index unique) : nouveau tirage, jusqu'à 5 essais ;
 * - e-mail ou pseudo pris entre la vérification et l'insertion (inscriptions simultanées) : le même 409 que la
 *   vérification préalable, jamais un 500.
 */
final class AccountCreator
{
    public const FRIEND_CODE_ATTEMPTS = 5;

    private const EMAIL_INDEX = 'ix_users_email';

    private const USERNAME_INDEX = 'ix_users_username_lower';

    private const FRIEND_CODE_INDEX = 'ix_users_friend_code';

    public function __construct(
        private readonly AuthTokens $tokens,
        private readonly FriendCodeGenerator $friendCodes,
    ) {}

    public function create(User $user): AuthResult
    {
        for ($attempt = 1; ; $attempt++) {
            $user->friend_code = $this->friendCodes->generate();

            try {
                return DB::transaction(function () use ($user): AuthResult {
                    $user->save();
                    $user->roles()->attach(ReferenceData::ROLE_USER);

                    return $this->tokens->issue($user);
                });
            } catch (UniqueConstraintViolationException $exception) {
                $constraint = self::constraint($exception);

                if ($constraint === self::FRIEND_CODE_INDEX && $attempt < self::FRIEND_CODE_ATTEMPTS) {
                    Log::warning("Collision de code ami (essai {$attempt}), nouveau tirage");

                    continue;
                }

                throw match ($constraint) {
                    self::EMAIL_INDEX => AuthErrors::emailTaken(),
                    self::USERNAME_INDEX => AuthErrors::usernameTaken(),
                    default => $exception,
                };
            }
        }
    }

    /** Nom de la contrainte d'unicité violée, lu dans le message de PostgreSQL. */
    private static function constraint(UniqueConstraintViolationException $exception): ?string
    {
        return preg_match('/unique constraint "([^"]+)"/', $exception->getMessage(), $match) === 1 ? $match[1] : null;
    }
}
