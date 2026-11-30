<?php

use App\Models\Picture;
use App\Models\SessionExercise;
use App\Models\Set;
use App\Models\SetValue;
use App\Models\User;
use App\Models\WorkoutSession;
use App\Services\Images\ImageProcessor;
use App\Services\Storage\FileStorage;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceData;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\TestImages;

/*
| Lecture, photo, calendrier, semaine et dernière performance (SessionReadTests en C#).
*/

function sessionPhotoPath(string $sessionId): string
{
    return Picture::query()->where('workout_session_id', $sessionId)->sole()->path;
}

// Porté : List_filters_by_status_dates_and_workout_with_correct_volume
it('filters the list by status, dates and workout with the right volume', function () {
    $this->withoutContractRequestChecks(); // tolérance testée, hors contrat : status sans tenir compte de la casse
    $me = newUser();
    $workout = createWorkout($me['token'], 'Programme');
    $old = syncSession($me['token'], benchSession(now()->subDays(10)));
    $recent = syncSession($me['token'], benchSession(now()->subDays(2), $workout['id']));
    $running = syncSession($me['token'], sessionBody(now()->subMinutes(20), null, [sessionLine(newId(), ReferenceData::EXERCISE_SQUAT, [sessionSet(newId(), 5, [kg(100)])])]));

    $ids = fn (string $query): array => array_column(listSessions($me['token'], $query)['items'], 'id');
    $from = rawurlencode(now()->subDays(5)->setTimezone('+01:00')->toIso8601String()); // décalage accepté

    expect($ids(''))->toBe([$recent['id'], $old['id']]) // startedAt décroissant
        ->and($ids('status=all'))->toBe([$running['id'], $recent['id'], $old['id']])
        ->and($ids('status=INPROGRESS'))->toBe([$running['id']])
        ->and($ids("from={$from}&status=all"))->toBe([$running['id'], $recent['id']])
        ->and($ids("workoutId={$workout['id']}"))->toBe([$recent['id']]);

    $item = listSessions($me['token'])['items'][0];
    $inProgress = listSessions($me['token'], 'status=inProgress')['items'][0];
    expect(array_keys($item))->toBe(['id', 'name', 'workoutId', 'startedAt', 'endedAt', 'durationSeconds', 'exercisesCount', 'setsCount', 'volumeKg', 'tags', 'photoUrl'])
        ->and([$item['exercisesCount'], $item['setsCount'], $item['volumeKg'], $item['durationSeconds']])->toBe([1, 2, 1640, 3600])
        ->and($inProgress['durationSeconds'])->toBeNull()
        ->and($inProgress['volumeKg'])->toBe(500);
});

// Ajouté (règles sans test) : filtre to (inclus) ; to < from → 400 ; status inconnu ou numérique → 400.
it('filters by to and validates the list query', function () {
    $me = newUser();
    $older = syncSession($me['token'], benchSession(now()->subDays(4)));
    syncSession($me['token'], benchSession(now()->subDays(1)));
    $to = rawurlencode(CarbonImmutable::parse($older['startedAt'])->toIso8601String());

    expect(array_column(listSessions($me['token'], "to={$to}")['items'], 'id'))->toBe([$older['id']]); // borne incluse
    $reversed = assertProblem(api('GET', '/sessions?from='.rawurlencode(now()->toIso8601String()).'&to='.rawurlencode(now()->subDay()->toIso8601String()), accessToken: $me['token']), 400);
    expect(array_keys($reversed['errors']))->toBe(['to']);
    foreach (['status=termine', 'status=1', 'from=hier', 'workoutId=x', 'pageSize=101'] as $query) {
        assertProblem(api('GET', "/sessions?{$query}", accessToken: $me['token']), 400);
    }
});

