<?php

namespace App\Actions\Exercises;

use App\Models\Exercise;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Exercice à modifier, supprimer ou illustrer : invisible → 404 exercise_not_found ; visible mais non
 * modifiable par moi (ExercisePolicy) → 403 exercise_forbidden.
 */
final class EditableExercise
{
    public function find(User $user, string $id, bool $lock = false): Exercise
    {
        $exercise = Exercise::query()
            ->visibleTo($user->id)
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->find($id) ?? throw ExerciseErrors::notFound();

        if (Gate::forUser($user)->denies('update', $exercise)) {
            throw ExerciseErrors::forbidden();
        }

        return $exercise;
    }
}
