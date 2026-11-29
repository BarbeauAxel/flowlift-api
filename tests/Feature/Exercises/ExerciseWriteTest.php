<?php

use App\Models\Exercise;
use App\Models\SessionExercise;
use App\Models\Set;
use App\Models\SetValue;
use App\Models\WorkoutSession;
use Database\Seeders\ReferenceData;
use Illuminate\Support\Str;

/*
| Création, modification et suppression des exercices (ExerciseWriteTests en C#).
*/

// Porté : Create_returns_201_with_location_and_details
it('returns 201 with the location and the details on creation', function () {
    $me = newUser();

    $response = postExercise($me['token'], '  Pompes lestées  ', [ReferenceData::TAG_CHEST], [ReferenceData::METRIC_WEIGHT], isPublic: true);

    $response->assertCreated();
    $created = $response->json();
    expect($response->headers->get('Location'))->toBe("/exercises/{$created['id']}")
        ->and(array_keys($created))->toBe(['id', 'label', 'difficulty', 'tags', 'metrics', 'imageUrl', 'likesCount', 'likedByMe', 'isGlobal', 'isPublic', 'isMine', 'pictures', 'createdBy'])
        ->and($created['label'])->toBe('Pompes lestées')
        ->and([$created['isMine'], $created['isPublic'], $created['isGlobal']])->toBe([true, true, false])
        ->and($created['createdBy'])->toBe(['id' => $me['id'], 'username' => $me['username']])
        ->and($created['pictures'])->toBe([])
        ->and(Str::isUuid($created['id'], 7))->toBeTrue();
});

// Porté : Bodyweight_exercise_can_have_no_metric
it('lets a bodyweight exercise have no metric', function () {
    $me = newUser();

    expect(createExercise($me['token'], 'Tractions '.uniqueSuffix(), metricIds: [])['metrics'])->toBe([]);

    // metricIds absent : aucune métrique non plus.
    $response = api('POST', '/exercises', ['label' => 'Dips', 'difficulty' => 3, 'tagIds' => [ReferenceData::TAG_TRICEPS], 'isPublic' => false], $me['token']);
    expect($response->assertCreated()->json('metrics'))->toBe([]);
});

// Porté : Invalid_body_returns_400 (3 cas)
it('returns 400 for an invalid body ({1})', function (string $json, string $field) {
    $me = newUser();

    $response = currentTest()->call('POST', '/exercises', [], [], [], [
        'HTTP_AUTHORIZATION' => 'Bearer '.$me['token'],
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
    ], $json);

    $problem = assertProblem($response, 400);
    expect($problem['errors'])->toHaveKey($field);
})->with([
    ['{"label":"X","difficulty":2,"tagIds":[],"isPublic":false}', 'tagIds'],
    ['{"label":"","difficulty":2,"tagIds":["00000000-0000-7000-8000-000400000001"],"isPublic":false}', 'label'],
    ['{"label":"X","difficulty":6,"tagIds":["00000000-0000-7000-8000-000400000001"],"isPublic":false}', 'difficulty'],
]);

// Ajouté : messages et bornes de la validation (128 caractères, 20 libellés, 10 métriques, types stricts).
it('validates every field of the creation', function () {
    $me = newUser();
    $ids = fn (string $category, int $count): array => array_map(fn (int $i): string => sprintf("00000000-0000-7000-8000-{$category}%08d", $i), range(1, $count));

    $problem = assertProblem(api('POST', '/exercises', [
        'label' => '   ',
        'difficulty' => '2',
        'tagIds' => $ids('0004', 21),
        'metricIds' => $ids('0003', 11),
        'isPublic' => 'oui',
    ], $me['token']), 400);
    $tooLong = assertProblem(postExercise($me['token'], str_repeat('a', 129)), 400);
    $missing = assertProblem(api('POST', '/exercises', ['isPublic' => false], $me['token']), 400);

    expect($problem['errors']['label'])->toBe(["Le nom de l'exercice est obligatoire."])
        ->and($problem['errors']['tagIds'])->toBe(['20 libellés au maximum.'])
        ->and($problem['errors']['metricIds'])->toBe(['10 métriques au maximum.'])
        ->and(array_keys($problem['errors']))->toContain('difficulty', 'isPublic')
        ->and($tooLong['errors']['label'])->toBe(["Le nom de l'exercice ne doit pas dépasser 128 caractères."])
        ->and($missing['errors']['tagIds'])->toBe(['Au moins un libellé est obligatoire.'])
        ->and(array_keys($missing['errors']))->toContain('label', 'difficulty');
    expect(createExercise($me['token'], '  '.str_repeat('b', 128).'  ')['label'])->toBe(str_repeat('b', 128)); // longueur sans les blancs
});

