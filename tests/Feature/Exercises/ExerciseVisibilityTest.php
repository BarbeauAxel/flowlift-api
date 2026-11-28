<?php

use App\Models\Exercise;
use App\Models\SessionExercise;
use App\Models\Workout;
use App\Models\WorkoutExercise;
use App\Models\WorkoutSession;
use Database\Seeders\ReferenceData;
use Tests\Support\TestImages;

/*
| Visibilité et droits des exercices (ExerciseVisibilityTests en C#, et la règle « utilisé par d'autres » de
| WorkoutRulesTests).
*/

// Porté : Someone_elses_private_exercise_is_404_for_read_update_delete_like_and_image
it('answers 404 for read, update, delete, like and image on a private exercise of someone else', function () {
    $owner = newUser();
    $stranger = newUser();
    $exercise = createExercise($owner['token'], 'Privé '.uniqueSuffix());
    $url = "/exercises/{$exercise['id']}";

    $read = assertProblem(api('GET', $url, accessToken: $stranger['token']), 404, 'exercise_not_found');
    expect($read['detail'])->toBe('Exercice introuvable.');
    assertProblem(api('PATCH', $url, ['label' => 'Volé'], $stranger['token']), 404, 'exercise_not_found');
    assertProblem(api('DELETE', $url, accessToken: $stranger['token']), 404, 'exercise_not_found');
    assertProblem(api('PUT', "{$url}/like", accessToken: $stranger['token']), 404, 'exercise_not_found');
    assertProblem(api('DELETE', "{$url}/like", accessToken: $stranger['token']), 404, 'exercise_not_found');
    assertProblem(uploadImage("{$url}/image", TestImages::png(), $stranger['token'], 'a.png', 'image/png'), 404, 'exercise_not_found');
    assertProblem(api('DELETE', "{$url}/image", accessToken: $stranger['token']), 404, 'exercise_not_found');

    expect(listExercises($stranger['token'], 'search='.rawurlencode($exercise['label']))['items'])->toBe([]);
});

// Porté : Global_and_public_exercises_are_visible_to_everyone
it('shows global and public exercises to everyone', function () {
    $owner = newUser();
    $reader = newUser();
    $shared = createExercise($owner['token'], 'Public '.uniqueSuffix(), isPublic: true);

    $global = getExercise($reader['token'], ReferenceData::EXERCISE_BENCH_PRESS);
    $visible = getExercise($reader['token'], $shared['id']);

    expect($global['isGlobal'])->toBeTrue()
        ->and($global['createdBy'])->toBeNull()
        ->and($visible['isMine'])->toBeFalse()
        ->and($visible['createdBy'])->toBe(['id' => $owner['id'], 'username' => $owner['username']]);
});

// Porté : Deleted_exercise_is_invisible_even_to_its_owner
it('hides a deleted exercise even from its owner', function () {
    $owner = newUser();
    $exercise = createExercise($owner['token'], 'Supprimé '.uniqueSuffix(), isPublic: true);

    api('DELETE', "/exercises/{$exercise['id']}", accessToken: $owner['token'])->assertNoContent();

    assertProblem(api('GET', "/exercises/{$exercise['id']}", accessToken: $owner['token']), 404, 'exercise_not_found');
    expect(listExercises($owner['token'], 'search='.rawurlencode($exercise['label']))['items'])->toBe([])
        ->and(Exercise::withTrashed()->findOrFail($exercise['id'])->deleted_at?->toIso8601String())->toBe(now()->toIso8601String());
});

