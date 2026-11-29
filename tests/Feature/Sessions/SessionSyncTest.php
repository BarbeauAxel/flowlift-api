<?php

use App\Actions\Sessions\SyncSession;
use App\Http\Requests\Sessions\SyncSessionRequest;
use App\Models\Exercise;
use App\Models\SessionExercise;
use App\Models\Set;
use App\Models\User;
use App\Models\Workout;
use App\Models\WorkoutSession;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceData;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/*
| PUT /sessions/{id} : synchronisation d'une séance saisie hors ligne (SessionSyncTests en C#).
*/

function sessionStart(): CarbonImmutable
{
    return now()->subHours(2);
}

/** Photographie de la séance et de ses lignes, horodatages compris (SnapshotAsync en C#). */
function sessionSnapshot(string $id): array
{
    $rows = [];
    foreach (DB::table('workout_sessions')->where('id', $id)->get() as $s) {
        $tags = DB::table('workout_session_tags')->where('workout_session_id', $id)->orderBy('tag_id')->pluck('tag_id')->implode(',');
        $rows[] = "session|{$s->name}|{$s->started_at}|{$s->ended_at}|{$s->feedback}|{$s->updated_at}|{$tags}";
    }
    foreach (DB::table('session_exercises')->where('workout_session_id', $id)->get() as $l) {
        $tags = DB::table('session_exercise_tags')->where('session_exercise_id', $l->id)->orderBy('tag_id')->pluck('tag_id')->implode(',');
        $rows[] = "line|{$l->id}|{$l->order}|{$l->exercise_id}|{$l->updated_at}|{$tags}";
    }
    foreach (DB::table('sets')->join('session_exercises', 'session_exercises.id', '=', 'sets.session_exercise_id')
        ->where('session_exercises.workout_session_id', $id)->get(['sets.*']) as $s) {
        $values = DB::table('set_values')->where('set_id', $s->id)->orderBy('metric_id')->pluck('value')->implode(',');
        $rows[] = "set|{$s->id}|{$s->session_exercise_id}|{$s->order}|{$s->type}|{$s->reps}|{$s->updated_at}|{$values}";
    }
    sort($rows);

    return $rows;
}

// Porté : Create_returns_201_with_the_full_session
it('returns 201 with the full session on creation', function () {
    $me = newUser();
    $id = newId();
    [$bench, $plank, $s1, $s2, $s3] = [newId(), newId(), newId(), newId(), newId()];

    $response = putSession($me['token'], $id, sessionBody(sessionStart(), sessionStart()->addMinutes(75), [
        sessionLine($bench, ReferenceData::EXERCISE_BENCH_PRESS, [sessionSet($s1, 10, [kg(40)], 'Warmup'), sessionSet($s2, 8, [kg(90)])]),
        sessionLine($plank, ReferenceData::EXERCISE_PLANK, [sessionSet($s3, null, [metricValue(ReferenceData::METRIC_DURATION, 60)])]),
    ], feedback: '  Bonne séance  '));

    $response->assertCreated();
    $session = $response->json();
    expect($response->headers->get('Location'))->toBe("/sessions/{$id}")
        ->and(array_keys($session))->toBe(['id', 'name', 'workoutId', 'startedAt', 'endedAt', 'durationSeconds', 'feedback', 'score', 'tags', 'photoUrl', 'volumeKg', 'exercises'])
        ->and([$session['id'], $session['name'], $session['workoutId']])->toBe([$id, 'Séance libre', null])
        ->and([$session['durationSeconds'], $session['feedback'], $session['score']])->toBe([4500, 'Bonne séance', null])
        ->and(array_column($session['exercises'], 'id'))->toBe([$bench, $plank])
        ->and(array_column($session['exercises'], 'order'))->toBe([1, 2])
        ->and(array_keys($session['exercises'][0]))->toBe(['id', 'order', 'exercise', 'feedback', 'tags', 'volumeKg', 'sets'])
        ->and(array_keys($session['exercises'][0]['exercise']))->toBe(['id', 'label', 'imageUrl', 'metrics', 'isDeleted'])
        ->and(array_column($session['exercises'][0]['sets'], 'id'))->toBe([$s1, $s2])
        ->and($session['exercises'][0]['sets'][0])->toBe(['id' => $s1, 'order' => 1, 'type' => 'Warmup', 'reps' => 10, 'values' => [kg(40)]])
        ->and($session['exercises'][0]['volumeKg'])->toBe(720) // 8 × 90, échauffement exclu
        ->and($session['exercises'][1]['volumeKg'])->toBe(0)
        ->and($session['volumeKg'])->toBe(720)
        ->and($session['exercises'][1]['sets'][0]['values'][0]['value'])->toBe(60)
        ->and(array_column($session['exercises'][1]['exercise']['metrics'], 'key'))->toBe(['duration'])
        ->and($session['startedAt'])->toBe('2026-01-15T08:30:00+00:00');
});

