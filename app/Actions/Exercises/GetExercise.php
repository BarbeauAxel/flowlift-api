<?php

namespace App\Actions\Exercises;

use App\Models\Exercise;

/**
 * GET /exercises/{id} : détail d'un exercice visible, en une requête SQL ; invisible → 404 exercise_not_found.
 */
final class GetExercise
{
    /** Ligne de ExerciseProjection (détail), mise en forme par ExerciseResource::detail. */
    public function handle(string $readerId, string $id): object
    {
        return ExerciseProjection::apply(Exercise::query()->visibleTo($readerId)->whereKey($id), $readerId, detail: true)->first()
            ?? throw ExerciseErrors::notFound();
    }
}