// Porté : Public_exercise_of_someone_else_is_visible_but_not_editable
it('lets a public exercise of someone else be seen but not edited', function () {
    $owner = newUser();
    $stranger = newUser();
    $exercise = createExercise($owner['token'], 'Public '.uniqueSuffix(), isPublic: true);

    $problem = assertProblem(api('PATCH', "/exercises/{$exercise['id']}", ['label' => 'Volé'], $stranger['token']), 403, 'exercise_forbidden');
    expect($problem['detail'])->toBe('Vous ne pouvez pas modifier cet exercice.');
    assertProblem(api('DELETE', "/exercises/{$exercise['id']}", accessToken: $stranger['token']), 403, 'exercise_forbidden');
    assertProblem(api('DELETE', "/exercises/{$exercise['id']}/image", accessToken: $stranger['token']), 403, 'exercise_forbidden');
    api('PUT', "/exercises/{$exercise['id']}/like", accessToken: $stranger['token'])->assertNoContent(); // le like reste permis
});

// Porté : Global_exercise_needs_the_permission_to_be_edited
it('needs the permission to edit a global exercise', function () {
    $user = newUser();
    $admin = newUser(admin: true);
    $global = createExercise($admin['token'], 'Global '.uniqueSuffix(), isGlobal: true);

    assertProblem(api('PATCH', "/exercises/{$global['id']}", ['difficulty' => 4], $user['token']), 403, 'exercise_forbidden');
    api('PATCH', "/exercises/{$global['id']}", ['difficulty' => 4], $admin['token'])->assertOk()->assertJsonPath('difficulty', 4);
});

// Ajouté (règle sans test) : suppression d'un exercice global par l'admin, refusée sans la permission.
it('lets an admin delete a global exercise', function () {
    $user = newUser();
    $admin = newUser(admin: true);

    assertProblem(api('DELETE', '/exercises/'.ReferenceData::EXERCISE_PLANK, accessToken: $user['token']), 403, 'exercise_forbidden');
    api('DELETE', '/exercises/'.ReferenceData::EXERCISE_PLANK, accessToken: $admin['token'])->assertNoContent();

    assertProblem(api('GET', '/exercises/'.ReferenceData::EXERCISE_PLANK, accessToken: $user['token']), 404, 'exercise_not_found');
});

// Porté : Making_a_public_exercise_private_again_is_allowed
it('allows making a public exercise private again', function () {
    $owner = newUser();
    $reader = newUser();
    $exercise = createExercise($owner['token'], 'Bascule '.uniqueSuffix(), isPublic: true);

    api('PATCH', "/exercises/{$exercise['id']}", ['isPublic' => false], $owner['token'])->assertOk()->assertJsonPath('isPublic', false);

    assertProblem(api('GET', "/exercises/{$exercise['id']}", accessToken: $reader['token']), 404, 'exercise_not_found');
});

// Porté : Exercise_used_by_others_cannot_become_private_but_stays_loaded_if_data_says_so (WorkoutRulesTests).
// Complété en L6 : le programme (public) est créé par POST /workouts, et « reste chargé » est vérifié par
// GET /workouts/{id}, pour l'auteur du programme comme pour un lecteur.
it('refuses to make private an exercise used in the workout of someone else, which still loads it', function () {
    $author = newUser();
    $me = newUser();
    $reader = newUser();
    $exercise = createExercise($author['token'], 'Partagé '.uniqueSuffix(), isPublic: true);
    $workout = createWorkout($me['token'], 'Avec partagé '.uniqueSuffix(), [line($exercise['id'])], isPublic: true);

    $problem = assertProblem(api('PATCH', "/exercises/{$exercise['id']}", ['isPublic' => false], $author['token']), 409, 'exercise_used_by_others');
    expect($problem['detail'])->toBe("Cet exercice est utilisé dans les programmes ou les séances d'autres utilisateurs : il ne peut plus redevenir privé (sa suppression reste possible).");

    // Données antérieures à cette règle : l'exercice privé reste chargé dans le programme.
    Exercise::query()->whereKey($exercise['id'])->toBase()->update(['is_public' => false]);
    foreach ([$me, $reader] as $viewer) {
        $lines = getWorkout($viewer['token'], $workout['id'])['exercises'];
        expect($lines)->toHaveCount(1)
            ->and($lines[0]['exercise']['id'])->toBe($exercise['id'])
            ->and($lines[0]['exercise']['label'])->toBe($exercise['label'])
            ->and($lines[0]['exercise']['isDeleted'])->toBeFalse();
    }
    assertProblem(api('GET', "/exercises/{$exercise['id']}", accessToken: $reader['token']), 404, 'exercise_not_found'); // mais plus visible seul
});