// Porté : Resending_the_same_body_writes_nothing
it('writes nothing when the same body is sent again', function () {
    $me = newUser();
    $tag = createTag($me['token'], 'Perso '.uniqueSuffix());
    $id = newId();
    $body = sessionBody(sessionStart(), sessionStart()->addHour(), [
        sessionLine(newId(), ReferenceData::EXERCISE_BENCH_PRESS, [sessionSet(newId(), 10, [kg(80.5)]), sessionSet(newId(), 6, [kg(60)], 'Drop')], [$tag['id']]),
        sessionLine(newId(), ReferenceData::EXERCISE_PULL_UP, [sessionSet(newId(), 12)]),
    ], tagIds: [ReferenceData::TAG_BACK, $tag['id']], feedback: 'RAS');
    syncSession($me['token'], $body, $id);
    $before = sessionSnapshot($id);

    $this->travel(10)->minutes(); // une réécriture changerait updated_at (jeton encore valide)
    $response = null;
    $writes = writeQueries(function () use ($me, $id, $body, &$response): void {
        $response = putSession($me['token'], $id, $body);
    });

    /** @var TestResponse $response */
    $response->assertOk();
    expect(array_filter($writes, fn (string $sql): bool => ! str_contains($sql, 'personal_access_tokens')))->toBe([]) // seul Sanctum note l'usage du jeton
        ->and(sessionSnapshot($id))->toBe($before);

    // La synchronisation elle-même, sans l'authentification : strictement aucune écriture, seulement des lectures.
    $request = SyncSessionRequest::create("/sessions/{$id}", 'PUT', server: ['CONTENT_TYPE' => 'application/json'], content: (string) json_encode($body));
    $request->setContainer(app())->setRedirector(app('redirect'))->validateResolved();
    $user = User::query()->findOrFail($me['id']);
    $created = null;
    $actionWrites = writeQueries(function () use ($user, $id, $request, &$created): void {
        $created = app(SyncSession::class)->handle($user, $id, $request->syncData());
    });
    $reads = countQueries(fn () => app(SyncSession::class)->handle($user, $id, $request->syncData()));
    expect($created)->toBeFalse()
        ->and($actionWrites)->toBe([])
        ->and($reads)->toBeGreaterThan(0) // des lectures seulement
        ->and(sessionSnapshot($id))->toBe($before);
});

// Ajouté : 80.000 et 80 sont égaux, une date à un autre décalage aussi : toujours aucune écriture.
it('treats equal values and equal instants as unchanged', function () {
    $me = newUser();
    $id = newId();
    $line = newId();
    $set = newId();
    $start = CarbonImmutable::parse('2026-01-15T08:30:00Z');
    syncSession($me['token'], sessionBody($start, $start->addHour(), [sessionLine($line, ReferenceData::EXERCISE_SQUAT, [sessionSet($set, 5, [kg(80)])])]), $id);
    $before = sessionSnapshot($id);
    $this->travel(5)->minutes();

    $same = sessionBody($start->setTimezone('Europe/Paris'), $start->addHour()->setTimezone('America/New_York'), [sessionLine($line, ReferenceData::EXERCISE_SQUAT, [sessionSet($set, 5, [kg(80.0)])])]);
    $writes = writeQueries(fn () => putSession($me['token'], $id, $same)->assertOk());

    expect(array_filter($writes, fn (string $sql): bool => ! str_contains($sql, 'personal_access_tokens')))->toBe([])
        ->and(sessionSnapshot($id))->toBe($before);
});

