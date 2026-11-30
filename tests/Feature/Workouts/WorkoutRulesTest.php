<?php

use App\Models\Exercise;
use App\Models\Workout;
use Database\Seeders\ReferenceData;

/*
| Visibilité, droits, contenu d'un programme public ou global, exercices supprimés (WorkoutRulesTests en C#).
*/

// Porté : Someone_elses_private_workout_is_404_everywhere
it('answers 404 everywhere for a private workout of someone else', function () {
    $owner = newUser();
    $stranger = newUser();
    $workout = createWorkout($owner['token'], 'Privé '.uniqueSuffix());
    $url = "/workouts/{$workout['id']}";

    $read = assertProblem(api('GET', $url, accessToken: $stranger['token']), 404, 'workout_not_found');
    assertProblem(putWorkout($stranger['token'], $workout['id'], 'Volé', defaultLines()), 404, 'workout_not_found');
    assertProblem(api('DELETE', $url, accessToken: $stranger['token']), 404, 'workout_not_found');
    assertProblem(api('PUT', "{$url}/like", accessToken: $stranger['token']), 404, 'workout_not_found');
    assertProblem(api('DELETE', "{$url}/like", accessToken: $stranger['token']), 404, 'workout_not_found');
    assertProblem(api('POST', "{$url}/fork", accessToken: $stranger['token']), 404, 'workout_not_found');

    expect($read['detail'])->toBe('Programme introuvable.')
        ->and(listWorkouts($stranger['token'], 'scope=public&search='.rawurlencode($workout['name']))['items'])->toBe([]);
});

// Porté : Global_and_public_workouts_are_visible_but_only_editable_with_rights
it('shows global and public workouts but lets them be edited only with the rights', function () {
    $owner = newUser();
    $reader = newUser();
    $admin = newUser(admin: true);
    $shared = createWorkout($owner['token'], 'Public '.uniqueSuffix(), isPublic: true);

    $global = getWorkout($reader['token'], ReferenceData::WORKOUT_LEGS);
    $visible = getWorkout($reader['token'], $shared['id']);

    expect($global['isGlobal'])->toBeTrue()
        ->and($global['createdBy'])->toBeNull()
        ->and($visible['createdBy'])->toBe(['id' => $owner['id'], 'username' => $owner['username']])
        ->and($visible['isMine'])->toBeFalse();
    $forbidden = assertProblem(putWorkout($reader['token'], $shared['id'], 'Volé', defaultLines(), isPublic: true), 403, 'workout_forbidden');
    expect($forbidden['detail'])->toBe('Vous ne pouvez pas modifier ce programme.');
    assertProblem(api('DELETE', "/workouts/{$shared['id']}", accessToken: $reader['token']), 403, 'workout_forbidden');

    $globalLines = [line(ReferenceData::EXERCISE_SQUAT)];
    assertProblem(putWorkout($reader['token'], ReferenceData::WORKOUT_LEGS, 'Volé', $globalLines, isPublic: true), 403, 'workout_forbidden');
    $created = createWorkout($admin['token'], 'Officiel '.uniqueSuffix(), $globalLines, tagIds: [ReferenceData::TAG_QUADRICEPS], isGlobal: true);
    expect([$created['isGlobal'], $created['isPublic']])->toBe([true, true])
        ->and($created['createdBy'])->toBeNull()
        ->and($created['isMine'])->toBeFalse()
        ->and(Workout::query()->findOrFail($created['id'])->created_by_user_id)->toBeNull();
    putWorkout($admin['token'], $created['id'], 'Renommé', $globalLines, isPublic: true)->assertOk()->assertJsonPath('name', 'Renommé');
});

// Ajouté (règle sans test) : suppression d'un programme global par l'admin.
it('lets an admin delete a global workout', function () {
    $admin = newUser(admin: true);
    $user = newUser();

    api('DELETE', '/workouts/'.ReferenceData::WORKOUT_LEGS, accessToken: $admin['token'])->assertNoContent();

    assertProblem(api('GET', '/workouts/'.ReferenceData::WORKOUT_LEGS, accessToken: $user['token']), 404, 'workout_not_found');
    expect(Workout::withTrashed()->findOrFail(ReferenceData::WORKOUT_LEGS)->deleted_at)->not->toBeNull();
});