// Ajouté (règle sans test) : utilisé seulement dans la SÉANCE d'un autre (séance créée par factory).
it('refuses to make private an exercise used only in the session of someone else', function () {
    $author = newUser();
    $other = newUser();
    $exercise = createExercise($author['token'], 'En séance '.uniqueSuffix(), isPublic: true);
    $session = WorkoutSession::factory()->create(['user_id' => $other['id']]);
    SessionExercise::factory()->create(['workout_session_id' => $session->id, 'exercise_id' => $exercise['id']]);

    assertProblem(api('PATCH', "/exercises/{$exercise['id']}", ['isPublic' => false], $author['token']), 409, 'exercise_used_by_others');

    expect(getExercise($author['token'], $exercise['id'])['isPublic'])->toBeTrue();
    api('DELETE', "/exercises/{$exercise['id']}", accessToken: $author['token'])->assertNoContent(); // la suppression reste possible
});

// Ajouté (règle sans test) : utilisé dans un programme GLOBAL (sans créateur).
it('refuses to make private an exercise used in a global workout', function () {
    $author = newUser();
    $exercise = createExercise($author['token'], 'Au catalogue '.uniqueSuffix(), isPublic: true);
    $workout = Workout::factory()->create(['is_global' => true, 'is_public' => true, 'created_by_user_id' => null]);
    WorkoutExercise::factory()->create(['workout_id' => $workout->id, 'exercise_id' => $exercise['id']]);

    assertProblem(api('PATCH', "/exercises/{$exercise['id']}", ['isPublic' => false], $author['token']), 409, 'exercise_used_by_others');
});

// Ajouté : mes propres programmes et séances, ou le programme supprimé d'un autre, ne bloquent pas.
it('allows making private an exercise used only by me or in a deleted workout of someone else', function () {
    $author = newUser();
    $other = newUser();
    $exercise = createExercise($author['token'], 'Pour moi '.uniqueSuffix(), isPublic: true);
    $mine = Workout::factory()->create(['created_by_user_id' => $author['id']]);
    WorkoutExercise::factory()->create(['workout_id' => $mine->id, 'exercise_id' => $exercise['id']]);
    $session = WorkoutSession::factory()->create(['user_id' => $author['id']]);
    SessionExercise::factory()->create(['workout_session_id' => $session->id, 'exercise_id' => $exercise['id']]);
    $deleted = Workout::factory()->create(['created_by_user_id' => $other['id'], 'deleted_at' => now()]);
    WorkoutExercise::factory()->create(['workout_id' => $deleted->id, 'exercise_id' => $exercise['id']]);

    api('PATCH', "/exercises/{$exercise['id']}", ['isPublic' => false], $author['token'])->assertOk();
});

// Ajouté (règle sans test) : code global_must_be_public.
it('keeps a global exercise public', function () {
    $admin = newUser(admin: true);

    $problem = assertProblem(api('PATCH', '/exercises/'.ReferenceData::EXERCISE_SQUAT, ['isPublic' => false], $admin['token']), 400, 'global_must_be_public');

    expect($problem['detail'])->toBe('Un exercice du catalogue officiel reste public.')
        ->and(Exercise::query()->findOrFail(ReferenceData::EXERCISE_SQUAT)->is_public)->toBeTrue();
});

// Ajouté : un identifiant qui n'est pas un UUID ne correspond à aucune route (404 avec un jeton).
it('answers 404 for an id that is not a uuid', function () {
    $me = newUser();

    assertProblem(api('GET', '/exercises/pas-un-guid', accessToken: $me['token']), 404);
});