// Porté : Replace_adds_removes_reorders_and_moves_lines_and_sets
it('adds, removes, reorders and moves lines and sets on replace', function () {
    $me = newUser();
    $id = newId();
    [$bench, $squat, $deadlift] = [newId(), newId(), newId()];
    [$b1, $b2, $s1, $s2] = [newId(), newId(), newId(), newId()];
    syncSession($me['token'], sessionBody(sessionStart(), null, [
        sessionLine($bench, ReferenceData::EXERCISE_BENCH_PRESS, [sessionSet($b1, 10, [kg(80)]), sessionSet($b2, 8, [kg(85)])]),
        sessionLine($squat, ReferenceData::EXERCISE_SQUAT, [sessionSet($s1, 5, [kg(120)]), sessionSet($s2, 5, [kg(120)])]),
    ]), $id);

    // Squat devient premier, sa 2e série disparaît, b2 passe sur le squat, le bench disparaît, soulevé de terre ajouté.
    $newSet = newId();
    $replaced = putSession($me['token'], $id, sessionBody(sessionStart(), sessionStart()->addMinutes(50), [
        sessionLine($squat, ReferenceData::EXERCISE_SQUAT, [sessionSet($b2, 5, [kg(130)]), sessionSet($s1, 5, [kg(125)])]),
        sessionLine($deadlift, ReferenceData::EXERCISE_DEADLIFT, [sessionSet($newSet, 3, [kg(180)])]),
    ]))->assertOk()->json();

    expect(array_column($replaced['exercises'], 'id'))->toBe([$squat, $deadlift])
        ->and(array_column($replaced['exercises'][0]['sets'], 'id'))->toBe([$b2, $s1])
        ->and(array_column($replaced['exercises'][0]['sets'], 'order'))->toBe([1, 2])
        ->and($replaced['exercises'][0]['sets'][0]['values'][0]['value'])->toBe(130)
        ->and(array_column($replaced['exercises'][1]['sets'], 'id'))->toBe([$newSet])
        ->and($replaced['volumeKg'])->toBe(650 + 625 + 540)
        ->and(SessionExercise::query()->whereKey($bench)->exists())->toBeFalse()
        ->and(Set::query()->whereIn('id', [$b1, $s2])->exists())->toBeFalse()
        ->and(Set::query()->whereHas('sessionExercise', fn ($line) => $line->where('workout_session_id', $id))->count())->toBe(3);
});

// Ajouté : les valeurs sont synchronisées par métrique (ajout, modification, suppression), les libellés aussi, et
// updated_at de la séance change même si seules les lignes changent.
it('syncs values by metric and tags, and updates updatedAt when only children change', function () {
    $me = newUser();
    $tag = createTag($me['token'], 'Ligne '.uniqueSuffix());
    $id = newId();
    $line = newId();
    $set = newId();
    $start = sessionStart();
    $exercise = createExercise($me['token'], 'Deux métriques '.uniqueSuffix(), metricIds: [ReferenceData::METRIC_WEIGHT, ReferenceData::METRIC_DURATION]);
    syncSession($me['token'], sessionBody($start, null, [sessionLine($line, $exercise['id'], [sessionSet($set, 5, [kg(50)])], [$tag['id']])], tagIds: [ReferenceData::TAG_CHEST]), $id);
    $this->travel(5)->minutes();

    $updated = putSession($me['token'], $id, sessionBody($start, null, [
        sessionLine($line, $exercise['id'], [sessionSet($set, 5, [metricValue(ReferenceData::METRIC_DURATION, 30)])]),
    ], tagIds: [ReferenceData::TAG_BACK]))->assertOk()->json();

    expect($updated['exercises'][0]['sets'][0]['values'])->toBe([metricValue(ReferenceData::METRIC_DURATION, 30)])
        ->and($updated['exercises'][0]['tags'])->toBe([])
        ->and(array_column($updated['tags'], 'id'))->toBe([ReferenceData::TAG_BACK])
        ->and(WorkoutSession::query()->findOrFail($id)->updated_at->toIso8601String())->toBe(now()->toIso8601String())
        ->and(SessionExercise::query()->findOrFail($line)->updated_at->toIso8601String())->toBe(now()->subMinutes(5)->toIso8601String()); // ligne inchangée
});

// Ajouté : une série déplacée vers une NOUVELLE ligne, et dont l'ancienne ligne est supprimée dans le même envoi.
it('moves a set to a new line while its old line is removed', function () {
    $me = newUser();
    $id = newId();
    [$old, $new, $set] = [newId(), newId(), newId()];
    syncSession($me['token'], sessionBody(sessionStart(), null, [sessionLine($old, ReferenceData::EXERCISE_SQUAT, [sessionSet($set, 5, [kg(100)])])]), $id);

    $moved = putSession($me['token'], $id, sessionBody(sessionStart(), null, [sessionLine($new, ReferenceData::EXERCISE_LEG_PRESS, [sessionSet($set, 8, [kg(150)])])]))->assertOk()->json();

    expect(array_column($moved['exercises'], 'id'))->toBe([$new])
        ->and($moved['exercises'][0]['sets'][0]['id'])->toBe($set)
        ->and(Set::query()->findOrFail($set)->session_exercise_id)->toBe($new)
        ->and(SessionExercise::query()->whereKey($old)->exists())->toBeFalse();
});

