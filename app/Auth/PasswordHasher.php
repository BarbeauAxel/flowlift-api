<?php

namespace App\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Mots de passe : Hash de Laravel (bcrypt), et vérification des hashes ASP.NET Identity hérités de la version C#.
 * Un hash valide mais périmé (Identity, ou paramètres de Hash modifiés) est recalculé au login.
 */
final class PasswordHasher
{
    /** Hash de référence vérifié quand il n'y a pas de compte ou pas de mot de passe : même coût. */
    private static ?string $dummyHash = null;

    public function hash(string $password): string
    {
        return Hash::make($password);
    }

    /**
     * Vrai si le mot de passe est celui du compte (faux pour un compte sans mot de passe, au même coût). Si le
     * hash est périmé, $user->password_hash reçoit le nouveau hash (à enregistrer par l'appelant).
     */
    public function verify(User $user, string $password): bool
    {
        $hash = $user->password_hash;
        if ($hash === null || $password === '') {
            $this->verifyDummy($password);

            return false;
        }

        if (IdentityPasswordHash::matchesFormat($hash)) {
            if (! IdentityPasswordHash::verify($hash, $password)) {
                return false;
            }

            $user->password_hash = $this->hash($password);

            return true;
        }

        if (! Hash::check($password, $hash)) {
            return false;
        }

        if (Hash::needsRehash($hash)) {
            $user->password_hash = $this->hash($password);
        }

        return true;
    }

    /** Vérification factice (e-mail inconnu, compte Google) : le temps de réponse ne révèle rien. */
    public function verifyDummy(string $password): void
    {
        Hash::check($password, self::$dummyHash ??= $this->hash(Str::random(32)));
    }
}
