<?php

namespace App\Policies;

use App\Auth\PermissionResolver;
use App\Models\Exercise;
use App\Models\User;
use Database\Seeders\ReferenceData;

/**
 * Droit de modifier un exercice VISIBLE (sinon 404 d'abord, Exercise::visibleTo) : je l'ai créé, ou il est global
 * et j'ai « exercises.manage_global ». Vaut pour la modification, la suppression et l'image. Visible mais non
 * modifiable (public d'un autre, global sans la permission) → 403 exercise_forbidden.
 */
final class ExercisePolicy
{
    public function __construct(private readonly PermissionResolver $permissions) {}

    public function update(User $user, Exercise $exercise): bool
    {
        return $exercise->created_by_user_id === $user->id
            || ($exercise->is_global && $this->permissions->allows($user, ReferenceData::SLUG_MANAGE_GLOBAL_EXERCISES));
    }
}