// Ajouté : libellés visibles seulement et photo dans la liste.
it('lists visible tags only and the photo url', function () {
    $me = newUser();
    $tag = createTag($me['token'], 'Mien '.uniqueSuffix());
    $session = syncSession($me['token'], sessionBody(now()->subHour(), now(), [], tagIds: [$tag['id'], ReferenceData::TAG_CHEST]));
    uploadImage("/sessions/{$session['id']}/photo", TestImages::png(), $me['token'], 'a.png', 'image/png')->assertOk();
    // Un libellé d'un autre posé directement en base reste caché.
    $foreign = createTag(newUser()['token'], 'Autre '.uniqueSuffix());
    WorkoutSession::query()->findOrFail($session['id'])->tags()->attach($foreign['id']);

    $item = listSessions($me['token'])['items'][0];

    expect(array_column($item['tags'], 'id'))->toBe([$tag['id'], ReferenceData::TAG_CHEST]) // par libellé : « Mien… » puis « Pectoraux »
        ->and(array_column(getSessionTags($me['token'], $session['id']), 'id'))->toBe([$tag['id'], ReferenceData::TAG_CHEST])
        ->and($item['photoUrl'])->toBe('/files/'.sessionPhotoPath($session['id']));
});

/** @return list<array<string, mixed>> libellés du détail */
function getSessionTags(string $token, string $id): array
{
    /** @var list<array<string, mixed>> */
    return api('GET', "/sessions/{$id}", accessToken: $token)->assertOk()->json('tags');
}

// Porté : List_and_detail_run_a_constant_number_of_sql_queries
it('runs a constant number of SQL queries for the list and the detail', function () {
    $user = actingAsUser();
    $meId = (string) auth()->id();
    $create = function (CarbonImmutable $start, int $lines, int $sets) use ($meId): WorkoutSession {
        $session = WorkoutSession::factory()->create(['user_id' => $meId, 'started_at' => $start, 'ended_at' => $start->addHour()]);
        foreach (range(1, $lines) as $order) {
            $line = SessionExercise::factory()->create(['workout_session_id' => $session->id, 'exercise_id' => ReferenceData::EXERCISE_BENCH_PRESS, 'order' => $order]);
            foreach (range(1, $sets) as $setOrder) {
                $set = Set::factory()->create(['session_exercise_id' => $line->id, 'order' => $setOrder, 'reps' => 10]);
                SetValue::factory()->create(['set_id' => $set->id, 'metric_id' => ReferenceData::METRIC_WEIGHT, 'value' => '50']);
            }
        }

        return $session;
    };
    foreach (range(1, 6) as $day) {
        $create(now()->subDays($day), 1, 2);
    }
    $big = $create(now()->subHours(3), 12, 3);
    $small = $create(now()->subHours(5), 1, 2);

    $list = null;
    $listQueries = countQueries(function () use ($user, &$list): void {
        $list = $user->getJson('/sessions?pageSize=50');
    });
    $smallQueries = countQueries(fn () => $user->getJson("/sessions/{$small->id}")->assertOk());
    $detail = null;
    $bigQueries = countQueries(function () use ($user, $big, &$detail): void {
        $detail = $user->getJson("/sessions/{$big->id}");
    });

    /** @var TestResponse $list */
    /** @var TestResponse $detail */
    expect($list->assertOk()->json('items'))->toHaveCount(8)
        ->and($listQueries)->toBe(2)
        ->and(array_sum(array_map(fn (array $line): int => count($line['sets']), $detail->assertOk()->json('exercises'))))->toBe(36)
        ->and($detail->json('volumeKg'))->toBe(18000)
        ->and($bigQueries)->toBe($smallQueries)
        ->and($bigQueries)->toBe(2); // séance + exercices (séries et valeurs comprises)
});

