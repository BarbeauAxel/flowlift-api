<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Laravel\Sanctum\PersonalAccessToken as SanctumToken;

/**
 * Jeton d'accès Sanctum (table personal_access_tokens), opaque : l'application ne lit jamais son contenu, seule
 * son expiration (expires_at, 15 min) compte. Les rôles de l'utilisateur à l'émission sont rangés dans
 * « abilities » (« role:user ») : comme les claims « role » du JWT C#, un changement de rôle s'applique au
 * jeton suivant.
 * Dates avec microsecondes, en UTC (colonnes « timestamp » sans fuseau, application en UTC).
 * Non final : Sanctum::actingAs() (tests) en crée un double.
 *
 * @property int $id
 * @property list<string>|null $abilities
 * @property CarbonImmutable|null $expires_at
 */
class PersonalAccessToken extends SanctumToken
{
    public const ROLE_ABILITY_PREFIX = 'role:';

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'abilities' => 'json',
            'last_used_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** @return list<string> */
    public function roles(): array
    {
        $roles = [];
        foreach ($this->abilities ?? [] as $ability) {
            if (str_starts_with($ability, self::ROLE_ABILITY_PREFIX)) {
                $roles[] = substr($ability, strlen(self::ROLE_ABILITY_PREFIX));
            }
        }

        return $roles;
    }
}