// Porté : Session_of_another_user_is_404
it('answers 404 for the session of another user', function () {
    $owner = newUser();
    $stranger = newUser();
    $id = newId();
    syncSession($owner['token'], benchSession(sessionStart()), $id);

    $problem = assertProblem(putSession($stranger['token'], $id, benchSession(sessionStart())), 404, 'session_not_found');
    assertProblem(api('GET', "/sessions/{$id}", accessToken: $stranger['token']), 404, 'session_not_found');
    assertProblem(api('DELETE', "/sessions/{$id}", accessToken: $stranger['token']), 404, 'session_not_found');
    assertProblem(api('DELETE', "/sessions/{$id}/photo", accessToken: $stranger['token']), 404, 'session_not_found');

    expect($problem['detail'])->toBe('Séance introuvable.')
        ->and(WorkoutSession::query()->findOrFail($id)->user_id)->toBe($owner['id']);
});

// Porté : Line_or_set_id_used_by_another_session_returns_409
it('returns 409 for a line or set id used by another session', function () {
    $me = newUser();
    $other = newUser();
    [$lineId, $setId] = [newId(), newId()];
    syncSession($other['token'], sessionBody(sessionStart(), null, [sessionLine($lineId, ReferenceData::EXERCISE_BENCH_PRESS, [sessionSet($setId, 5, [kg(50)])])]));

    $sameLine = assertProblem(putSession($me['token'], newId(), sessionBody(sessionStart(), null, [sessionLine($lineId, ReferenceData::EXERCISE_BENCH_PRESS)])), 409, 'id_conflict');
    assertProblem(putSession($me['token'], newId(), sessionBody(sessionStart(), null, [sessionLine(newId(), ReferenceData::EXERCISE_BENCH_PRESS, [sessionSet($setId, 5, [kg(50)])])])), 409, 'id_conflict');

    expect($sameLine['detail'])->toBe("Un identifiant d'exercice de séance ou de série est déjà utilisé ailleurs.");
});

// Ajouté (règle sans test) : Id en double dans une même requête (ligne/ligne, série/série, ligne/série).
it('refuses the same id twice in one request', function (string $case) {
    $me = newUser();
    $shared = newId();
    $lines = match ($case) {
        'deux lignes' => [sessionLine($shared, ReferenceData::EXERCISE_SQUAT), sessionLine($shared, ReferenceData::EXERCISE_DEADLIFT)],
        'deux séries' => [sessionLine(newId(), ReferenceData::EXERCISE_SQUAT, [sessionSet($shared, 5)]), sessionLine(newId(), ReferenceData::EXERCISE_DEADLIFT, [sessionSet(strtoupper($shared), 5)])],
        default => [sessionLine($shared, ReferenceData::EXERCISE_SQUAT, [sessionSet($shared, 5)])],
    };

    $problem = assertProblem(putSession($me['token'], newId(), sessionBody(sessionStart(), null, $lines)), 400);

    expect($problem['errors']['exercises'])->toBe(['Chaque exercice de séance et chaque série doit avoir un id distinct.']);
})->with(['deux lignes', 'deux séries', 'ligne et série']);

// Porté : Session_in_progress_then_finished_with_workout_name_by_default
it('takes a session in progress then finished, named after its workout by default', function () {
    $me = newUser();
    $workout = createWorkout($me['token'], 'Push '.uniqueSuffix());
    $id = newId();
    $lines = [sessionLine(newId(), ReferenceData::EXERCISE_BENCH_PRESS, [sessionSet(newId(), 10, [kg(70)])])];

    $inProgress = syncSession($me['token'], sessionBody(sessionStart(), null, $lines, workoutId: $workout['id']), $id);
    expect([$inProgress['name'], $inProgress['workoutId'], $inProgress['durationSeconds']])->toBe([$workout['name'], $workout['id'], null])
        ->and(array_column(listSessions($me['token'], 'status=inProgress')['items'], 'id'))->toContain($id)
        ->and(array_column(listSessions($me['token'])['items'], 'id'))->not->toContain($id);

    $finished = putSession($me['token'], $id, sessionBody(sessionStart(), sessionStart()->addMinutes(45), $lines, workoutId: $workout['id']))->assertOk()->json();
    expect($finished['durationSeconds'])->toBe(2700)
        ->and(array_column(listSessions($me['token'])['items'], 'id'))->toContain($id);
});

// Ajouté (règle sans test) : nom fourni sans les blancs, feedback blanc ramené à null, type Normal par défaut.
it('trims the name, turns a blank feedback into null and defaults the set type to Normal', function () {
    $me = newUser();
    $set = newId();

    $session = syncSession($me['token'], [
        'name' => '  Jambes du jeudi  ', 'feedback' => "   \t ", 'startedAt' => sessionStart()->toIso8601String(),
        'exercises' => [['id' => newId(), 'exerciseId' => ReferenceData::EXERCISE_SQUAT, 'feedback' => '  ', 'sets' => [['id' => $set, 'reps' => 5]]]],
    ]);

    expect($session['name'])->toBe('Jambes du jeudi')
        ->and($session['feedback'])->toBeNull()
        ->and($session['exercises'][0]['feedback'])->toBeNull()
        ->and($session['exercises'][0]['sets'][0])->toBe(['id' => $set, 'order' => 1, 'type' => 'Normal', 'reps' => 5, 'values' => []])
        ->and(syncSession($me['token'], ['startedAt' => sessionStart()->toIso8601String()])['exercises'])->toBe([]); // exercises absent
});