// Porté : Calendar_and_week_summary_follow_the_user_time_zone_across_the_october_clock_change
it('follows the time zone of the user across the October clock change for the calendar and the week', function () {
    // Mercredi 28/10/2026. Passage à l'heure d'hiver à Paris le dimanche 25/10 à 3 h (UTC+2 → UTC+1).
    $this->travelTo(CarbonImmutable::parse('2026-10-28T10:00:00Z'));
    $me = newUser();
    $at = fn (string $local): CarbonImmutable => CarbonImmutable::parse($local);
    // Dimanche 18/10 23 h 30 (semaine d'avant), lundi 19/10 0 h 30, dimanche 25/10 23 h 30, lundi 26/10 0 h 30 (cette semaine).
    $sundayBefore = syncSession($me['token'], benchSession($at('2026-10-18T23:30:00+02:00')));
    $mondayPrevious = syncSession($me['token'], benchSession($at('2026-10-19T00:30:00+02:00')));
    $sundayAfterChange = syncSession($me['token'], benchSession($at('2026-10-25T23:30:00+01:00')));
    $mondayCurrent = syncSession($me['token'], benchSession($at('2026-10-26T00:30:00+01:00'))); // 25/10 23 h 30 UTC
    syncSession($me['token'], sessionBody($at('2026-10-27T18:00:00+01:00'), null, [])); // en cours : ignorée

    $days = api('GET', '/sessions/calendar?month=2026-10', accessToken: $me['token'])->assertOk()->json();
    $week = api('GET', '/sessions/week-summary', accessToken: $me['token'])->assertOk()->json();

    expect(array_map(fn (array $day): array => [$day['date'], array_column($day['sessions'], 'id')], $days))->toBe([
        ['2026-10-18', [$sundayBefore['id']]],
        ['2026-10-19', [$mondayPrevious['id']]],
        ['2026-10-25', [$sundayAfterChange['id']]],
        ['2026-10-26', [$mondayCurrent['id']]],
    ])
        ->and($days[0]['sessions'][0])->toBe(['id' => $sundayBefore['id'], 'name' => 'Séance libre'])
        ->and($week)->toBe([
            'weekStart' => '2026-10-26', 'sessionsCount' => 1, 'weeklyGoal' => 3, 'volumeKg' => 1640, 'durationSeconds' => 3600,
            'previousWeek' => ['sessionsCount' => 2, 'volumeKg' => 3280, 'durationSeconds' => 7200],
        ]);
});

// Ajouté : de part et d'autre du passage lui-même (dimanche 25/10 2 h 30 heure d'été puis 2 h 30 heure d'hiver)
// et de minuit local ; un utilisateur à New York voit d'autres jours et une autre semaine.
it('places sessions on both sides of the clock change and of local midnight', function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-28T10:00:00Z'));
    $paris = newUser();
    $newYork = newUser();
    User::query()->whereKey($newYork['id'])->update(['time_zone' => 'America/New_York', 'weekly_goal' => 5]);
    $instants = [
        'samedi 23 h 59 Paris' => '2026-10-24T21:59:00Z',
        'dimanche 0 h 01 Paris' => '2026-10-24T22:01:00Z',
        'dimanche 2 h 30 heure d\'été' => '2026-10-25T00:30:00Z',
        'dimanche 2 h 30 heure d\'hiver' => '2026-10-25T01:30:00Z',
        'dimanche 23 h 59 Paris' => '2026-10-25T22:59:00Z',
        'lundi 0 h 01 Paris' => '2026-10-25T23:01:00Z',
    ];
    foreach ($instants as $name => $instant) {
        foreach ([$paris, $newYork] as $user) {
            syncSession($user['token'], sessionBody(CarbonImmutable::parse($instant), CarbonImmutable::parse($instant)->addMinutes(30), [], name: $name));
        }
    }

    $calendar = fn (array $user): array => array_map(fn (array $day): array => [$day['date'], array_column($day['sessions'], 'name')], api('GET', '/sessions/calendar?month=2026-10', accessToken: $user['token'])->assertOk()->json());
    $week = fn (array $user): array => api('GET', '/sessions/week-summary', accessToken: $user['token'])->assertOk()->json();

    expect($calendar($paris))->toBe([
        ['2026-10-24', ['samedi 23 h 59 Paris']],
        ['2026-10-25', ['dimanche 0 h 01 Paris', 'dimanche 2 h 30 heure d\'été', 'dimanche 2 h 30 heure d\'hiver', 'dimanche 23 h 59 Paris']],
        ['2026-10-26', ['lundi 0 h 01 Paris']],
    ])
        ->and($calendar($newYork))->toBe([ // New York : UTC-4 jusqu'au 1er novembre
            ['2026-10-24', ['samedi 23 h 59 Paris', 'dimanche 0 h 01 Paris', 'dimanche 2 h 30 heure d\'été', 'dimanche 2 h 30 heure d\'hiver']],
            ['2026-10-25', ['dimanche 23 h 59 Paris', 'lundi 0 h 01 Paris']],
        ])
        ->and([$week($paris)['weekStart'], $week($paris)['sessionsCount'], $week($paris)['previousWeek']['sessionsCount']])->toBe(['2026-10-26', 1, 5])
        ->and([$week($newYork)['weekStart'], $week($newYork)['sessionsCount'], $week($newYork)['previousWeek']['sessionsCount'], $week($newYork)['weeklyGoal']])->toBe(['2026-10-26', 0, 6, 5])
        ->and($week($paris)['previousWeek']['durationSeconds'])->toBe(5 * 1800);
});

