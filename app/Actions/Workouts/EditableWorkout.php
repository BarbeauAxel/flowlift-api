<?php

namespace App\Actions\Workouts;

use App\Models\User;
use App\Models\Workout;
use Illuminate\Support\Facades\Gate;

/**
 * Programme à modifier ou supprimer : invisible → 404 workout_not_found ; visible mais non modifiable par moi
 * (WorkoutPolicy) → 403 workout_forbidden.
 */
final class EditableWorkout
{
    public function find(User $user, string $id, bool $lock = false): Workout
    {
        $workout = Workout::query()
            ->visibleTo($user->id)
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->find($id) ?? throw WorkoutErrors::notFound();

        if (Gate::forUser($user)->denies('update', $workout)) {
            throw WorkoutErrors::forbidden();
        }

        return $workout;
    }
}