// Porté : Offset_dates_are_stored_in_utc_and_score_is_ignored
it('stores offset dates in UTC and ignores the score', function () {
    $me = newUser();
    $id = newId();

    $session = putSession($me['token'], $id, [
        'startedAt' => '2026-01-14T18:00:00+01:00', 'endedAt' => '2026-01-14T19:10:00+01:00', 'score' => 99.5, 'exercises' => [],
    ])->assertCreated()->json();

    $stored = DB::table('workout_sessions')->where('id', $id)->first();
    expect($session['startedAt'])->toBe('2026-01-14T17:00:00+00:00')
        ->and($session['score'])->toBeNull()
        ->and(CarbonImmutable::parse($stored->ended_at)->toIso8601String())->toBe('2026-01-14T18:10:00+00:00') // 19 h 10 à Paris
        ->and($stored->ended_at)->toEndWith('+00')
        ->and($stored->score)->toBeNull();
});

// Porté : Value_with_a_metric_the_exercise_does_not_measure_returns_400
it('returns 400 for a value whose metric the exercise does not measure', function () {
    $me = newUser();
    $line = newId();

    $problem = assertProblem(putSession($me['token'], newId(), sessionBody(sessionStart(), null, [sessionLine($line, ReferenceData::EXERCISE_PLANK, [sessionSet(newId(), null, [kg(20)])])])), 400, 'invalid_metric');

    expect($problem['detail'])->toBe("Cette métrique n'est pas mesurée par cet exercice.")
        ->and([$problem['sessionExerciseId'], $problem['metricId']])->toBe([$line, ReferenceData::METRIC_WEIGHT]);
});

// Porté : Value_out_of_bounds_returns_400 (3 cas)
it('returns 400 for a value out of bounds ({0}, {1})', function (string $metric, int|float $value, string $detail) {
    $me = newUser();
    [$exerciseId, $metricId] = $metric === 'weight'
        ? [ReferenceData::EXERCISE_BENCH_PRESS, ReferenceData::METRIC_WEIGHT]
        : [ReferenceData::EXERCISE_PLANK, ReferenceData::METRIC_DURATION];
    $line = newId();

    $problem = assertProblem(putSession($me['token'], newId(), sessionBody(sessionStart(), null, [sessionLine($line, $exerciseId, [sessionSet(newId(), 1, [metricValue($metricId, $value)])])])), 400, 'value_out_of_range');

    expect($problem['detail'])->toBe($detail)
        ->and([$problem['sessionExerciseId'], $problem['metricId']])->toBe([$line, $metricId]);
})->with([
    ['weight', 1000.5, 'Valeur hors bornes pour « weight » : de 0 à 1000.'],
    ['weight', -1, 'Valeur hors bornes pour « weight » : de 0 à 1000.'],
    ['duration', 86401, 'Valeur hors bornes pour « duration » : de 0 à 86400.'],
]);

// Ajouté : bornes incluses ; distance et toute autre métrique de 0 à 1 000 000.
it('accepts the bounds themselves and limits other metrics to one million', function () {
    $me = newUser();
    $run = ReferenceData::EXERCISE_TREADMILL_RUN;
    $metrics = Exercise::query()->findOrFail($run)->metrics()->pluck('metrics.id')->all();
    expect($metrics)->toContain(ReferenceData::METRIC_DISTANCE);

    syncSession($me['token'], sessionBody(sessionStart(), null, [
        sessionLine(newId(), ReferenceData::EXERCISE_BENCH_PRESS, [sessionSet(newId(), 1, [kg(1000)]), sessionSet(newId(), 1, [kg(0)])]),
        sessionLine(newId(), $run, [sessionSet(newId(), null, [metricValue(ReferenceData::METRIC_DISTANCE, 1_000_000)])]),
    ]));
    $problem = assertProblem(putSession($me['token'], newId(), sessionBody(sessionStart(), null, [sessionLine(newId(), $run, [sessionSet(newId(), null, [metricValue(ReferenceData::METRIC_DISTANCE, 1_000_000.5)])])])), 400, 'value_out_of_range');

    expect($problem['detail'])->toBe('Valeur hors bornes pour « distance » : de 0 à 1000000.');
});

