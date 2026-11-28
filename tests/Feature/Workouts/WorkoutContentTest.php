<?php

use App\Enums\SetType;
use App\Models\Exercise;
use App\Models\Workout;
use App\Models\WorkoutExercise;
use Database\Seeders\ReferenceData;

/*
| PUT (lignes), durée estimée, dernière séance, fork, likes (WorkoutContentTests en C#).
*/

// Porté : Put_keeps_removes_creates_and_reorders_lines
it('keeps, removes, creates and reorders the lines on put', function () {
    $me = newUser();
    $workout = createWorkout($me['token'], 'Lignes '.uniqueSuffix(), [line(ReferenceData::EXERCISE_BENCH_PRESS, 4, 8), line(ReferenceData::EXERCISE_SQUAT, 5, 5), line(ReferenceData::EXERCISE_DEADLIFT, 3, 3)]);
    [$bench, $squat, $deadlift] = $workout['exercises'];

    $updated = putWorkout($me['token'], $workout['id'], 'Lignes v2', [
        line(ReferenceData::EXERCISE_DEADLIFT, 2, 2, id: $deadlift['id']),
        line(ReferenceData::EXERCISE_LEG_PRESS, 3, 15),
        line(ReferenceData::EXERCISE_BENCH_PRESS, 4, 8, id: $bench['id']),
    ])->assertOk()->json();

    expect($updated['name'])->toBe('Lignes v2')
        ->and(array_column($updated['exercises'], 'order'))->toBe([1, 2, 3])
        ->and($updated['exercises'][0]['id'])->toBe($deadlift['id'])
        ->and($updated['exercises'][0]['targetSets'])->toBe(2)
        ->and($updated['exercises'][1]['exercise']['id'])->toBe(ReferenceData::EXERCISE_LEG_PRESS)
        ->and(array_column($workout['exercises'], 'id'))->not->toContain($updated['exercises'][1]['id'])
        ->and($updated['exercises'][2]['id'])->toBe($bench['id'])
        ->and(WorkoutExercise::query()->where('workout_id', $workout['id'])->count())->toBe(3)
        ->and(WorkoutExercise::query()->whereKey($squat['id'])->exists())->toBeFalse(); // squat supprimé
});

// Ajouté : updatedAt du PUT, et libellés remplacés.
it('updates updatedAt and replaces the tags on put', function () {
    $me = newUser();
    $workout = createWorkout($me['token'], 'Horodaté '.uniqueSuffix(), tagIds: [ReferenceData::TAG_CHEST]);
    $this->travel(10)->minutes(); // jeton d'accès valable 15 min

    $updated = putWorkout($me['token'], $workout['id'], $workout['name'], defaultLines(), tagIds: [ReferenceData::TAG_BACK, ReferenceData::TAG_ABS])->assertOk()->json();

    expect(array_column($updated['tags'], 'id'))->toBe([ReferenceData::TAG_ABS, ReferenceData::TAG_BACK]) // Abdominaux, Dos
        ->and(Workout::query()->findOrFail($workout['id'])->updated_at->toIso8601String())->toBe(now()->toIso8601String());
});

// Porté : Put_with_a_line_of_another_workout_returns_400
it('returns 400 for a line of another workout on put', function () {
    $me = newUser();
    $first = createWorkout($me['token'], 'A '.uniqueSuffix());
    $second = createWorkout($me['token'], 'B '.uniqueSuffix());
    $lineId = $first['exercises'][0]['id'];

    $problem = assertProblem(putWorkout($me['token'], $second['id'], 'B', [line(ReferenceData::EXERCISE_SQUAT, id: $lineId)]), 400, 'invalid_workout_line');

    expect($problem['detail'])->toBe("La ligne {$lineId} n'appartient pas à ce programme.");
});

// Porté : Estimated_duration_from_targets_uses_defaults_and_rounds_to_the_minute
it('estimates the duration from the targets with defaults, rounded to the minute', function () {
    $me = newUser();

    // 4 × (8 × 4 s + 120 s) = 608 s ; défauts 3 × (10 × 4 s + 90 s) = 390 s ; 998 s → 17 min.
    $workout = createWorkout($me['token'], 'Estimation '.uniqueSuffix(), [line(ReferenceData::EXERCISE_BENCH_PRESS, 4, 8, 120), line(ReferenceData::EXERCISE_SQUAT)]);

    expect([$workout['estimatedDurationSeconds'], $workout['estimationSource']])->toBe([1020, 'targets']);
    $item = listWorkouts($me['token'], 'search='.rawurlencode($workout['name']))['items'][0];
    expect([$item['estimatedDurationSeconds'], $item['estimationSource'], $item['exercisesCount']])->toBe([1020, 'targets', 2]);
});

