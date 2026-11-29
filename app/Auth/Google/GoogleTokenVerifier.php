<?php

namespace App\Auth\Google;

/**
 * Vérifie un idToken Google (IGoogleTokenValidator en C#). Lié dans le container (AppServiceProvider), remplacé
 * par une fausse implémentation dans les tests.
 */
interface GoogleTokenVerifier
{
    /** L'identité, ou null si le jeton est invalide (signature, audience, expiration) ou sans e-mail. */
    public function verify(string $idToken): ?GoogleIdentity;
}