// Porté : Invalid_dates_reps_and_duplicate_metrics_return_400
it('returns 400 for invalid dates, reps and duplicate metrics', function (string $case, string $field) {
    $me = newUser();
    $now = now();
    $bench = fn (array $sets = []): array => sessionLine(newId(), ReferenceData::EXERCISE_BENCH_PRESS, $sets);
    $body = match ($case) {
        'début dans le futur' => sessionBody($now->addHour(), null, []),
        'fin avant le début' => sessionBody(sessionStart(), sessionStart()->subMinute(), []),
        'plus de 24 h' => sessionBody($now->subHours(30), $now->subHours(5), []),
        'reps hors bornes' => sessionBody(sessionStart(), null, [$bench([sessionSet(newId(), 1001, [kg(10)])])]),
        'deux valeurs pour une métrique' => sessionBody(sessionStart(), null, [$bench([sessionSet(newId(), 5, [kg(10), kg(20)])])]),
        default => sessionBody(sessionStart(), null, array_map(fn (): array => $bench(), range(1, 51))),
    };

    $problem = assertProblem(putSession($me['token'], newId(), $body), 400);

    expect(array_keys($problem['errors']))->toBe([$field]);
})->with([
    ['début dans le futur', 'startedAt'],
    ['fin avant le début', 'endedAt'],
    ['plus de 24 h', 'endedAt'],
    ['reps hors bornes', 'exercises[0].sets[0].reps'],
    ['deux valeurs pour une métrique', 'exercises[0].sets[0].values'],
    ['plus de 50 exercices', 'exercises'],
]);

// Ajouté (règles sans test) : endedAt dans le futur, 50 séries, 10 valeurs, 3 décimales, bornes des textes et
// des libellés, tolérance de 5 minutes et durée de 24 h incluses.
it('validates the other bounds of a session', function (string $case, string $field, string $message) {
    $me = newUser();
    $now = now();
    $line = fn (array $sets = [], ?array $tagIds = null): array => sessionLine(newId(), ReferenceData::EXERCISE_BENCH_PRESS, $sets, $tagIds);
    $body = match ($case) {
        'fin dans le futur' => sessionBody(sessionStart(), $now->addMinutes(6), []),
        '51 séries' => sessionBody(sessionStart(), null, [$line(array_map(fn (): array => sessionSet(newId(), 5), range(1, 51)))]),
        '11 valeurs' => sessionBody(sessionStart(), null, [$line([sessionSet(newId(), 5, array_map(fn (): array => metricValue(newId(), 1), range(1, 11)))])]),
        '4 décimales' => sessionBody(sessionStart(), null, [$line([sessionSet(newId(), 5, [kg(80.1234)])])]),
        'nom de 129 caractères' => sessionBody(sessionStart(), null, [], name: str_repeat('n', 129)),
        'feedback de 1001 caractères' => sessionBody(sessionStart(), null, [], feedback: str_repeat('f', 1001)),
        '21 libellés' => sessionBody(sessionStart(), null, [], tagIds: array_fill(0, 21, ReferenceData::TAG_CHEST)),
        default => sessionBody(sessionStart(), null, [$line([], array_fill(0, 21, ReferenceData::TAG_CHEST))]),
    };

    $problem = assertProblem(putSession($me['token'], newId(), $body), 400);

    expect($problem['errors'][$field] ?? null)->toBe([$message]);
})->with([
    ['fin dans le futur', 'endedAt', 'La fin de la séance ne peut pas être dans le futur.'],
    ['51 séries', 'exercises[0].sets', '50 séries au maximum par exercice.'],
    ['11 valeurs', 'exercises[0].sets[0].values', '10 valeurs au maximum par série.'],
    ['4 décimales', 'exercises[0].sets[0].values[0].value', "'Value' ne doit pas dépasser 10 chiffres au total, dont 3 décimales."],
    ['nom de 129 caractères', 'name', 'Le champ name ne doit pas dépasser 128 caractères.'],
    ['feedback de 1001 caractères', 'feedback', 'Le champ feedback ne doit pas dépasser 1000 caractères.'],
    ['21 libellés', 'tagIds', '20 libellés au maximum.'],
    ['21 libellés sur une ligne', 'exercises[0].tagIds', '20 libellés au maximum.'],
]);

it('accepts the limits themselves: 5 minutes ahead, 24 hours, 50 sets, 10 values and 3 decimals', function () {
    $me = newUser();
    $exercise = createExercise($me['token'], 'Dix métriques '.uniqueSuffix(), metricIds: [ReferenceData::METRIC_WEIGHT]);
    $session = syncSession($me['token'], sessionBody(now()->subDay()->addMinutes(5), now()->addMinutes(5), [
        sessionLine(newId(), ReferenceData::EXERCISE_BENCH_PRESS, array_map(fn (): array => sessionSet(newId(), 1, [kg(0.125)]), range(1, 50))),
        sessionLine(newId(), $exercise['id'], [sessionSet(newId(), 1, [kg(999.999)])]),
    ]));

    expect($session['durationSeconds'])->toBe(86_400)
        ->and($session['exercises'][0]['sets'])->toHaveCount(50)
        ->and($session['exercises'][0]['volumeKg'])->toBe(6.25)
        ->and($session['exercises'][1]['sets'][0]['values'][0]['value'])->toBe(999.999);
});