// Ajouté (règle sans test) : une demi-minute exacte arrondit vers le haut.
it('rounds an exact half minute up', function () {
    $me = newUser();

    // 1 × (1 × 4 s + 26 s) = 30 s → 1 min ; 1 × (1 × 4 s + 25 s) = 29 s → 0.
    $half = createWorkout($me['token'], 'Demi '.uniqueSuffix(), [line(ReferenceData::EXERCISE_SQUAT, 1, 1, 26)]);
    $below = createWorkout($me['token'], 'Moins '.uniqueSuffix(), [line(ReferenceData::EXERCISE_SQUAT, 1, 1, 25)]);
    $history = createWorkout($me['token'], 'Histoire '.uniqueSuffix());
    workoutSession($me['id'], $history['id'], now()->subDay(), null)->forceFill(['ended_at' => now()->subDay()->addSeconds(90)])->save();

    expect($half['estimatedDurationSeconds'])->toBe(60)
        ->and($below['estimatedDurationSeconds'])->toBe(0)
        ->and(getWorkout($me['token'], $history['id'])['estimatedDurationSeconds'])->toBe(120); // 1 min 30 → 2 min
});

// Porté : Estimated_duration_from_history_averages_my_last_3_finished_sessions_and_last_session_has_its_volume
it('estimates from my last 3 finished sessions and gives the last session its volume', function () {
    $me = newUser();
    $other = newUser();
    $workout = createWorkout($me['token'], 'Historique '.uniqueSuffix(), isPublic: true);
    workoutSession($me['id'], $workout['id'], now()->subDays(10), 120); // trop ancienne
    workoutSession($me['id'], $workout['id'], now()->subDays(3), 40);
    workoutSession($me['id'], $workout['id'], now()->subDays(2), 50);
    $last = workoutSession($me['id'], $workout['id'], now()->subDay(), 60, [[SetType::Warmup, 10, '50'], [SetType::Normal, 10, '100'], [SetType::Drop, 5, '60']]);
    workoutSession($me['id'], $workout['id'], now()->subHour(), null); // en cours
    workoutSession($other['id'], $workout['id'], now()->subHours(5), 5); // un autre

    $detail = getWorkout($me['token'], $workout['id']);
    $forOther = getWorkout($other['token'], $workout['id']);

    expect([$detail['estimatedDurationSeconds'], $detail['estimationSource']])->toBe([3000, 'history']) // (40+50+60)/3 min
        ->and($detail['lastSession'])->toBe(['id' => $last->id, 'startedAt' => '2026-01-14T10:30:00+00:00', 'durationSeconds' => 3600, 'volumeKg' => 1300])
        ->and([$forOther['estimatedDurationSeconds'], $forOther['estimationSource']])->toBe([300, 'history'])
        ->and($forOther['lastSession']['volumeKg'])->toBe(0) // 0 sans série pesée
        ->and(listWorkouts($other['token'], 'scope=public&search='.rawurlencode($workout['name']))['items'][0]['estimatedDurationSeconds'])->toBe(300);
});

// Ajouté : volume décimal de la dernière séance, sorti en nombre JSON.
it('gives the last session a decimal volume as a JSON number', function () {
    $me = newUser();
    $workout = createWorkout($me['token'], 'Décimal '.uniqueSuffix());
    workoutSession($me['id'], $workout['id'], now()->subDay(), 45, [[SetType::Normal, 3, '82.5'], [SetType::Failure, 1, '0.125']]);

    $response = api('GET', "/workouts/{$workout['id']}", accessToken: $me['token'])->assertOk();

    expect($response->json('lastSession.volumeKg'))->toBe(247.625)
        ->and($response->getContent())->toContain('"volumeKg":247.625');
});

// Porté : Last_session_is_null_without_finished_session
it('gives no last session without a finished session', function () {
    $me = newUser();

    expect(createWorkout($me['token'], 'Jamais fait '.uniqueSuffix())['lastSession'])->toBeNull();
});