// Porté : Someone_elses_private_tag_returns_400
it('returns 400 for a private tag of someone else', function () {
    $me = newUser();
    $other = newUser();
    $otherTag = createTag($other['token'], 'Perso '.uniqueSuffix());

    $problem = assertProblem(postExercise($me['token'], 'Exercice', [$otherTag['id']]), 400, 'invalid_tags');

    expect($problem['detail'])->toBe('Libellé inconnu ou inaccessible.');
});

// Porté : Own_private_tag_is_accepted
it('accepts my own private tag', function () {
    $me = newUser();
    $tag = createTag($me['token'], 'Perso '.uniqueSuffix());

    $created = createExercise($me['token'], 'Avec perso '.uniqueSuffix(), [$tag['id'], $tag['id']]); // doublon ignoré

    expect(array_column($created['tags'], 'id'))->toBe([$tag['id']]);
});

// Porté : Unknown_metric_returns_400
it('returns 400 for an unknown metric', function () {
    $me = newUser();

    $problem = assertProblem(postExercise($me['token'], 'Exercice', metricIds: [(string) Str::uuid7()]), 400, 'invalid_metrics');

    expect($problem['detail'])->toBe('Métrique inconnue.');
});

// Porté : Global_exercise_requires_the_permission
it('requires the permission to create a global exercise', function () {
    $user = newUser();
    $admin = newUser(admin: true);

    $denied = assertProblem(postExercise($user['token'], 'Global '.uniqueSuffix(), isGlobal: true), 403, 'global_forbidden');
    $created = createExercise($admin['token'], 'Global '.uniqueSuffix(), isGlobal: true);

    expect($denied['detail'])->toBe('Seul un administrateur peut ajouter un exercice au catalogue officiel.')
        ->and($created['isGlobal'])->toBeTrue()
        ->and($created['isPublic'])->toBeTrue() // global ⇒ public
        ->and($created['createdBy'])->toBeNull()
        ->and($created['isMine'])->toBeFalse()
        ->and(Exercise::query()->findOrFail($created['id'])->created_by_user_id)->toBeNull();
});

// Ajouté (règle sans test) : un exercice global n'accepte que des libellés globaux (création et PATCH).
it('accepts only global tags on a global exercise', function () {
    $admin = newUser(admin: true);
    $personal = createTag($admin['token'], 'Perso admin '.uniqueSuffix());

    $onCreate = assertProblem(postExercise($admin['token'], 'Global '.uniqueSuffix(), [ReferenceData::TAG_CHEST, $personal['id']], isGlobal: true), 400, 'invalid_tags');
    $global = createExercise($admin['token'], 'Global '.uniqueSuffix(), isGlobal: true);
    $onPatch = assertProblem(api('PATCH', "/exercises/{$global['id']}", ['tagIds' => [$personal['id']]], $admin['token']), 400, 'invalid_tags');

    expect($onCreate['detail'])->toBe("Un contenu global n'utilise que des libellés globaux.")
        ->and($onPatch['detail'])->toBe("Un contenu global n'utilise que des libellés globaux.")
        ->and(createExercise($admin['token'], 'Perso '.uniqueSuffix(), [$personal['id']])['tags'][0]['id'])->toBe($personal['id']); // permis sur un exercice personnel
});

// Porté : Patch_changes_only_provided_fields
it('changes only the provided fields', function () {
    $me = newUser();
    $created = createExercise($me['token'], 'Avant '.uniqueSuffix(), [ReferenceData::TAG_CHEST]);

    $updated = api('PATCH', "/exercises/{$created['id']}", ['difficulty' => 5, 'label' => null, 'tagIds' => [ReferenceData::TAG_BICEPS, ReferenceData::TAG_BACK]], $me['token'])
        ->assertOk()->json();

    expect($updated['label'])->toBe($created['label'])
        ->and($updated['difficulty'])->toBe(5)
        ->and(array_column($updated['tags'], 'id'))->toBe([ReferenceData::TAG_BICEPS, ReferenceData::TAG_BACK]) // Biceps, Dos
        ->and($updated['metrics'])->toBe($created['metrics'])
        ->and($updated['isPublic'])->toBe($created['isPublic']);
});

