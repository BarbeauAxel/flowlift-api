<?php

namespace App\Actions\Me;

use App\Exceptions\UnauthorizedException;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Compte de l'utilisateur du jeton, relu en base : un jeton encore valide d'un compte disparu donne 401
 * account_not_found (« Ce compte n'existe plus. »), pour que l'appli déconnecte.
 */
final class CurrentAccount
{
    public const ACCOUNT_NOT_FOUND = 'account_not_found';

    public const ACCOUNT_NOT_FOUND_DETAIL = "Ce compte n'existe plus.";

    public function find(?Authenticatable $user, bool $lock = false): User
    {
        $id = $user?->getAuthIdentifier();
        $query = User::query();
        if ($lock) {
            $query->lockForUpdate();
        }

        $account = is_string($id) ? $query->find($id) : null;

        return $account ?? throw self::notFound();
    }

    public static function notFound(): UnauthorizedException
    {
        return new UnauthorizedException(self::ACCOUNT_NOT_FOUND_DETAIL, self::ACCOUNT_NOT_FOUND);
    }
}
