<?php

namespace App\Actions\Workouts;

use App\Models\User;
use App\Models\Workout;
use App\Models\WorkoutExercise;
use App\Services\Likes;
use Illuminate\Support\Facades\DB;

/**
 * Suppression, copie et likes d'un programme (docs/spec/05-workouts.md).
 */
final class WorkoutActions
{
    public function __construct(
        private readonly EditableWorkout $editable,
        private readonly Likes $likes,
    ) {}

    /**
     * DELETE /workouts/{id} : suppression logique, mêmes droits que la modification. Les séances passées le
     * référencent toujours.
     */
    public function delete(User $user, string $id): void
    {
        $this->editable->find($user, $id)->delete();
    }

    /**
     * POST /workouts/{id}/fork : copie privée et à moi d'un programme visible (404 sinon), avec forkedFrom. Mêmes
     * nom, exercices et objectifs (renumérotés à partir de 1), sauf les exercices supprimés ; seulement les libellés
     * que je vois ; le jour prévu n'est pas copié. Plus aucun exercice → 409 workout_without_exercises.
     */
    public function fork(User $user, string $id): Workout
    {
        $source = Workout::query()->visibleTo($user->id)->find($id) ?? throw WorkoutErrors::notFound();

        $lines = WorkoutExercise::query()
            ->where('workout_id', $source->id)
            ->whereHas('exercise', fn ($exercise) => $exercise->whereNull('exercises.deleted_at'))
            ->orderBy('order')
            ->orderBy('id')
            ->get();
        if ($lines->isEmpty()) {
            throw WorkoutErrors::withoutExercises();
        }

        $tagIds = $source->tags()->visibleTo($user->id)->pluck('tags.id')->all();

        return DB::transaction(function () use ($user, $source, $lines, $tagIds): Workout {
            $copy = new Workout;
            $copy->forceFill([
                'name' => $source->name,
                'scheduled_day' => null,
                'is_public' => false,
                'is_global' => false,
                'created_by_user_id' => $user->id,
                'forked_from_workout_id' => $source->id,
            ])->save();
            $copy->tags()->attach($tagIds);
            foreach ($lines->values() as $index => $line) {
                (new WorkoutExercise)->forceFill([
                    'workout_id' => $copy->id,
                    'exercise_id' => $line->exercise_id,
                    'order' => $index + 1,
                    'target_sets' => $line->target_sets,
                    'target_reps' => $line->target_reps,
                    'rest_time_seconds' => $line->rest_time_seconds,
                ])->save();
            }

            return $copy;
        });
    }

    /** PUT /workouts/{id}/like : idempotent ; programme invisible → 404. */
    public function like(string $userId, string $id): void
    {
        if (! Workout::query()->visibleTo($userId)->whereKey($id)->exists()) {
            throw WorkoutErrors::notFound();
        }

        $this->likes->like(Likes::WORKOUTS, $userId, $id);
    }

    /**
     * DELETE /workouts/{id}/like : idempotent ; retirer son like reste possible sur un programme devenu invisible,
     * sans like un programme invisible répond 404.
     */
    public function unlike(string $userId, string $id): void
    {
        if (! $this->likes->unlike(Likes::WORKOUTS, $userId, $id) && ! Workout::query()->visibleTo($userId)->whereKey($id)->exists()) {
            throw WorkoutErrors::notFound();
        }
    }
}