// Ajouté : validation du PATCH (tagIds vide, label blanc, difficulté hors bornes, métrique inconnue).
it('validates the provided fields of a patch', function () {
    $me = newUser();
    $created = createExercise($me['token'], 'Patch '.uniqueSuffix());
    $url = "/exercises/{$created['id']}";

    $problem = assertProblem(api('PATCH', $url, ['tagIds' => [], 'label' => ' ', 'difficulty' => 0], $me['token']), 400);
    assertProblem(api('PATCH', $url, ['metricIds' => [(string) Str::uuid7()]], $me['token']), 400, 'invalid_metrics');

    expect($problem['errors']['tagIds'])->toBe(['Entre 1 et 20 libellés.'])
        ->and($problem['errors']['label'])->toBe(["Le nom de l'exercice est obligatoire."])
        ->and(array_keys($problem['errors']))->toContain('difficulty');
});

// Ajouté (règle sans test) : updated_at est mis à jour quand seuls les libellés ou les métriques changent.
it('updates updatedAt when only the tags or the metrics change', function (array $patch) {
    $me = newUser();
    $created = createExercise($me['token'], 'Horodaté '.uniqueSuffix());
    $this->travel(10)->minutes(); // jeton d'accès valable 15 min

    api('PATCH', "/exercises/{$created['id']}", $patch, $me['token'])->assertOk();

    $exercise = Exercise::query()->findOrFail($created['id']);
    expect($exercise->updated_at->toIso8601String())->toBe(now()->toIso8601String())
        ->and($exercise->created_at->toIso8601String())->toBe(now()->subMinutes(10)->toIso8601String());
})->with([
    'libellés' => [['tagIds' => [ReferenceData::TAG_BACK]]],
    'métriques' => [['metricIds' => [ReferenceData::METRIC_DURATION]]],
]);

/** Séance de $userId avec une série de l'exercice où la métrique Poids est renseignée. */
function sessionWithWeight(string $userId, string $exerciseId): void
{
    $session = WorkoutSession::factory()->create(['user_id' => $userId, 'started_at' => now()->subHour()]);
    $line = SessionExercise::factory()->create(['workout_session_id' => $session->id, 'exercise_id' => $exerciseId]);
    $set = Set::factory()->create(['session_exercise_id' => $line->id, 'reps' => 8]);
    SetValue::factory()->create(['set_id' => $set->id, 'metric_id' => ReferenceData::METRIC_WEIGHT, 'value' => '60']);
}

// Porté : Removing_a_metric_already_used_in_sets_returns_409
it('returns 409 when removing a metric already used in sets', function () {
    $me = newUser();
    $exercise = createExercise($me['token'], 'Utilisé '.uniqueSuffix(), metricIds: [ReferenceData::METRIC_WEIGHT]);
    sessionWithWeight($me['id'], $exercise['id']);

    $removal = assertProblem(api('PATCH', "/exercises/{$exercise['id']}", ['metricIds' => []], $me['token']), 409, 'metric_in_use');
    $addition = api('PATCH', "/exercises/{$exercise['id']}", ['metricIds' => [ReferenceData::METRIC_WEIGHT, ReferenceData::METRIC_DURATION]], $me['token']);

    expect($removal['detail'])->toBe('Cette métrique est déjà renseignée dans des séries : elle ne peut pas être retirée.')
        ->and(array_column($addition->assertOk()->json('metrics'), 'key'))->toBe(['duration', 'weight']); // triées par clé
});

// Ajouté : retirer une métrique jamais renseignée est permis, même si une autre l'est.
it('allows removing a metric that no set uses', function () {
    $me = newUser();
    $exercise = createExercise($me['token'], 'Deux métriques '.uniqueSuffix(), metricIds: [ReferenceData::METRIC_WEIGHT, ReferenceData::METRIC_DURATION]);
    sessionWithWeight($me['id'], $exercise['id']);

    $response = api('PATCH', "/exercises/{$exercise['id']}", ['metricIds' => [ReferenceData::METRIC_WEIGHT]], $me['token']);

    expect(array_column($response->assertOk()->json('metrics'), 'key'))->toBe(['weight']);
});

// Porté : Deleted_exercise_is_still_loaded_by_sessions_that_use_it
it('still loads a deleted exercise from the sessions that use it', function () {
    $me = newUser();
    $exercise = createExercise($me['token'], 'Historique '.uniqueSuffix());
    $session = WorkoutSession::factory()->create(['user_id' => $me['id'], 'started_at' => now()->subHour()]);
    SessionExercise::factory()->create(['workout_session_id' => $session->id, 'exercise_id' => $exercise['id']]);

    api('DELETE', "/exercises/{$exercise['id']}", accessToken: $me['token'])->assertNoContent();

    $line = SessionExercise::query()->with('exercise')->where('workout_session_id', $session->id)->sole();
    expect($line->exercise->deleted_at)->not->toBeNull();
});