// Porté : Fork_of_a_global_workout_is_a_private_copy_with_origin
it('forks a global workout into a private copy with its origin', function () {
    $me = newUser();
    $source = getWorkout($me['token'], ReferenceData::WORKOUT_CHEST_TRICEPS);

    $response = api('POST', "/workouts/{$source['id']}/fork", accessToken: $me['token'])->assertCreated();
    $copy = $response->json();

    $targets = fn (array $workout): array => array_map(fn (array $line): array => [$line['exercise']['id'], $line['targetSets'], $line['targetReps'], $line['restTimeSeconds']], $workout['exercises']);
    expect($copy['id'])->not->toBe($source['id'])
        ->and($response->headers->get('Location'))->toBe("/workouts/{$copy['id']}")
        ->and($copy['name'])->toBe($source['name'])
        ->and([$copy['isPublic'], $copy['isGlobal'], $copy['isMine']])->toBe([false, false, true])
        ->and($copy['createdBy']['id'])->toBe($me['id'])
        ->and($copy['forkedFrom'])->toBe(['id' => $source['id'], 'name' => $source['name']])
        ->and($targets($copy))->toBe($targets($source))
        ->and(array_column($copy['tags'], 'id'))->toBe(array_column($source['tags'], 'id'));
});

// Porté : Fork_of_a_public_workout_drops_hidden_tags_and_deleted_exercises
it('drops hidden tags and deleted exercises when forking a public workout', function () {
    $author = newUser();
    $me = newUser();
    $authorTag = createTag($author['token'], 'Perso auteur '.uniqueSuffix());
    $doomed = createExercise($author['token'], 'Supprimé '.uniqueSuffix(), isPublic: true);
    $source = createWorkout($author['token'], 'Public '.uniqueSuffix(), [line(ReferenceData::EXERCISE_SQUAT, 5, 5), line($doomed['id']), line(ReferenceData::EXERCISE_DEADLIFT, 3, 3)], isPublic: true, tagIds: [ReferenceData::TAG_QUADRICEPS, $authorTag['id']]);
    api('DELETE', "/exercises/{$doomed['id']}", accessToken: $author['token'])->assertNoContent();

    $copy = api('POST', "/workouts/{$source['id']}/fork", accessToken: $me['token'])->assertCreated()->json();

    expect(array_column($copy['tags'], 'id'))->toBe([ReferenceData::TAG_QUADRICEPS])
        ->and(array_column(array_column($copy['exercises'], 'exercise'), 'id'))->toBe([ReferenceData::EXERCISE_SQUAT, ReferenceData::EXERCISE_DEADLIFT])
        ->and(array_column($copy['exercises'], 'order'))->toBe([1, 2])
        ->and(array_column(getWorkout($me['token'], $source['id'])['tags'], 'id'))->not->toContain($authorTag['id']) // jamais visible
        ->and(Workout::query()->findOrFail($copy['id'])->tags()->pluck('tags.id')->all())->toBe([ReferenceData::TAG_QUADRICEPS]);
});

// Ajouté (règle sans test) : le jour prévu n'est pas copié ; fork de son propre programme.
it('does not copy the scheduled day and lets me fork my own workout', function () {
    $me = newUser();
    $source = createWorkout($me['token'], 'Mardi '.uniqueSuffix(), scheduledDay: 'Tuesday');

    $copy = api('POST', "/workouts/{$source['id']}/fork", accessToken: $me['token'])->assertCreated()->json();

    expect($source['scheduledDay'])->toBe('Tuesday')
        ->and($copy['scheduledDay'])->toBeNull()
        ->and($copy['forkedFrom'])->toBe(['id' => $source['id'], 'name' => $source['name']]);
});

// Ajouté (règle sans test) : fork d'un programme global contenant un exercice supprimé.
it('forks a global workout without its deleted exercise', function () {
    $me = newUser();
    $admin = newUser(admin: true);
    api('DELETE', '/exercises/'.ReferenceData::EXERCISE_BENCH_PRESS, accessToken: $admin['token'])->assertNoContent();
    $source = getWorkout($me['token'], ReferenceData::WORKOUT_CHEST_TRICEPS);

    $copy = api('POST', '/workouts/'.ReferenceData::WORKOUT_CHEST_TRICEPS.'/fork', accessToken: $me['token'])->assertCreated()->json();

    $kept = array_values(array_filter($source['exercises'], fn (array $line): bool => ! $line['exercise']['isDeleted']));
    expect(count($kept))->toBe(count($source['exercises']) - 1)
        ->and(array_column(array_column($copy['exercises'], 'exercise'), 'id'))->toBe(array_column(array_column($kept, 'exercise'), 'id'))
        ->and(array_column($copy['exercises'], 'order'))->toBe(range(1, count($kept)));
});