// Porté : Calendar_month_format_is_validated, et (règle sans test) un mois vide renvoie [].
it('validates the month of the calendar and returns [] for an empty month', function () {
    $me = newUser();

    assertProblem(api('GET', '/sessions/calendar', accessToken: $me['token']), 400);
    assertProblem(api('GET', '/sessions/calendar?month=2026-13', accessToken: $me['token']), 400);
    assertProblem(api('GET', '/sessions/calendar?month=2026-1', accessToken: $me['token']), 400);
    expect(api('GET', '/sessions/calendar?month=2026-01', accessToken: $me['token'])->assertOk()->json())->toBe([]);
});

// Ajouté : semaine sans séance : zéros, et l'objectif de l'utilisateur.
it('gives an empty week with zeros', function () {
    $me = newUser();

    expect(api('GET', '/sessions/week-summary', accessToken: $me['token'])->assertOk()->json())->toBe([
        'weekStart' => '2026-01-12', 'sessionsCount' => 0, 'weeklyGoal' => 3, 'volumeKg' => 0, 'durationSeconds' => 0,
        'previousWeek' => ['sessionsCount' => 0, 'volumeKg' => 0, 'durationSeconds' => 0],
    ]);
});

// Porté : Last_performance_returns_the_most_recent_finished_session_with_the_exercise
it('returns the last performance from the most recent finished session with the exercise', function () {
    $me = newUser();
    syncSession($me['token'], benchSession(now()->subDays(7)));
    $latest = syncSession($me['token'], sessionBody(now()->subDays(2), now()->subDays(2)->addHour(), [
        sessionLine(newId(), ReferenceData::EXERCISE_BENCH_PRESS, [sessionSet(newId(), 12, [kg(40)], 'Warmup'), sessionSet(newId(), 6, [kg(95)])]),
        sessionLine(newId(), ReferenceData::EXERCISE_SQUAT, [sessionSet(newId(), 5, [kg(120)])]),
    ]));
    syncSession($me['token'], sessionBody(now()->subMinutes(30), null, [sessionLine(newId(), ReferenceData::EXERCISE_BENCH_PRESS, [sessionSet(newId(), 1, [kg(200)])])]));

    $last = api('GET', '/exercises/'.ReferenceData::EXERCISE_BENCH_PRESS.'/last-performance', accessToken: $me['token'])->assertOk()->json();

    expect($last)->toBe(['sessionId' => $latest['id'], 'startedAt' => $latest['startedAt'], 'sets' => [
        ['order' => 1, 'type' => 'Warmup', 'reps' => 12, 'values' => [kg(40)]],
        ['order' => 2, 'type' => 'Normal', 'reps' => 6, 'values' => [kg(95)]],
    ]]);
    api('GET', '/exercises/'.ReferenceData::EXERCISE_DEADLIFT.'/last-performance', accessToken: $me['token'])->assertNoContent();
});

