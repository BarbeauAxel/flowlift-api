<?php

namespace App\Actions\Workouts;

use App\Models\Exercise;
use Illuminate\Database\Eloquent\Collection;

/**
 * Contenu d'un programme : exercices que l'on peut ajouter, et règle du contenu partagé.
 *
 * @phpstan-type Line array{id: string|null, exerciseId: string, targetSets: int|null, targetReps: int|null, restTimeSeconds: int|null}
 */
final class WorkoutContent
{
    public const MIN_EXERCISES = 1;

    public const MAX_EXERCISES = 30;

    public const MAX_TAGS = 20;

    /**
     * Exercices que l'on peut ajouter : visibles ET non supprimés. Sinon 400 invalid_exercises, avec les Id refusés
     * (extension exerciseIds).
     *
     * @param  list<string>  $ids
     * @return Collection<int, Exercise>
     */
    public static function addable(string $userId, array $ids): Collection
    {
        $distinct = array_values(array_unique(array_map('strtolower', $ids)));
        if ($distinct === []) {
            return new Collection;
        }

        $exercises = Exercise::query()->visibleTo($userId)->whereIn('id', $distinct)->get();
        if ($exercises->count() !== count($distinct)) {
            $found = $exercises->map(fn (Exercise $exercise): string => $exercise->id)->all();
            throw WorkoutErrors::invalidExercises(array_values(array_diff($distinct, $found)));
        }

        return $exercises;
    }

    /**
     * Programme public : exercices globaux ou publics seulement (409 workout_has_private_exercises). Programme
     * global : exercices globaux seulement (409 workout_has_non_global_exercises). Les fautifs sont listés, triés
     * par libellé.
     *
     * @param  iterable<int, Exercise>  $exercises
     */
    public static function ensureShareable(iterable $exercises, bool $isPublic, bool $isGlobal): void
    {
        if (! $isPublic) {
            return;
        }

        $offending = collect($exercises)
            ->reject(fn (Exercise $exercise): bool => $isGlobal ? $exercise->is_global : $exercise->is_public)
            ->sortBy([['label', 'asc'], ['id', 'asc']])
            ->map(fn (Exercise $exercise): array => ['id' => $exercise->id, 'label' => $exercise->label])
            ->values()
            ->all();
        $offending = array_values($offending);

        if ($offending !== []) {
            throw $isGlobal ? WorkoutErrors::nonGlobalExercises($offending) : WorkoutErrors::privateExercises($offending);
        }
    }
}
