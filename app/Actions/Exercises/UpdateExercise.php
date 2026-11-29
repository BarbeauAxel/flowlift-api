<?php

namespace App\Actions\Exercises;

use App\Models\Exercise;
use App\Models\User;
use App\Support\Visibility\TagVisibility;
use Illuminate\Support\Facades\DB;

/**
 * PATCH /exercises/{id} : seuls les champs fournis (non null) changent. Droits : 404 si invisible, 403 si non
 * modifiable. Règles :
 * - isPublic false sur un exercice global → 400 global_must_be_public ;
 * - isPublic false sur un exercice public utilisé par d'autres → 409 exercise_used_by_others ;
 * - tagIds, metricIds : remplacement complet (invalid_tags, invalid_metrics) ; retirer une métrique déjà
 *   renseignée dans une série de cet exercice → 409 metric_in_use ;
 * - updated_at est toujours mis à jour, même si seuls les libellés ou les métriques changent.
 */
final class UpdateExercise
{
    public function __construct(private readonly EditableExercise $editable) {}

    /**
     * @param  list<string>|null  $tagIds
     * @param  list<string>|null  $metricIds
     */
    public function handle(User $user, string $id, ?string $label, ?int $difficulty, ?array $tagIds, ?array $metricIds, ?bool $isPublic): Exercise
    {
        return DB::transaction(function () use ($user, $id, $label, $difficulty, $tagIds, $metricIds, $isPublic): Exercise {
            $exercise = $this->editable->find($user, $id, lock: true);

            if ($label !== null) {
                $exercise->label = $label;
            }

            if ($difficulty !== null) {
                $exercise->difficulty = $difficulty;
            }

            if ($isPublic !== null) {
                if ($exercise->is_global && ! $isPublic) {
                    throw ExerciseErrors::globalMustBePublic();
                }

                if ($exercise->is_public && ! $isPublic && self::usedByOthers($exercise, $user->id)) {
                    throw ExerciseErrors::usedByOthers();
                }

                $exercise->is_public = $isPublic;
            }

            if ($tagIds !== null) {
                $exercise->tags()->sync(TagVisibility::resolve($user->id, $tagIds, globalOnly: $exercise->is_global));
            }

            if ($metricIds !== null) {
                $metricIds = ExerciseMetrics::resolve($metricIds);
                /** @var list<string> $current */
                $current = $exercise->metrics()->pluck('metrics.id')->all();
                if (ExerciseMetrics::usedInSets($exercise->id, array_values(array_diff($current, $metricIds)))) {
                    throw ExerciseErrors::metricInUse();
                }

                $exercise->metrics()->sync($metricIds);
            }

            // Une modification des seules tables de liaison ne toucherait pas updated_at.
            $exercise->updateTimestamps()->save();

            return $exercise;
        });
    }

    /**
     * Présent dans un programme non supprimé d'un autre utilisateur (programmes globaux compris) ou dans une
     * séance d'un autre utilisateur.
     */
    private static function usedByOthers(Exercise $exercise, string $userId): bool
    {
        return DB::table('workout_exercises as we')
            ->join('workouts as w', 'w.id', '=', 'we.workout_id')
            ->where('we.exercise_id', $exercise->id)
            ->whereNull('w.deleted_at')
            ->whereRaw('w.created_by_user_id is distinct from ?', [$userId])
            ->exists()
            || DB::table('session_exercises as se')
                ->join('workout_sessions as s', 's.id', '=', 'se.workout_session_id')
                ->where('se.exercise_id', $exercise->id)
                ->where('s.user_id', '<>', $userId)
                ->exists();
    }
}
