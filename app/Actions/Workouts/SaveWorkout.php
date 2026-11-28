<?php

namespace App\Actions\Workouts;

use App\Auth\PermissionResolver;
use App\Enums\DayOfWeek;
use App\Models\Exercise;
use App\Models\User;
use App\Models\Workout;
use App\Models\WorkoutExercise;
use App\Support\Visibility\TagVisibility;
use Database\Seeders\ReferenceData;
use Illuminate\Support\Facades\DB;

/**
 * POST /workouts (création) et PUT /workouts/{id} (remplacement complet). L'ordre des lignes est leur position
 * dans le tableau, à partir de 1.
 *
 * @phpstan-import-type Line from WorkoutContent
 */
final class SaveWorkout
{
    public function __construct(
        private readonly PermissionResolver $permissions,
        private readonly EditableWorkout $editable,
    ) {}

    /**
     * Contrôles, dans l'ordre : isGlobal sans workouts.manage_global → 403 global_forbidden ; exercices visibles et
     * non supprimés (400 invalid_exercises) ; contenu partagé (409) ; libellés (400 invalid_tags). Un programme
     * global est public et sans créateur.
     *
     * @param  list<string>  $tagIds
     * @param  list<Line>  $lines
     */
    public function create(User $user, string $name, ?DayOfWeek $scheduledDay, array $tagIds, bool $isPublic, bool $isGlobal, array $lines): Workout
    {
        if ($isGlobal && ! $this->permissions->allows($user, ReferenceData::SLUG_MANAGE_GLOBAL_WORKOUTS)) {
            throw WorkoutErrors::globalForbidden();
        }

        $isPublic = $isPublic || $isGlobal; // global ⇒ public (CHECK en base)
        $added = WorkoutContent::addable($user->id, array_column($lines, 'exerciseId'));
        WorkoutContent::ensureShareable($added, $isPublic, $isGlobal);
        $tagIds = TagVisibility::resolve($user->id, $tagIds, globalOnly: $isGlobal);

        return DB::transaction(function () use ($user, $name, $scheduledDay, $tagIds, $isPublic, $isGlobal, $lines): Workout {
            $workout = new Workout;
            $workout->forceFill([
                'name' => $name,
                'scheduled_day' => $scheduledDay,
                'is_public' => $isPublic,
                'is_global' => $isGlobal,
                'created_by_user_id' => $isGlobal ? null : $user->id,
            ])->save();
            $workout->tags()->attach($tagIds);
            foreach ($lines as $index => $line) {
                self::newLine($workout, $line, $index)->save();
            }

            return $workout;
        });
    }

    /**
     * Remplacement complet ; isGlobal est ignoré (un programme ne change pas de nature). Règles :
     * - programme global avec isPublic false → 400 global_must_be_public ;
     * - Id de ligne qui n'appartient pas à ce programme → 400 invalid_workout_line ;
     * - une ligne qui porte son Id est conservée (exercice, ordre, objectifs mis à jour), les absentes sont
     *   supprimées, celles sans Id créées ;
     * - exercices « ajoutés » (nouvelles lignes, ou ligne conservée dont l'exercice change) : visibles et non
     *   supprimés ; une ligne conservée avec le même exercice n'est pas revérifiée ;
     * - contenu partagé : TOUS les exercices si le PUT publie le programme (privé → public), sinon les seuls ajoutés ;
     * - libellés remplacés ; updated_at toujours mis à jour.
     *
     * @param  list<string>  $tagIds
     * @param  list<Line>  $lines
     */
    public function replace(User $user, string $id, string $name, ?DayOfWeek $scheduledDay, array $tagIds, bool $isPublic, array $lines): Workout
    {
        return DB::transaction(function () use ($user, $id, $name, $scheduledDay, $tagIds, $isPublic, $lines): Workout {
            $workout = $this->editable->find($user, $id, lock: true);

            if ($workout->is_global && ! $isPublic) {
                throw WorkoutErrors::globalMustBePublic();
            }

            $existing = $workout->exercises()->get()->keyBy(fn (WorkoutExercise $line): string => strtolower($line->id));
            foreach ($lines as $line) {
                if ($line['id'] !== null && ! $existing->has(strtolower($line['id']))) {
                    throw WorkoutErrors::invalidLine(strtolower($line['id']));
                }
            }

            $addedIds = [];
            foreach ($lines as $line) {
                $kept = $line['id'] === null ? null : $existing->get(strtolower($line['id']));
                if ($kept === null || strtolower($kept->exercise_id) !== strtolower($line['exerciseId'])) {
                    $addedIds[] = $line['exerciseId'];
                }
            }
            $added = WorkoutContent::addable($user->id, $addedIds);

            // Un programme global est forcément public ici (global_must_be_public plus haut).
            if ($isPublic && ! $workout->is_public) {
                // Publication : tous les exercices du programme, déjà présents et supprimés compris.
                $all = Exercise::withTrashed()->whereIn('id', array_unique(array_map('strtolower', array_column($lines, 'exerciseId'))))->get();
                WorkoutContent::ensureShareable($all, $isPublic, $workout->is_global);
            } else {
                WorkoutContent::ensureShareable($added, $isPublic, $workout->is_global);
            }

            $workout->tags()->sync(TagVisibility::resolve($user->id, $tagIds, globalOnly: $workout->is_global));

            $keptIds = array_map('strtolower', array_filter(array_column($lines, 'id')));
            WorkoutExercise::query()->where('workout_id', $workout->id)->whereNotIn('id', $keptIds)->delete();
            foreach ($lines as $index => $line) {
                $kept = $line['id'] === null ? null : $existing->get(strtolower($line['id']));
                if ($kept === null) {
                    self::newLine($workout, $line, $index)->save();
                } else {
                    $kept->forceFill(self::targets($line, $index))->save();
                }
            }

            $workout->forceFill(['name' => $name, 'scheduled_day' => $scheduledDay, 'is_public' => $isPublic]);
            $workout->updateTimestamps()->save(); // les seules lignes ou libellés ne le changeraient pas

            return $workout;
        });
    }

    /** @param  Line  $line */
    private static function newLine(Workout $workout, array $line, int $index): WorkoutExercise
    {
        return (new WorkoutExercise)->forceFill(['workout_id' => $workout->id] + self::targets($line, $index));
    }

    /**
     * @param  Line  $line
     * @return array<string, mixed>
     */
    private static function targets(array $line, int $index): array
    {
        return [
            'exercise_id' => $line['exerciseId'],
            'order' => $index + 1,
            'target_sets' => $line['targetSets'],
            'target_reps' => $line['targetReps'],
            'rest_time_seconds' => $line['restTimeSeconds'],
        ];
    }
}