// Porté : Global_workout_requires_the_permission_global_exercises_and_global_tags
it('requires the permission, global exercises and global tags for a global workout', function () {
    $user = newUser();
    $admin = newUser(admin: true);
    $publicExercise = createExercise($admin['token'], 'Public admin '.uniqueSuffix(), isPublic: true);
    $privateTag = createTag($admin['token'], 'Perso '.uniqueSuffix());

    $denied = assertProblem(postWorkout($user['token'], 'Officiel', isGlobal: true), 403, 'global_forbidden');
    $nonGlobal = assertProblem(postWorkout($admin['token'], 'Officiel', [line($publicExercise['id'])], isGlobal: true), 409, 'workout_has_non_global_exercises');
    $tags = assertProblem(postWorkout($admin['token'], 'Officiel', isGlobal: true, tagIds: [$privateTag['id']]), 400, 'invalid_tags');

    expect($denied['detail'])->toBe('Seul un administrateur peut ajouter un programme au catalogue officiel.')
        ->and($nonGlobal['detail'])->toBe('Un programme officiel ne contient que des exercices du catalogue officiel.')
        ->and($nonGlobal['exercises'])->toBe([['id' => $publicExercise['id'], 'label' => $publicExercise['label']]])
        ->and($tags['detail'])->toBe("Un contenu global n'utilise que des libellés globaux.");
});

// Porté : Private_exercise_in_a_public_workout_returns_409_on_create_update_and_publish
it('returns 409 for a private exercise in a public workout on create, update and publish', function () {
    $me = newUser();
    $privateExercise = createExercise($me['token'], 'Privé '.uniqueSuffix());
    $withPrivate = [line(ReferenceData::EXERCISE_SQUAT), line($privateExercise['id'])];

    $create = assertProblem(postWorkout($me['token'], 'Public', $withPrivate, isPublic: true), 409, 'workout_has_private_exercises');
    expect($create['detail'])->toBe('Un programme public ne peut contenir que des exercices publics ou officiels.')
        ->and($create['exercises'])->toBe([['id' => $privateExercise['id'], 'label' => $privateExercise['label']]]);

    $publicWorkout = createWorkout($me['token'], 'Public '.uniqueSuffix(), isPublic: true);
    assertProblem(putWorkout($me['token'], $publicWorkout['id'], 'Public', $withPrivate, isPublic: true), 409, 'workout_has_private_exercises');

    $privateWorkout = createWorkout($me['token'], 'Privé '.uniqueSuffix(), $withPrivate);
    $keepLines = array_map(fn (array $line): array => line($line['exercise']['id'], id: $line['id']), $privateWorkout['exercises']);
    assertProblem(putWorkout($me['token'], $privateWorkout['id'], 'Publié', $keepLines, isPublic: true), 409, 'workout_has_private_exercises');
});

// Ajouté : les exercices fautifs sont tous listés, triés par libellé.
it('lists every offending exercise sorted by label', function () {
    $me = newUser();
    $zebra = createExercise($me['token'], 'Zèbre '.uniqueSuffix());
    $apple = createExercise($me['token'], 'Abricot '.uniqueSuffix());

    $problem = assertProblem(postWorkout($me['token'], 'Public', [line($zebra['id']), line(ReferenceData::EXERCISE_SQUAT), line($apple['id'])], isPublic: true), 409, 'workout_has_private_exercises');

    expect(array_column($problem['exercises'], 'id'))->toBe([$apple['id'], $zebra['id']]);
});

// Ajouté : un PUT sans publication ne revérifie que les exercices ajoutés ; un programme public garde un exercice
// devenu privé (données anciennes) tant qu'il n'est pas ajouté de nouveau.
it('checks only the added exercises on a put that does not publish', function () {
    $me = newUser();
    $exercise = createExercise($me['token'], 'Devenu privé '.uniqueSuffix(), isPublic: true);
    $workout = createWorkout($me['token'], 'Public '.uniqueSuffix(), [line($exercise['id'])], isPublic: true);
    Exercise::query()->whereKey($exercise['id'])->toBase()->update(['is_public' => false]);
    $lineId = $workout['exercises'][0]['id'];

    putWorkout($me['token'], $workout['id'], 'Gardé', [line($exercise['id'], 4, id: $lineId), line(ReferenceData::EXERCISE_DEADLIFT)], isPublic: true)->assertOk();
    $readded = assertProblem(putWorkout($me['token'], $workout['id'], 'Rajouté', [line($exercise['id'])], isPublic: true), 409, 'workout_has_private_exercises');

    expect($readded['exercises'][0]['id'])->toBe($exercise['id']);
});

