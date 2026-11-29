<?php

use App\Enums\MeasurementType;
use App\Models\Exercise;
use App\Models\ExerciseLike;
use App\Models\Measurement;
use App\Models\Metric;
use App\Models\Picture;
use App\Models\RefreshToken;
use App\Models\SessionExercise;
use App\Models\Set;
use App\Models\SetValue;
use App\Models\Tag;
use App\Models\User;
use App\Models\Workout;
use App\Models\WorkoutExercise;
use App\Models\WorkoutLike;
use App\Models\WorkoutSession;
use Illuminate\Support\Facades\DB;

/*
| Comportements ON DELETE des clés étrangères (UserDeletionTests en C#, et règles du schéma sans test en C#).
| Les suppressions passent par SQL : on teste la base, pas Eloquent.
*/

const FOREIGN_KEY_VIOLATION = '23503';

// Porté : Deleting_a_user_cascades_to_personal_data_and_keeps_public_content
it('cascades a user deletion to personal data and keeps public content', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $metric = Metric::factory()->create(['label' => 'Poids', 'unit' => 'kg']);
    $publicExercise = Exercise::factory()->public()->create(['created_by_user_id' => $user->id]);
    $publicWorkout = Workout::factory()->public()->create(['name' => 'Programme public', 'created_by_user_id' => $user->id]);
    $personalTag = Tag::factory()->create(['label' => 'Perso', 'created_by_user_id' => $user->id]);
    $session = WorkoutSession::factory()->create(['user_id' => $user->id, 'workout_id' => $publicWorkout->id, 'started_at' => now()->subHour()]);
    $line = SessionExercise::factory()->create(['workout_session_id' => $session->id, 'exercise_id' => $publicExercise->id, 'order' => 1]);
    $set = Set::factory()->create(['session_exercise_id' => $line->id, 'order' => 1, 'reps' => 8]);
    SetValue::factory()->create(['set_id' => $set->id, 'metric_id' => $metric->id, 'value' => '80']);
    // Sans uploaded_by_user_id, contrairement au test C# : dans la transaction du test, la ligne vient d'être
    // insérée et PostgreSQL revérifie alors sa clé vers la séance quand ON DELETE SET NULL la modifie, alors que
    // la cascade a déjà supprimé la séance. Avec des données déjà validées (le cas réel, et le test C#), la
    // vérification est sautée. Le SET NULL de l'auteur est testé plus bas.
    $picture = Picture::factory()->create(['path' => 'sessions/1.jpg', 'workout_session_id' => $session->id]);
    RefreshToken::factory()->create(['user_id' => $user->id]);
    Measurement::factory()->create(['user_id' => $user->id, 'type' => MeasurementType::Weight, 'value' => '80.5']);
    ExerciseLike::factory()->create(['user_id' => $user->id, 'exercise_id' => $publicExercise->id]);
    WorkoutLike::factory()->create(['user_id' => $user->id, 'workout_id' => $publicWorkout->id]);
    // « J'aime » d'un autre utilisateur sur le contenu public : doit survivre.
    ExerciseLike::factory()->create(['user_id' => $otherUser->id, 'exercise_id' => $publicExercise->id]);

    expect(DB::delete('DELETE FROM users WHERE id = ?', [$user->id]))->toBe(1);

    expect(RefreshToken::query()->where('user_id', $user->id)->exists())->toBeFalse()
        ->and(Measurement::query()->where('user_id', $user->id)->exists())->toBeFalse()
        ->and(ExerciseLike::query()->where('user_id', $user->id)->exists())->toBeFalse()
        ->and(WorkoutLike::query()->where('user_id', $user->id)->exists())->toBeFalse()
        ->and(WorkoutSession::query()->where('user_id', $user->id)->exists())->toBeFalse()
        ->and(SessionExercise::query()->where('workout_session_id', $session->id)->exists())->toBeFalse()
        ->and(Set::query()->whereKey($set->id)->exists())->toBeFalse()
        ->and(SetValue::query()->where('set_id', $set->id)->exists())->toBeFalse()
        ->and(Picture::query()->whereKey($picture->id)->exists())->toBeFalse()
        ->and(Tag::query()->whereKey($personalTag->id)->exists())->toBeFalse()
        ->and(Exercise::withTrashed()->findOrFail($publicExercise->id)->created_by_user_id)->toBeNull()
        ->and(Workout::withTrashed()->findOrFail($publicWorkout->id)->created_by_user_id)->toBeNull()
        ->and(ExerciseLike::query()->where(['user_id' => $otherUser->id, 'exercise_id' => $publicExercise->id])->exists())->toBeTrue()
        ->and(Metric::query()->whereKey($metric->id)->exists())->toBeTrue();
});