// Ajouté (règle sans test) : code workout_without_exercises.
it('refuses to fork a workout whose exercises are all deleted', function () {
    $me = newUser();
    $exercise = createExercise($me['token'], 'Seul '.uniqueSuffix());
    $workout = createWorkout($me['token'], 'Vide bientôt '.uniqueSuffix(), [line($exercise['id']), line($exercise['id'])]);
    api('DELETE', "/exercises/{$exercise['id']}", accessToken: $me['token'])->assertNoContent();

    $problem = assertProblem(api('POST', "/workouts/{$workout['id']}/fork", accessToken: $me['token']), 409, 'workout_without_exercises');

    expect($problem['detail'])->toBe('Tous les exercices de ce programme ont été supprimés : rien à copier.')
        ->and(Workout::query()->where('forked_from_workout_id', $workout['id'])->exists())->toBeFalse();
});

// Ajouté (règle sans test) : forkedFrom à null quand l'original devient invisible ou est supprimé.
it('hides forkedFrom once the origin is invisible or deleted', function () {
    $author = newUser();
    $me = newUser();
    $hidden = createWorkout($author['token'], 'Bientôt privé '.uniqueSuffix(), isPublic: true);
    $removed = createWorkout($author['token'], 'Bientôt supprimé '.uniqueSuffix(), isPublic: true);
    $fromHidden = api('POST', "/workouts/{$hidden['id']}/fork", accessToken: $me['token'])->assertCreated()->json();
    $fromRemoved = api('POST', "/workouts/{$removed['id']}/fork", accessToken: $me['token'])->assertCreated()->json();

    putWorkout($author['token'], $hidden['id'], $hidden['name'], defaultLines(), isPublic: false)->assertOk();
    api('DELETE', "/workouts/{$removed['id']}", accessToken: $author['token'])->assertNoContent();

    expect(getWorkout($me['token'], $fromHidden['id'])['forkedFrom'])->toBeNull()
        ->and(getWorkout($me['token'], $fromRemoved['id'])['forkedFrom'])->toBeNull()
        ->and(Workout::query()->findOrFail($fromHidden['id'])->forked_from_workout_id)->toBe($hidden['id']); // le lien reste en base
});

// Ajouté : likes idempotents ; unlike d'un programme devenu invisible (règle sans test) ; jamais sous 0.
it('likes idempotently and lets a like be removed from a workout that became invisible', function () {
    $owner = newUser();
    $fan = newUser();
    $workout = createWorkout($owner['token'], 'Aimé '.uniqueSuffix(), isPublic: true);
    $url = "/workouts/{$workout['id']}/like";

    api('PUT', $url, accessToken: $fan['token'])->assertNoContent();
    api('PUT', $url, accessToken: $fan['token'])->assertNoContent();
    expect([getWorkout($fan['token'], $workout['id'])['likesCount'], getWorkout($fan['token'], $workout['id'])['likedByMe']])->toBe([1, true]);

    putWorkout($owner['token'], $workout['id'], $workout['name'], defaultLines(), isPublic: false)->assertOk();
    api('DELETE', $url, accessToken: $fan['token'])->assertNoContent();
    assertProblem(api('DELETE', $url, accessToken: $fan['token']), 404, 'workout_not_found'); // sans like, invisible

    Workout::query()->whereKey($workout['id'])->toBase()->update(['likes_count' => 0]);
    api('PUT', $url, accessToken: $owner['token'])->assertNoContent();
    Workout::query()->whereKey($workout['id'])->toBase()->update(['likes_count' => 0]);
    api('DELETE', $url, accessToken: $owner['token'])->assertNoContent();
    expect(Workout::query()->findOrFail($workout['id'])->likes_count)->toBe(0);
});

// Ajouté : un programme qui contient un exercice supprimé compte et estime toutes ses lignes.
it('counts and estimates the lines of deleted exercises', function () {
    $me = newUser();
    $exercise = createExercise($me['token'], 'Supprimé '.uniqueSuffix());
    $workout = createWorkout($me['token'], 'Mixte '.uniqueSuffix(), [line($exercise['id'], 1, 1, 26), line(ReferenceData::EXERCISE_SQUAT, 1, 1, 26)]);
    Exercise::query()->whereKey($exercise['id'])->firstOrFail()->delete();

    $detail = getWorkout($me['token'], $workout['id']);

    expect($detail['exercisesCount'])->toBe(2)
        ->and($detail['estimatedDurationSeconds'])->toBe(60); // 30 s + 30 s
});