// Ajouté (écart volontaire avec la version C#, qui prenait 0) : chaque valeur doit avoir un value explicite.
it('requires an explicit value for every value of a set', function (array $value) {
    $me = newUser();
    $id = newId();

    $problem = assertProblem(putSession($me['token'], $id, sessionBody(sessionStart(), null, [sessionLine(newId(), ReferenceData::EXERCISE_BENCH_PRESS, [
        sessionSet(newId(), 5, [kg(60)]),
        ['id' => newId(), 'type' => 'Normal', 'reps' => 5, 'values' => [$value]],
    ])])), 400);

    expect(array_keys($problem['errors']))->toBe(['exercises[0].sets[1].values[0].value'])
        ->and(WorkoutSession::query()->whereKey($id)->exists())->toBeFalse();
})->with([
    'absente' => [['metricId' => ReferenceData::METRIC_WEIGHT]],
    'null' => [['metricId' => ReferenceData::METRIC_WEIGHT, 'value' => null]],
    'texte' => [['metricId' => ReferenceData::METRIC_WEIGHT, 'value' => '60']],
]);

// Porté : Deleted_exercise_is_refused_in_a_new_session_but_kept_in_an_existing_one
it('refuses a deleted exercise in a new session but keeps it in an existing one', function () {
    $me = newUser();
    $exercise = createExercise($me['token'], 'Bientôt supprimé '.uniqueSuffix());
    $id = newId();
    $lineId = newId();
    syncSession($me['token'], sessionBody(sessionStart(), null, [sessionLine($lineId, $exercise['id'], [sessionSet(newId(), 10, [kg(30)])])]), $id);
    api('DELETE', "/exercises/{$exercise['id']}", accessToken: $me['token'])->assertNoContent();

    $fresh = assertProblem(putSession($me['token'], newId(), sessionBody(sessionStart(), null, [sessionLine(newId(), $exercise['id'])])), 400, 'invalid_exercises');
    $corrected = putSession($me['token'], $id, sessionBody(sessionStart(), sessionStart()->addMinutes(30), [sessionLine($lineId, $exercise['id'], [sessionSet(newId(), 12, [kg(32.5)])])]))->assertOk()->json();

    expect($fresh['exerciseIds'])->toBe([$exercise['id']])
        ->and($fresh['detail'])->toBe('Exercice introuvable, supprimé ou inaccessible.')
        ->and($corrected['exercises'][0]['exercise']['isDeleted'])->toBeTrue()
        ->and($corrected['volumeKg'])->toBe(390);
});

// Ajouté (règle sans test) : exercice déjà dans la séance et rendu invisible (privé d'un autre) entre deux envois.
it('keeps an exercise of the session that became invisible since', function () {
    $author = newUser();
    $me = newUser();
    $exercise = createExercise($author['token'], 'Public puis privé '.uniqueSuffix(), isPublic: true);
    $id = newId();
    $line = newId();
    syncSession($me['token'], sessionBody(sessionStart(), null, [sessionLine($line, $exercise['id'])]), $id);
    Exercise::query()->whereKey($exercise['id'])->toBase()->update(['is_public' => false]); // données anciennes

    $kept = putSession($me['token'], $id, sessionBody(sessionStart(), sessionStart()->addMinutes(20), [sessionLine($line, $exercise['id'], [sessionSet(newId(), 8)])]))->assertOk()->json();
    $refused = assertProblem(putSession($me['token'], newId(), sessionBody(sessionStart(), null, [sessionLine(newId(), $exercise['id'])])), 400, 'invalid_exercises');

    expect($kept['exercises'][0]['exercise']['label'])->toBe($exercise['label'])
        ->and($refused['exerciseIds'])->toBe([$exercise['id']]);
});

