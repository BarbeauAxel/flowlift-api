<?php

namespace App\Auth;

use App\Models\PersonalAccessToken;
use App\Models\Role;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Contracts\HasAbilities;

/**
 * Permissions (RolePermissionCache en C#) : un utilisateur a une permission si l'un des rôles de son jeton
 * d'accès l'accorde. Les permissions ne sont pas dans le jeton : la table rôle → permissions est gardée en
 * cache 5 minutes (flowlift.permission_cache_seconds, horloge de l'application). Un changement de permission
 * d'un rôle s'applique donc au plus tard 5 minutes après ; un changement de rôle, au jeton suivant.
 */
final class PermissionResolver
{
    public const CACHE_KEY = 'flowlift:role-permissions';

    public function allows(?Authenticatable $user, string $slug): bool
    {
        $token = $user !== null && method_exists($user, 'currentAccessToken') ? $user->currentAccessToken() : null;
        if (! $token instanceof HasAbilities) {
            return false;
        }

        foreach ($this->permissionsByRole() as $role => $slugs) {
            if (in_array($slug, $slugs, true) && $token->can(PersonalAccessToken::ROLE_ABILITY_PREFIX.$role)) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, list<string>> slugs par nom de rôle */
    public function permissionsByRole(): array
    {
        /** @var array<string, list<string>> */
        return Cache::remember(self::CACHE_KEY, config()->integer('flowlift.permission_cache_seconds'), fn (): array => Role::query()
            ->with('permissions')
            ->get()
            ->mapWithKeys(fn (Role $role): array => [$role->name => $role->permissions->pluck('slug')->values()->all()])
            ->all());
    }
}