// Ajouté : les clés étrangères RESTRICT (métriques, exercices, programmes utilisés par l'historique).
it('restricts the deletion of a {0} still in use', function (string $table, Closure $usedId, string $constraint) {
    $id = $usedId();

    assertViolates(fn () => DB::delete("DELETE FROM {$table} WHERE id = ?", [$id]), FOREIGN_KEY_VIOLATION, $constraint);
})->with([
    'metric of an exercise' => ['metrics', function () {
        $metric = Metric::factory()->create();
        Exercise::factory()->create()->metrics()->attach($metric->id);

        return $metric->id;
    }, 'fk_exercise_metrics_metrics_metric_id'],
    'metric of a set value' => ['metrics', fn () => SetValue::factory()->create()->metric_id, 'fk_set_values_metrics_metric_id'],
    'exercise of a workout line' => ['exercises', fn () => WorkoutExercise::factory()->create()->exercise_id, 'fk_workout_exercises_exercises_exercise_id'],
    'exercise of a session line' => ['exercises', fn () => SessionExercise::factory()->create()->exercise_id, 'fk_session_exercises_exercises_exercise_id'],
    'workout of a session' => ['workouts', fn () => WorkoutSession::factory()->create(['workout_id' => Workout::factory()->create()->id])->workout_id, 'fk_workout_sessions_workouts_workout_id'],
]);

// Ajouté : les clés étrangères SET NULL (images, copie de programme, jeton remplacé, auteur d'une image).
it('sets the reference to NULL when the picture, workout, token or user is deleted', function () {
    $avatar = Picture::factory()->create();
    $user = User::factory()->create(['avatar_picture_id' => $avatar->id]);
    $image = Picture::factory()->create();
    $exercise = Exercise::factory()->create(['image_picture_id' => $image->id]);
    $original = Workout::factory()->public()->create();
    $fork = Workout::factory()->create(['forked_from_workout_id' => $original->id]);
    $replacement = RefreshToken::factory()->create(['user_id' => $user->id]);
    $token = RefreshToken::factory()->create(['user_id' => $user->id, 'replaced_by_token_id' => $replacement->id]);
    $uploader = User::factory()->create();
    $exercisePicture = Picture::factory()->create(['uploaded_by_user_id' => $uploader->id, 'exercise_id' => $exercise->id]);

    DB::delete('DELETE FROM pictures WHERE id IN (?, ?)', [$avatar->id, $image->id]);
    DB::delete('DELETE FROM workouts WHERE id = ?', [$original->id]);
    DB::delete('DELETE FROM refresh_tokens WHERE id = ?', [$replacement->id]);
    DB::delete('DELETE FROM users WHERE id = ?', [$uploader->id]);

    expect($user->fresh()?->avatar_picture_id)->toBeNull()
        ->and($exercise->fresh()?->image_picture_id)->toBeNull()
        ->and(Workout::withTrashed()->findOrFail($fork->id)->forked_from_workout_id)->toBeNull()
        ->and($token->fresh()?->replaced_by_token_id)->toBeNull()
        ->and($exercisePicture->fresh()?->uploaded_by_user_id)->toBeNull();
});

// Ajouté : suppression physique d'un exercice ou d'un programme inutilisé : liens N-N, « j'aime » et images suivent.
it('cascades the physical deletion of an unused exercise or workout', function () {
    $exercise = Exercise::factory()->public()->create();
    $exercise->tags()->attach(Tag::factory()->create()->id);
    $exercise->metrics()->attach(Metric::factory()->create()->id);
    ExerciseLike::factory()->create(['exercise_id' => $exercise->id]);
    Picture::factory()->create(['exercise_id' => $exercise->id]);
    $workout = Workout::factory()->public()->create();
    $workout->tags()->attach(Tag::factory()->create()->id);
    WorkoutExercise::factory()->create(['workout_id' => $workout->id]);
    WorkoutLike::factory()->create(['workout_id' => $workout->id]);

    DB::delete('DELETE FROM exercises WHERE id = ?', [$exercise->id]);
    DB::delete('DELETE FROM workouts WHERE id = ?', [$workout->id]);

    foreach (['exercise_tags', 'exercise_metrics', 'exercise_likes', 'pictures'] as $table) {
        expect(DB::table($table)->where('exercise_id', $exercise->id)->exists())->toBeFalse($table);
    }
    foreach (['workout_tags', 'workout_exercises', 'workout_likes'] as $table) {
        expect(DB::table($table)->where('workout_id', $workout->id)->exists())->toBeFalse($table);
    }
});

// Ajouté : supprimer un libellé le retire des exercices, programmes, séances et lignes de séance.
it('cascades a tag deletion to its links only', function () {
    $tag = Tag::factory()->create();
    $exercise = Exercise::factory()->create();
    $exercise->tags()->attach($tag->id);
    $workout = Workout::factory()->create();
    $workout->tags()->attach($tag->id);
    $line = SessionExercise::factory()->create();
    $line->tags()->attach($tag->id);
    $line->workoutSession()->firstOrFail()->tags()->attach($tag->id);

    DB::delete('DELETE FROM tags WHERE id = ?', [$tag->id]);

    foreach (['exercise_tags', 'workout_tags', 'session_exercise_tags', 'workout_session_tags'] as $table) {
        expect(DB::table($table)->where('tag_id', $tag->id)->exists())->toBeFalse($table);
    }
    expect(Exercise::query()->whereKey($exercise->id)->exists())->toBeTrue()
        ->and(Workout::query()->whereKey($workout->id)->exists())->toBeTrue()
        ->and(SessionExercise::query()->whereKey($line->id)->exists())->toBeTrue();
});