// Ajouté (règle sans test) : une ligne conservée dont l'exercice change est vérifiée comme un ajout.
it('checks a kept line whose exercise changes as an added exercise', function () {
    $me = newUser();
    $other = newUser();
    $privateOfOther = createExercise($other['token'], 'Privé autre '.uniqueSuffix());
    $deleted = createExercise($me['token'], 'Supprimé '.uniqueSuffix());
    $workout = createWorkout($me['token'], 'Programme '.uniqueSuffix(), [line(ReferenceData::EXERCISE_SQUAT)]);
    $lineId = $workout['exercises'][0]['id'];
    api('DELETE', "/exercises/{$deleted['id']}", accessToken: $me['token'])->assertNoContent();

    $invisible = assertProblem(putWorkout($me['token'], $workout['id'], 'X', [line($privateOfOther['id'], id: $lineId)]), 400, 'invalid_exercises');
    $removed = assertProblem(putWorkout($me['token'], $workout['id'], 'X', [line($deleted['id'], id: $lineId)]), 400, 'invalid_exercises');
    $changed = putWorkout($me['token'], $workout['id'], 'X', [line(ReferenceData::EXERCISE_DEADLIFT, id: $lineId)])->assertOk();

    expect($invisible['exerciseIds'])->toBe([$privateOfOther['id']])
        ->and($invisible['detail'])->toBe('Exercice introuvable, supprimé ou inaccessible.')
        ->and($removed['exerciseIds'])->toBe([$deleted['id']])
        ->and($changed->json('exercises.0.id'))->toBe($lineId)
        ->and($changed->json('exercises.0.exercise.id'))->toBe(ReferenceData::EXERCISE_DEADLIFT);
});

// Porté : Deleted_exercise_cannot_be_added_but_is_kept_by_id_and_flagged
it('refuses to add a deleted exercise but keeps and flags it by line id', function () {
    $me = newUser();
    $exercise = createExercise($me['token'], 'Bientôt supprimé '.uniqueSuffix());
    $workout = createWorkout($me['token'], 'Programme '.uniqueSuffix(), [line(ReferenceData::EXERCISE_SQUAT), line($exercise['id'], 3, 12)]);
    api('DELETE', "/exercises/{$exercise['id']}", accessToken: $me['token'])->assertNoContent();

    $add = assertProblem(postWorkout($me['token'], 'Nouveau', [line($exercise['id'])]), 400, 'invalid_exercises');
    expect($add['exerciseIds'])->toBe([$exercise['id']]);

    $detail = getWorkout($me['token'], $workout['id']);
    $deletedLine = collect($detail['exercises'])->firstWhere('exercise.id', $exercise['id']);
    expect($deletedLine['exercise']['isDeleted'])->toBeTrue()
        ->and($detail['exercisesCount'])->toBe(2)
        ->and(listWorkouts($me['token'], 'search='.rawurlencode($workout['name']))['items'][0]['exercisesCount'])->toBe(2);

    assertProblem(putWorkout($me['token'], $workout['id'], $workout['name'], [line(ReferenceData::EXERCISE_SQUAT), line($exercise['id'])]), 400, 'invalid_exercises');

    $kept = putWorkout($me['token'], $workout['id'], 'Renommé', [line($exercise['id'], 5, 5, id: $deletedLine['id']), line(ReferenceData::EXERCISE_DEADLIFT)])->assertOk()->json();
    expect($kept['exercises'][0]['id'])->toBe($deletedLine['id'])
        ->and($kept['exercises'][0]['exercise']['isDeleted'])->toBeTrue()
        ->and($kept['exercises'][0]['targetSets'])->toBe(5);
});

// Exercise_used_by_others_cannot_become_private_but_stays_loaded_if_data_says_so : porté en L5 avec les exercices
// (tests/Feature/Exercises/ExerciseVisibilityTest.php), complété en L6 par GET /workouts/{id}.

// Porté : Exercise_count_must_be_between_1_and_30 (2 cas)
it('requires 1 to 30 exercises ({0})', function (int $count) {
    $me = newUser();

    $problem = assertProblem(postWorkout($me['token'], 'Bornes', array_fill(0, $count, line(ReferenceData::EXERCISE_SQUAT))), 400);

    expect($problem['errors']['exercises'])->toBe(['Un programme contient de 1 à 30 exercices.']);
})->with([0, 31]);

// Porté : Same_exercise_may_appear_twice_and_order_follows_the_array
it('lets the same exercise appear twice with the order of the array', function () {
    $me = newUser();

    $workout = createWorkout($me['token'], 'Doublon '.uniqueSuffix(), [line(ReferenceData::EXERCISE_SQUAT, 5, 5), line(ReferenceData::EXERCISE_BENCH_PRESS), line(ReferenceData::EXERCISE_SQUAT, 3, 12)]);

    expect(array_column($workout['exercises'], 'order'))->toBe([1, 2, 3])
        ->and(array_column(array_column($workout['exercises'], 'exercise'), 'id'))->toBe([ReferenceData::EXERCISE_SQUAT, ReferenceData::EXERCISE_BENCH_PRESS, ReferenceData::EXERCISE_SQUAT]);
});

