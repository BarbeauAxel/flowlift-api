<?php

namespace App\Actions\Exercises;

use App\Models\Exercise;
use App\Services\Likes;

/**
 * Likes d'un exercice (PUT et DELETE /exercises/{id}/like), idempotents et exacts sous concurrence ({@see Likes}).
 */
final class LikeExercise
{
    public function __construct(private readonly Likes $likes) {}

    /** PUT /exercises/{id}/like : exercice invisible (ou supprimé) → 404. */
    public function like(string $userId, string $id): void
    {
        if (! Exercise::query()->visibleTo($userId)->whereKey($id)->exists()) {
            throw ExerciseErrors::notFound();
        }

        $this->likes->like(Likes::EXERCISES, $userId, $id);
    }

    /**
     * DELETE /exercises/{id}/like : retirer son like reste possible sur un exercice devenu invisible (repassé en
     * privé, ou supprimé) ; sans like, un exercice invisible répond 404.
     */
    public function unlike(string $userId, string $id): void
    {
        if (! $this->likes->unlike(Likes::EXERCISES, $userId, $id) && ! Exercise::query()->visibleTo($userId)->whereKey($id)->exists()) {
            throw ExerciseErrors::notFound();
        }
    }
}
