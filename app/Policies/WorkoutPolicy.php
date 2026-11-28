<?php

namespace App\Policies;

use App\Auth\PermissionResolver;
use App\Models\User;
use App\Models\Workout;
use Database\Seeders\ReferenceData;

/**
 * Droit de modifier un programme VISIBLE (sinon 404 d'abord, Workout::visibleTo) : il est à moi, ou il est global
 * et j'ai « workouts.manage_global ». Vaut pour le PUT et la suppression. Visible mais non modifiable → 403
 * workout_forbidden.
 */
final class WorkoutPolicy
{
    public function __construct(private readonly PermissionResolver $permissions) {}

    public function update(User $user, Workout $workout): bool
    {
        return $workout->created_by_user_id === $user->id
            || ($workout->is_global && $this->permissions->allows($user, ReferenceData::SLUG_MANAGE_GLOBAL_WORKOUTS));
    }
}