// Porté : Target_bounds_are_enforced (6 cas)
it('enforces the target bounds ({0}, {1}, {2})', function (int $sets, int $reps, int $rest, string $field) {
    $me = newUser();

    $problem = assertProblem(postWorkout($me['token'], 'Bornes', [line(ReferenceData::EXERCISE_SQUAT, $sets, $reps, $rest)]), 400);

    expect(array_keys($problem['errors']))->toBe(["exercises[0].{$field}"]);
})->with([
    [0, 10, 60, 'targetSets'],
    [21, 10, 60, 'targetSets'],
    [3, 0, 60, 'targetReps'],
    [3, 101, 60, 'targetReps'],
    [3, 10, -1, 'restTimeSeconds'],
    [3, 10, 901, 'restTimeSeconds'],
]);

// Ajouté : validation du corps (nom, jour, libellés, exercice vide), bornes incluses acceptées.
it('validates the body of a workout', function () {
    $this->withoutContractRequestChecks(); // tolérance testée, hors contrat : scheduledDay sans tenir compte de la casse
    $me = newUser();

    $problem = assertProblem(api('POST', '/workouts', [
        'name' => '  ', 'scheduledDay' => 'Lundi', 'tagIds' => array_fill(0, 21, ReferenceData::TAG_CHEST), 'isPublic' => 'non',
        'exercises' => [['exerciseId' => '00000000-0000-0000-0000-000000000000'], ['targetSets' => 3]],
    ], $me['token']), 400);
    $long = assertProblem(postWorkout($me['token'], str_repeat('n', 129)), 400);
    $bounds = createWorkout($me['token'], '  Bornes incluses  ', [line(ReferenceData::EXERCISE_SQUAT, 20, 100, 900), line(ReferenceData::EXERCISE_SQUAT, 1, 1, 0)], scheduledDay: 'saturday');

    expect($problem['errors']['name'])->toBe(['Le nom du programme est obligatoire.'])
        ->and($problem['errors']['tagIds'])->toBe(['20 libellés au maximum.'])
        ->and(array_keys($problem['errors']))->toContain('scheduledDay', 'isPublic', 'exercises[0].exerciseId', 'exercises[1].exerciseId')
        ->and($long['errors']['name'])->toBe(['Le nom ne doit pas dépasser 128 caractères.'])
        ->and($bounds['name'])->toBe('Bornes incluses')
        ->and($bounds['scheduledDay'])->toBe('Saturday'); // jour lu sans tenir compte de la casse
});

// Ajouté (règle sans test) : une même ligne (id) au plus une fois dans le tableau.
it('refuses the same line twice in a put', function () {
    $me = newUser();
    $workout = createWorkout($me['token'], 'Lignes '.uniqueSuffix());
    $lineId = $workout['exercises'][0]['id'];

    $problem = assertProblem(putWorkout($me['token'], $workout['id'], 'X', [line(ReferenceData::EXERCISE_SQUAT, id: $lineId), line(ReferenceData::EXERCISE_DEADLIFT, id: strtoupper($lineId))]), 400);

    expect($problem['errors']['exercises'])->toBe(["Une même ligne ne peut apparaître qu'une fois."]);
});

// Ajouté (règle sans test) : PUT ignore isGlobal ; global_must_be_public.
it('ignores isGlobal on put and keeps a global workout public', function () {
    $me = newUser();
    $admin = newUser(admin: true);
    $workout = createWorkout($me['token'], 'Personnel '.uniqueSuffix());

    $put = api('PUT', "/workouts/{$workout['id']}", ['name' => 'Toujours personnel', 'isPublic' => false, 'isGlobal' => true, 'exercises' => defaultLines()], $me['token'])->assertOk();
    $private = assertProblem(putWorkout($admin['token'], ReferenceData::WORKOUT_LEGS, 'Jambes', [line(ReferenceData::EXERCISE_SQUAT)], isPublic: false), 400, 'global_must_be_public');

    expect([$put->json('isGlobal'), $put->json('isMine')])->toBe([false, true])
        ->and(Workout::query()->findOrFail($workout['id'])->created_by_user_id)->toBe($me['id'])
        ->and($private['detail'])->toBe('Un programme du catalogue officiel reste public.');
});

// Porté : Deleted_workout_is_invisible
it('hides a deleted workout', function () {
    $me = newUser();
    $workout = createWorkout($me['token'], 'Supprimé '.uniqueSuffix());

    api('DELETE', "/workouts/{$workout['id']}", accessToken: $me['token'])->assertNoContent();

    assertProblem(api('GET', "/workouts/{$workout['id']}", accessToken: $me['token']), 404, 'workout_not_found');
    expect(listWorkouts($me['token'], 'search='.rawurlencode($workout['name']))['items'])->toBe([])
        ->and(Workout::withTrashed()->findOrFail($workout['id'])->deleted_at?->toIso8601String())->toBe(now()->toIso8601String());
});