// Porté : Tags_must_be_visible_and_deleted_workout_is_kept_only_if_already_set
it('requires visible tags and keeps a deleted workout only if it was already set', function () {
    $me = newUser();
    $other = newUser();
    $foreignTag = createTag($other['token'], 'Autre '.uniqueSuffix());
    $workout = createWorkout($me['token'], 'Programme '.uniqueSuffix());
    $id = newId();
    syncSession($me['token'], sessionBody(sessionStart(), null, [], workoutId: $workout['id']), $id);
    api('DELETE', "/workouts/{$workout['id']}", accessToken: $me['token'])->assertNoContent();

    assertProblem(putSession($me['token'], newId(), sessionBody(sessionStart(), null, [], tagIds: [$foreignTag['id']])), 400, 'invalid_tags');
    assertProblem(putSession($me['token'], newId(), sessionBody(sessionStart(), null, [sessionLine(newId(), ReferenceData::EXERCISE_SQUAT, tagIds: [$foreignTag['id']])])), 400, 'invalid_tags');
    $invalid = assertProblem(putSession($me['token'], newId(), sessionBody(sessionStart(), null, [], workoutId: $workout['id'])), 400, 'invalid_workout');
    $existing = putSession($me['token'], $id, sessionBody(sessionStart(), sessionStart()->addMinutes(20), [], workoutId: $workout['id']))->assertOk()->json();

    expect($invalid['detail'])->toBe('Programme introuvable ou inaccessible.')
        ->and($existing['name'])->toBe($workout['name'])
        ->and(Workout::withTrashed()->findOrFail($workout['id'])->deleted_at)->not->toBeNull();
});

// Ajouté : programme privé d'un autre refusé.
it('refuses the private workout of someone else', function () {
    $me = newUser();
    $other = newUser();
    $private = createWorkout($other['token'], 'Privé '.uniqueSuffix());

    assertProblem(putSession($me['token'], newId(), sessionBody(sessionStart(), null, [], workoutId: $private['id'])), 400, 'invalid_workout');
    expect(syncSession($me['token'], sessionBody(sessionStart(), null, [], workoutId: ReferenceData::WORKOUT_LEGS))['name'])->toBe('Jambes'); // global : permis
});

// Porté : Synced_session_feeds_me_stats_and_workout_last_session
it('feeds /me/stats and the last session of the workout once synced', function () {
    $me = newUser();
    $workout = createWorkout($me['token'], 'Cohérence '.uniqueSuffix());

    $session = syncSession($me['token'], benchSession(sessionStart(), $workout['id']));

    $stats = api('GET', '/me/stats', accessToken: $me['token'])->assertOk()->json();
    $detail = getWorkout($me['token'], $workout['id']);
    expect($stats)->toBe(['sessionsCount' => 1, 'totalDurationSeconds' => 3600, 'totalVolumeKg' => 1640])
        ->and([$detail['lastSession']['id'], $detail['lastSession']['volumeKg'], $detail['lastSession']['durationSeconds']])->toBe([$session['id'], 1640, 3600])
        ->and($detail['lastSession']['volumeKg'])->toBe($session['volumeKg'])
        ->and($detail['estimationSource'])->toBe('history')
        ->and(listSessions($me['token'])['items'][0]['volumeKg'])->toBe($session['volumeKg']);
});

// Ajouté : cohérence avec un volume décimal et une séance corrigée ensuite (stats et lastSession suivent).
it('keeps /me/stats and lastSession consistent after a correction with decimals', function () {
    $me = newUser();
    $workout = createWorkout($me['token'], 'Décimal '.uniqueSuffix());
    $id = newId();
    $line = newId();
    syncSession($me['token'], sessionBody(sessionStart(), sessionStart()->addMinutes(30), [sessionLine($line, ReferenceData::EXERCISE_SQUAT, [sessionSet(newId(), 3, [kg(82.5)])])], workoutId: $workout['id']), $id);

    $corrected = putSession($me['token'], $id, sessionBody(sessionStart(), sessionStart()->addMinutes(40), [
        sessionLine($line, ReferenceData::EXERCISE_SQUAT, [sessionSet(newId(), 3, [kg(82.5)]), sessionSet(newId(), 1, [kg(0.125)])]),
    ], workoutId: $workout['id']))->assertOk()->json();

    expect($corrected['volumeKg'])->toBe(247.625)
        ->and(api('GET', '/me/stats', accessToken: $me['token'])->json())->toBe(['sessionsCount' => 1, 'totalDurationSeconds' => 2400, 'totalVolumeKg' => 247.625])
        ->and(getWorkout($me['token'], $workout['id'])['lastSession'])->toBe(['id' => $id, 'startedAt' => $corrected['startedAt'], 'durationSeconds' => 2400, 'volumeKg' => 247.625]);
});

// Ajouté : corps JSON qui n'est pas un objet, Id non UUID dans l'URL.
it('refuses a body that is not an object and an id that is not a uuid', function () {
    $me = newUser();

    assertProblem(api('PUT', '/sessions/pas-un-guid', ['startedAt' => sessionStart()->toIso8601String()], $me['token']), 404);
    assertProblem(api('PUT', '/sessions/'.newId(), [], $me['token']), 400);
});
