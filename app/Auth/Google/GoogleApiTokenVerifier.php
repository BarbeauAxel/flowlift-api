<?php

namespace App\Auth\Google;

use Closure;
use Firebase\JWT\JWT;
use Google\Client;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Vérification réelle d'un idToken avec google/apiclient : signature (clés publiques de Google), émetteur,
 * expiration (horloge de l'application) et audience parmi google.client_ids.
 * Liste vide : tout jeton est refusé, sinon un jeton émis pour n'importe quelle application serait accepté.
 * Un jeton sans e-mail est refusé.
 */
final class GoogleApiTokenVerifier implements GoogleTokenVerifier
{
    /** @var Closure(string): mixed */
    private readonly Closure $decode;

    /**
     * @param  list<string>  $clientIds
     * @param  (Closure(string): mixed)|null  $decode  vérifie la signature et renvoie le contenu du jeton (ou
     *                                                 false) ; par défaut Google\Client::verifyIdToken
     */
    public function __construct(private readonly array $clientIds, ?Closure $decode = null)
    {
        // Audience vérifiée ci-dessous : le client Google n'en accepte qu'une, il y en a une par plateforme.
        $this->decode = $decode ?? fn (string $idToken): mixed => (new Client)->verifyIdToken($idToken);
    }

    public function verify(string $idToken): ?GoogleIdentity
    {
        if ($this->clientIds === []) {
            Log::warning('Connexion Google refusée : google.client_ids est vide');

            return null;
        }

        $previousTimestamp = JWT::$timestamp;
        JWT::$timestamp = now()->getTimestamp(); // expiration contrôlée avec l'horloge de l'application

        try {
            $payload = ($this->decode)($idToken);
        } catch (Throwable $exception) {
            Log::info("idToken Google invalide : {$exception->getMessage()}");

            return null;
        } finally {
            JWT::$timestamp = $previousTimestamp;
        }

        if (! is_array($payload) || ! in_array($payload['aud'] ?? null, $this->clientIds, true)) {
            Log::info('idToken Google invalide : signature, expiration ou audience');

            return null;
        }

        $subject = $payload['sub'] ?? null;
        $email = $payload['email'] ?? null;
        if (! is_string($subject) || $subject === '' || ! is_string($email) || $email === '') {
            return null;
        }

        return new GoogleIdentity($subject, $email, in_array($payload['email_verified'] ?? false, [true, 'true'], true));
    }
}