// Ajouté (règle sans test) : exercice présent deux fois dans la séance (séries mises bout à bout, renumérotées),
// valeurs triées par métrique, sans contrôle de visibilité (exercice devenu invisible), séances des autres ignorées.
it('chains the sets of an exercise present twice and needs no visibility', function () {
    $author = newUser();
    $me = newUser();
    $exercise = createExercise($author['token'], 'Public puis supprimé '.uniqueSuffix(), isPublic: true, metricIds: [ReferenceData::METRIC_WEIGHT, ReferenceData::METRIC_DURATION]);
    $session = syncSession($me['token'], sessionBody(now()->subDay(), now()->subDay()->addHour(), [
        sessionLine(newId(), $exercise['id'], [sessionSet(newId(), 10, [metricValue(ReferenceData::METRIC_DURATION, 30), kg(20)]), sessionSet(newId(), 8, [kg(25)])]),
        sessionLine(newId(), ReferenceData::EXERCISE_SQUAT, [sessionSet(newId(), 5, [kg(100)])]),
        sessionLine(newId(), $exercise['id'], [sessionSet(newId(), 6, [kg(30)], 'Failure')]),
    ]));
    syncSession($author['token'], sessionBody(now()->subHours(3), now()->subHours(2), [sessionLine(newId(), $exercise['id'], [sessionSet(newId(), 1, [kg(1)])])]));
    api('DELETE', "/exercises/{$exercise['id']}", accessToken: $author['token'])->assertNoContent();

    $last = api('GET', "/exercises/{$exercise['id']}/last-performance", accessToken: $me['token'])->assertOk()->json();

    expect($last['sessionId'])->toBe($session['id'])
        ->and(array_column($last['sets'], 'order'))->toBe([1, 2, 3])
        ->and(array_column($last['sets'], 'reps'))->toBe([10, 8, 6])
        ->and($last['sets'][2]['type'])->toBe('Failure')
        ->and(array_column($last['sets'][0]['values'], 'metricId'))->toBe([ReferenceData::METRIC_WEIGHT, ReferenceData::METRIC_DURATION]); // par metricId
});

// Porté : Photo_is_replaced_and_deleting_the_session_cascades_and_removes_the_file
it('replaces the photo, and deleting the session cascades and removes the file', function () {
    $me = newUser();
    $session = syncSession($me['token'], benchSession(now()->subHours(3)));
    $url = "/sessions/{$session['id']}/photo";

    $first = uploadImage($url, TestImages::jpegWithExif(6, 3000, 2000), $me['token'], 'fin.jpg', 'image/jpeg')->assertOk();
    $firstPath = sessionPhotoPath($session['id']);
    expect(TestImages::size(storedFile($firstPath)))->toBe([683, 1024]) // redressée (orientation 6) et réduite
        ->and($first->json())->toBe(['photoUrl' => "/files/{$firstPath}"]);
    uploadImage($url, TestImages::png(), $me['token'], 'fin.png', 'image/png')->assertOk();
    $secondPath = sessionPhotoPath($session['id']);
    expect(storedFileExists($firstPath))->toBeFalse()
        ->and(api('GET', "/sessions/{$session['id']}", accessToken: $me['token'])->json('photoUrl'))->toEndWith($secondPath);

    api('DELETE', "/sessions/{$session['id']}", accessToken: $me['token'])->assertNoContent();

    expect(storedFileExists($secondPath))->toBeFalse()
        ->and(WorkoutSession::query()->whereKey($session['id'])->exists())->toBeFalse()
        ->and(SessionExercise::query()->where('workout_session_id', $session['id'])->exists())->toBeFalse()
        ->and(Set::query()->whereHas('sessionExercise', fn ($line) => $line->where('workout_session_id', $session['id']))->exists())->toBeFalse()
        ->and(Picture::query()->where('workout_session_id', $session['id'])->exists())->toBeFalse();
    assertProblem(api('GET', "/sessions/{$session['id']}", accessToken: $me['token']), 404, 'session_not_found');
    assertProblem(api('DELETE', "/sessions/{$session['id']}", accessToken: $me['token']), 404, 'session_not_found');
});

