<?php

use App\Models\Exercise;
use App\Models\SessionExercise;
use App\Models\User;
use App\Models\Workout;
use App\Models\WorkoutExercise;
use App\Models\WorkoutSession;

/*
| Suppression logique des exercices et des programmes (SoftDeleteTests en C#).
| Écart assumé : en C#, le filtre global masquait aussi les exercices et programmes supprimés chargés par les
| relations de l'historique (piège documenté par un test) ; ici, ces relations sont en withTrashed() : une
| séance passée retrouve toujours son exercice et son programme, sans rien demander.
*/

/** @return array{exercise: Exercise, workout: Workout, session: WorkoutSession} */
function historyWithDeletedExerciseAndWorkout(): array
{
    $user = User::factory()->create();
    $exercise = Exercise::factory()->create(['created_by_user_id' => $user->id]);
    $workout = Workout::factory()->create(['name' => 'Programme supprimé', 'created_by_user_id' => $user->id]);
    WorkoutExercise::factory()->create(['workout_id' => $workout->id, 'exercise_id' => $exercise->id, 'order' => 1]);
    $session = WorkoutSession::factory()->create([
        'user_id' => $user->id,
        'workout_id' => $workout->id,
        'name' => $workout->name,
        'started_at' => now()->subDays(7),
    ]);
    SessionExercise::factory()->create(['workout_session_id' => $session->id, 'exercise_id' => $exercise->id, 'order' => 1]);

    $exercise->delete();
    $workout->delete();

    return ['exercise' => $exercise, 'workout' => $workout, 'session' => $session];
}

// Porté : Soft_deleted_exercise_and_workout_are_hidden_by_default_but_reachable_when_filter_is_ignored
it('hides soft-deleted exercises and workouts by default, reachable with withTrashed', function () {
    ['exercise' => $exercise, 'workout' => $workout] = historyWithDeletedExerciseAndWorkout();

    expect(Exercise::query()->whereKey($exercise->id)->exists())->toBeFalse()
        ->and(Workout::query()->whereKey($workout->id)->exists())->toBeFalse()
        ->and(Exercise::withTrashed()->whereKey($exercise->id)->exists())->toBeTrue()
        ->and(Workout::withTrashed()->whereKey($workout->id)->exists())->toBeTrue()
        ->and(Exercise::withTrashed()->findOrFail($exercise->id)->deleted_at?->toIso8601String())->toBe('2026-01-15T10:30:00+00:00');
});

// Porté : Past_session_loads_its_deleted_exercise_and_workout_when_filter_is_ignored
it('loads the deleted exercise and workout of a past session', function () {
    ['exercise' => $exercise, 'workout' => $workout, 'session' => $session] = historyWithDeletedExerciseAndWorkout();

    $loaded = WorkoutSession::query()->with(['workout', 'exercises.exercise'])->findOrFail($session->id);

    expect($loaded->workout?->id)->toBe($workout->id)
        ->and($loaded->exercises)->toHaveCount(1)
        ->and($loaded->exercises->first()?->exercise->id)->toBe($exercise->id)
        ->and($loaded->exercises->first()?->exercise->trashed())->toBeTrue();
});

// Porté (inversé) : Past_session_silently_loses_deleted_exercise_and_workout_without_ignoring_filter.
// Le piège n'existe plus : sans withTrashed() explicite, les relations et whereHas gardent l'historique ; une
// ligne de programme garde aussi son exercice supprimé.
it('does not lose deleted exercises and workouts through history relations', function () {
    ['exercise' => $exercise, 'workout' => $workout, 'session' => $session] = historyWithDeletedExerciseAndWorkout();

    expect(WorkoutSession::query()->whereKey($session->id)->whereHas('workout')->whereHas('exercises.exercise')->exists())->toBeTrue()
        ->and($session->workout()->first()?->id)->toBe($workout->id)
        ->and(WorkoutExercise::query()->where('workout_id', $workout->id)->with('exercise')->firstOrFail()->exercise->id)->toBe($exercise->id)
        ->and(Workout::withTrashed()->with('exercises.exercise')->findOrFail($workout->id)->exercises)->toHaveCount(1);
});

// Porté : Used_exercise_cannot_be_physically_deleted
it('refuses to physically delete an exercise used by the history', function () {
    ['exercise' => $exercise] = historyWithDeletedExerciseAndWorkout();

    // Deux clés étrangères RESTRICT protègent l'exercice (lignes de séance et de programme) : seul le SQLSTATE
    // compte, comme en C#.
    $exception = assertViolates(fn () => Exercise::withTrashed()->whereKey($exercise->id)->forceDelete(), '23503');

    expect($exception->getMessage())->toMatch('/fk_(session|workout)_exercises_exercises_exercise_id/')
        ->and(Exercise::withTrashed()->whereKey($exercise->id)->exists())->toBeTrue();
});
