<?php

namespace App\Auth;

use App\Models\PersonalAccessToken;
use App\Models\RefreshToken;
use App\Models\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

/**
 * Émission des jetons (TokenService en C#) :
 * - jeton d'accès Sanctum opaque, expiration portée par le jeton (expires_at), rôles en « abilities » ;
 * - refresh token : 64 octets aléatoires en base64url (86 caractères), seul son hash SHA-256 est stocké.
 */
final class AuthTokens
{
    private const REFRESH_TOKEN_BYTES = 64;

    /** SHA-256 en hexadécimal minuscule : suffisant pour un secret aléatoire de 512 bits (pas de sel). */
    public static function hash(string $refreshToken): string
    {
        return hash('sha256', $refreshToken);
    }

    /**
     * Nouveau refresh token, non enregistré : le modèle ne contient que le hash, la valeur va au client.
     *
     * @return array{0: RefreshToken, 1: string}
     */
    public function newRefreshToken(string $userId): array
    {
        $value = rtrim(strtr(base64_encode(random_bytes(self::REFRESH_TOKEN_BYTES)), '+/', '-_'), '=');
        $token = new RefreshToken;
        $token->forceFill([
            'user_id' => $userId,
            'token_hash' => self::hash($value),
            'expires_at' => now()->addDays(config()->integer('flowlift.tokens.refresh_token_days')),
        ]);

        return [$token, $value];
    }

    /**
     * Enregistre un nouveau refresh token et émet un jeton d'accès (à appeler dans une transaction).
     */
    public function issue(User $user): AuthResult
    {
        [$refreshToken, $value] = $this->newRefreshToken($user->id);
        $refreshToken->save();

        return $this->respond($user, $value, $refreshToken->expires_at);
    }

    /** Jeton d'accès avec les rôles actuels de l'utilisateur, et réponse complète. */
    public function respond(User $user, string $refreshToken, CarbonImmutable $refreshTokenExpiresAt): AuthResult
    {
        $expiresAt = now()->addMinutes(config()->integer('flowlift.tokens.access_token_minutes'));
        $roles = $user->roles()->orderBy('name')->get()
            ->map(fn (Role $role): string => PersonalAccessToken::ROLE_ABILITY_PREFIX.$role->name)
            ->all();

        $accessToken = $user->createToken('access', $roles, $expiresAt)->plainTextToken;

        return new AuthResult($accessToken, $expiresAt, $refreshToken, $refreshTokenExpiresAt, $user);
    }

    /** Révoque tous les refresh tokens actifs de l'utilisateur (détection de vol). */
    public function revokeAll(string $userId): int
    {
        return RefreshToken::query()
            ->where('user_id', $userId)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => (new RefreshToken)->fromDateTime(now())]);
    }

    /** Détection de vol : un refresh token remplacé par rotation est présenté après la période de grâce. */
    public function revokeAllAfterReuse(string $userId): void
    {
        $this->revokeAll($userId);
        Log::warning("Refresh token réutilisé pour l'utilisateur {$userId} : toutes ses sessions sont révoquées");
    }

    /** Révoque un refresh token s'il est encore actif. */
    public function revoke(string $tokenId): int
    {
        return RefreshToken::query()
            ->whereKey($tokenId)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => (new RefreshToken)->fromDateTime(now())]);
    }

    /** Vrai si le token a été remplacé il y a moins de flowlift.tokens.refresh_reuse_grace_seconds. */
    public function isWithinReuseGrace(RefreshToken $token): bool
    {
        return $token->revoked_at !== null
            && now()->lt($token->revoked_at->addSeconds(config()->integer('flowlift.tokens.refresh_reuse_grace_seconds')));
    }
}