// Porté : Photo_of_someone_elses_session_is_404 ; ajouté : séance pas encore synchronisée → 404.
it('answers 404 for the photo of the session of someone else or of a session not synced yet', function () {
    $owner = newUser();
    $stranger = newUser();
    $session = syncSession($owner['token'], benchSession(now()->subHours(3)));

    assertProblem(uploadImage("/sessions/{$session['id']}/photo", TestImages::png(), $stranger['token'], 'a.png', 'image/png'), 404, 'session_not_found');
    assertProblem(uploadImage('/sessions/'.newId().'/photo', TestImages::png(), $owner['token'], 'a.png', 'image/png'), 404, 'session_not_found');

    expect(Storage::disk(FileStorage::DISK)->allFiles())->toBe([]);
});

// Ajouté (règle sans test) : la route DELETE /sessions/{id}/photo, avec et sans photo.
it('deletes the photo of a session, and accepts a session without photo', function () {
    $me = newUser();
    $session = syncSession($me['token'], benchSession(now()->subHours(3)));
    uploadImage("/sessions/{$session['id']}/photo", TestImages::png(), $me['token'], 'a.png', 'image/png')->assertOk();
    $path = sessionPhotoPath($session['id']);

    api('DELETE', "/sessions/{$session['id']}/photo", accessToken: $me['token'])->assertNoContent();
    api('DELETE', "/sessions/{$session['id']}/photo", accessToken: $me['token'])->assertNoContent();

    expect(storedFileExists($path))->toBeFalse()
        ->and(Picture::query()->where('workout_session_id', $session['id'])->exists())->toBeFalse()
        ->and(api('GET', "/sessions/{$session['id']}", accessToken: $me['token'])->json('photoUrl'))->toBeNull()
        ->and(WorkoutSession::query()->whereKey($session['id'])->exists())->toBeTrue();
});

// Ajouté (règle sans test) : photo de plus de 5 Mo ou illisible sur cette route.
it('refuses a photo over 5 MB or unreadable', function () {
    $me = newUser();
    $url = '/sessions/'.syncSession($me['token'], benchSession(now()->subHours(3)))['id'].'/photo';
    $tooLarge = "\x89PNG\r\n\x1A\n".str_repeat("\x00", ImageProcessor::MAX_UPLOAD_BYTES + 1 - 8);

    assertProblem(uploadImage($url, $tooLarge, $me['token'], 'grand.png', 'image/png'), 413, 'file_too_large');
    assertProblem(uploadImage($url, TestImages::corruptedPng(), $me['token'], 'corrompu.png', 'image/png'), 400, 'unsupported_image_type');
    assertProblem(uploadImage($url, 'du texte', $me['token'], 'faux.jpg', 'image/jpeg'), 400, 'unsupported_image_type');

    expect(Storage::disk(FileStorage::DISK)->allFiles())->toBe([]);
});

// Ajouté : le détail charge un exercice supprimé (isDeleted) et trie séries et valeurs.
it('loads a deleted exercise in the detail', function () {
    $me = newUser();
    $exercise = createExercise($me['token'], 'Bientôt supprimé '.uniqueSuffix());
    $session = syncSession($me['token'], sessionBody(now()->subHour(), now(), [sessionLine(newId(), $exercise['id'], [sessionSet(newId(), 5, [kg(10)])])]));
    api('DELETE', "/exercises/{$exercise['id']}", accessToken: $me['token'])->assertNoContent();

    $detail = api('GET', "/sessions/{$session['id']}", accessToken: $me['token'])->assertOk()->json();

    expect($detail['exercises'][0]['exercise'])->toBe(['id' => $exercise['id'], 'label' => $exercise['label'], 'imageUrl' => null,
        'metrics' => [['id' => ReferenceData::METRIC_WEIGHT, 'key' => 'weight', 'label' => 'Poids', 'unit' => 'kg']], 'isDeleted' => true])
        ->and($detail['volumeKg'])->toBe(50);
});
