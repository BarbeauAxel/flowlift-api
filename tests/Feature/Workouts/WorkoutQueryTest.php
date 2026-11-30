<?php

use App\Models\User;
use App\Models\Workout;
use App\Models\WorkoutExercise;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceData;
use Illuminate\Testing\TestResponse;

/*
| Liste (scopes, tris, filtres, N+1) et prochain programme (WorkoutQueryTests en C#).
*/

/** @param  array{items: list<array<string, mixed>>}  $page */
function workoutIds(array $page): array
{
    $ids = array_column($page['items'], 'id');
    sort($ids);

    return $ids;
}

// Porté : Scopes_search_and_tags
it('filters by scope, search and tags', function () {
    $this->withoutContractRequestChecks(); // tolérance testée, hors contrat : scope et sort sans tenir compte de la casse
    $me = newUser();
    $other = newUser();
    $token = uniqueSuffix();
    $mine = createWorkout($me['token'], "Épaules {$token}", tagIds: [ReferenceData::TAG_SHOULDERS, ReferenceData::TAG_TRICEPS]);
    $mineOnlyShoulders = createWorkout($me['token'], "Haut {$token}", tagIds: [ReferenceData::TAG_SHOULDERS]);
    $othersPublic = createWorkout($other['token'], "Public {$token}", isPublic: true);
    createWorkout($other['token'], "Privé {$token}");

    $ids = fn (string $query): array => workoutIds(listWorkouts($me['token'], $query));
    $expected = [$mine['id'], $mineOnlyShoulders['id']];
    sort($expected);

    expect($ids("search={$token}"))->toBe($expected) // mine par défaut
        ->and($ids("search={$token}&scope=PUBLIC"))->toBe([$othersPublic['id']])
        ->and($ids("search={$token}&scope=global"))->toBe([])
        ->and($ids('search='.rawurlencode("EPAULES {$token}")))->toBe([$mine['id']])
        ->and($ids("search={$token}&tagIds=".ReferenceData::TAG_SHOULDERS.'&tagIds='.ReferenceData::TAG_TRICEPS))->toBe([$mine['id']]);

    $global = listWorkouts($me['token'], 'scope=global&pageSize=100')['items'];
    $legs = collect($global)->firstWhere('id', ReferenceData::WORKOUT_LEGS);
    expect($legs['isGlobal'])->toBeTrue()
        ->and($legs['createdBy'])->toBeNull()
        ->and(array_filter($global, fn (array $item): bool => ! $item['isGlobal']))->toBe([]);
});

// Ajouté (règle sans test) : filtre tagIds limité aux libellés visibles ; scope=public combiné au tri popular.
it('filters public workouts by visible tags only and sorts them by popularity', function () {
    $author = newUser();
    $me = newUser();
    $token = uniqueSuffix();
    $hiddenTag = createTag($author['token'], "Caché {$token}");
    $popular = createWorkout($author['token'], "Zénith {$token}", isPublic: true, tagIds: [ReferenceData::TAG_BACK, $hiddenTag['id']]);
    $quiet = createWorkout($author['token'], "Aube {$token}", isPublic: true, tagIds: [ReferenceData::TAG_BACK]);
    api('PUT', "/workouts/{$popular['id']}/like", accessToken: $me['token'])->assertNoContent();

    $sorted = listWorkouts($me['token'], "scope=public&sort=popular&search={$token}&tagIds=".ReferenceData::TAG_BACK);

    expect(array_column($sorted['items'], 'id'))->toBe([$popular['id'], $quiet['id']])
        ->and(array_column($sorted['items'][0]['tags'], 'id'))->toBe([ReferenceData::TAG_BACK]) // libellé caché jamais exposé
        ->and(listWorkouts($me['token'], "scope=public&search={$token}&tagIds={$hiddenTag['id']}")['items'])->toBe([])
        ->and(listWorkouts($author['token'], "scope=public&search={$token}&tagIds={$hiddenTag['id']}")['totalCount'])->toBe(1);
});

// Porté : Sorts_recent_popular_alpha
it('sorts by recent, popular and alpha', function () {
    $this->withoutContractRequestChecks(); // tolérance testée, hors contrat : scope et sort sans tenir compte de la casse
    $me = newUser();
    $token = uniqueSuffix();
    $banana = createWorkout($me['token'], "Banane {$token}", isPublic: true);
    $apple = createWorkout($me['token'], "Abricot {$token}", isPublic: true);
    $cherry = createWorkout($me['token'], "Cerise {$token}", isPublic: true);
    foreach ([newUser(), newUser()] as $liker) {
        api('PUT', "/workouts/{$cherry['id']}/like", accessToken: $liker['token'])->assertNoContent();
    }
    api('PUT', "/workouts/{$apple['id']}/like", accessToken: $me['token'])->assertNoContent();
    foreach ([[$apple['id'], 3], [$banana['id'], 1], [$cherry['id'], 2]] as [$id, $days]) {
        Workout::query()->whereKey($id)->toBase()->update(['created_at' => now()->subDays($days)]);
    }

    $sort = fn (?string $sort): array => array_column(listWorkouts($me['token'], "search={$token}".($sort === null ? '' : "&sort={$sort}"))['items'], 'id');

    expect($sort(null))->toBe([$banana['id'], $cherry['id'], $apple['id']]) // recent par défaut
        ->and($sort('popular'))->toBe([$cherry['id'], $apple['id'], $banana['id']])
        ->and($sort('ALPHA'))->toBe([$apple['id'], $banana['id'], $cherry['id']]);
});

// Porté : List_item_has_the_expected_shape
it('gives list items the expected shape', function () {
    $me = newUser();
    $token = uniqueSuffix();
    $source = createWorkout($me['token'], "Origine {$token}", scheduledDay: 'Tuesday');
    $fork = api('POST', "/workouts/{$source['id']}/fork", accessToken: $me['token'])->assertCreated()->json();

    $items = listWorkouts($me['token'], "search={$token}&sort=alpha")['items'];

    expect(array_keys($items[0]))->toBe(['id', 'name', 'scheduledDay', 'tags', 'exercisesCount', 'estimatedDurationSeconds', 'estimationSource',
        'likesCount', 'likedByMe', 'isGlobal', 'isPublic', 'isMine', 'createdBy', 'forkedFrom'])
        ->and(collect($items)->firstWhere('id', $source['id'])['scheduledDay'])->toBe('Tuesday')
        ->and(collect($items)->firstWhere('id', $fork['id'])['forkedFrom'])->toBe(['id' => $source['id'], 'name' => $source['name']])
        ->and($items[0]['createdBy']['username'])->toBe($me['username'])
        ->and(array_keys(getWorkout($me['token'], $source['id'])))->toBe([...array_keys($items[0]), 'exercises', 'lastSession'])
        ->and(array_keys(getWorkout($me['token'], $source['id'])['exercises'][0]))->toBe(['id', 'order', 'exercise', 'targetSets', 'targetReps', 'restTimeSeconds'])
        ->and(array_keys(getWorkout($me['token'], $source['id'])['exercises'][0]['exercise']))->toBe(['id', 'label', 'imageUrl', 'tags', 'metrics', 'isDeleted']);
});

// Porté : List_and_detail_run_a_constant_number_of_sql_queries
it('runs a constant number of SQL queries for the list and the detail', function () {
    $user = actingAsUser();
    $meId = (string) auth()->id();
    $token = uniqueSuffix();
    $create = function (string $name, int $lines, array $tags) use ($meId): Workout {
        $workout = Workout::factory()->create(['name' => $name, 'created_by_user_id' => $meId]);
        $workout->tags()->attach($tags);
        foreach (range(1, $lines) as $order) {
            WorkoutExercise::factory()->create(['workout_id' => $workout->id, 'order' => $order, 'exercise_id' => $order % 2 === 0 ? ReferenceData::EXERCISE_SQUAT : ReferenceData::EXERCISE_BENCH_PRESS]);
        }

        return $workout;
    };
    $big = $create("Gros {$token}", 15, [ReferenceData::TAG_CHEST, ReferenceData::TAG_BACK]);
    $small = $create("Petit {$token}", 1, []);
    foreach (range(0, 7) as $i) {
        $create("Liste {$i} {$token}", 2, [ReferenceData::TAG_CHEST]);
    }
    workoutSession($meId, $big->id, now()->subDay(), 60);

    $list = null;
    $listQueries = countQueries(function () use ($user, $token, &$list): void {
        $list = $user->getJson("/workouts?search={$token}&pageSize=50");
    });
    $smallQueries = countQueries(fn () => $user->getJson("/workouts/{$small->id}")->assertOk());
    $detail = null;
    $bigQueries = countQueries(function () use ($user, $big, &$detail): void {
        $detail = $user->getJson("/workouts/{$big->id}");
    });

    /** @var TestResponse $list */
    /** @var TestResponse $detail */
    expect($list->assertOk()->json('items'))->toHaveCount(10)
        ->and($listQueries)->toBe(2) // COUNT(*) + la page
        ->and($detail->assertOk()->json('exercises'))->toHaveCount(15)
        ->and($detail->json('estimationSource'))->toBe('history')
        ->and($bigQueries)->toBe($smallQueries)
        ->and($bigQueries)->toBe(3); // programme + lignes + dernière séance
});

// Porté : Invalid_scope_returns_400
it('returns 400 for an invalid scope or sort', function (string $queryString) {
    $me = newUser();

    assertProblem(api('GET', "/workouts?{$queryString}", accessToken: $me['token']), 400);
})->with(['scope=all', 'scope=1', 'sort=hasard', 'pageSize=0', 'search='.str_repeat('a', 101)]);

/** Mes programmes « Lundi », « Jeudi », « Vendredi » et « Sans jour », créés à l'heure du test. */
function weekWorkouts(string $token): void
{
    createWorkout($token, 'Lundi', scheduledDay: 'Monday');
    createWorkout($token, 'Jeudi', scheduledDay: 'Thursday');
    createWorkout($token, 'Vendredi', scheduledDay: 'Friday');
    createWorkout($token, 'Sans jour');
}

// Porté : Next_returns_the_closest_scheduled_workout_from_local_today (4 cas). Utilisateurs en Europe/Paris
// (fuseau par défaut). Le 15/01/2026 est un jeudi.
it('returns the closest scheduled workout from the local today ({0})', function (string $now, string $expectedDay) {
    $this->travelTo(CarbonImmutable::parse($now));
    $me = newUser();
    weekWorkouts($me['token']);

    $next = api('GET', '/workouts/next', accessToken: $me['token'])->assertOk()->json();

    expect($next['scheduledDay'])->toBe($expectedDay)
        ->and(array_keys($next))->toBe(['id', 'name', 'scheduledDay', 'tags', 'exercisesCount', 'estimatedDurationSeconds', 'estimationSource',
            'likesCount', 'likedByMe', 'isGlobal', 'isPublic', 'isMine', 'createdBy', 'forkedFrom']);
})->with([
    'même jour' => ['2026-01-15T10:30:00Z', 'Thursday'],
    'mercredi → le lendemain' => ['2026-01-14T10:00:00Z', 'Thursday'],
    'samedi → lundi : semaine suivante' => ['2026-01-17T10:00:00Z', 'Monday'],
    'jeudi 23 h 30 UTC = vendredi 0 h 30 à Paris' => ['2026-01-15T23:30:00Z', 'Friday'],
]);

// Porté : Next_at_23_30_in_paris_uses_the_local_day_to_skip_a_workout_done_today
it('uses the local day at 23:30 in Paris to skip a workout done today', function () {
    // Jeudi 23 h 30 à Paris = 22 h 30 UTC. Séance du jeudi faite à 0 h 15 heure de Paris, soit MERCREDI 23 h 15 UTC :
    // en UTC elle serait « d'hier », dans le fuseau de l'utilisateur elle est bien d'aujourd'hui.
    $this->travelTo(CarbonImmutable::parse('2026-01-15T22:30:00Z'));
    $me = newUser();
    $thursday = createWorkout($me['token'], 'Jeudi', scheduledDay: 'Thursday');
    createWorkout($me['token'], 'Samedi', scheduledDay: 'Saturday');
    workoutSession($me['id'], $thursday['id'], CarbonImmutable::parse('2026-01-14T23:15:00Z'), 30);

    expect(api('GET', '/workouts/next', accessToken: $me['token'])->assertOk()->json('scheduledDay'))->toBe('Saturday');
});

// Ajouté : le même instant, pour un utilisateur à New York, est encore jeudi 17 h 30 : la séance finie mercredi
// 18 h 45 (heure de New York) n'est pas « d'aujourd'hui ».
it('reads today in the time zone of the user', function () {
    $this->travelTo(CarbonImmutable::parse('2026-01-15T22:30:00Z'));
    $me = newUser();
    User::query()->whereKey($me['id'])->update(['time_zone' => 'America/New_York']);
    $thursday = createWorkout($me['token'], 'Jeudi', scheduledDay: 'Thursday');
    createWorkout($me['token'], 'Samedi', scheduledDay: 'Saturday');
    workoutSession($me['id'], $thursday['id'], CarbonImmutable::parse('2026-01-14T23:15:00Z'), 30);

    expect(api('GET', '/workouts/next', accessToken: $me['token'])->assertOk()->json('id'))->toBe($thursday['id']);
});

// Porté : Next_comes_back_to_the_same_workout_a_week_later_when_it_is_the_only_one
it('comes back to the same workout a week later when it is the only one', function () {
    $me = newUser();
    $thursday = createWorkout($me['token'], 'Jeudi', scheduledDay: 'Thursday');
    workoutSession($me['id'], $thursday['id'], CarbonImmutable::parse('2026-01-15T08:00:00Z'), 60);

    expect(api('GET', '/workouts/next', accessToken: $me['token'])->assertOk()->json('id'))->toBe($thursday['id']);
});

// Porté : Next_returns_204_without_scheduled_workout
it('returns 204 without a scheduled workout', function () {
    $me = newUser();
    createWorkout($me['token'], 'Sans jour');

    api('GET', '/workouts/next', accessToken: $me['token'])->assertNoContent();
});

// Ajouté (règle sans test) : à jour égal, le plus ancien ; programmes supprimés et programmes des autres ignorés.
it('picks the oldest of two workouts on the same day and ignores deleted ones and those of others', function () {
    $me = newUser();
    $other = newUser();
    $deleted = createWorkout($me['token'], 'Supprimé', scheduledDay: 'Thursday');
    api('DELETE', "/workouts/{$deleted['id']}", accessToken: $me['token'])->assertNoContent();
    createWorkout($other['token'], 'Autre', scheduledDay: 'Thursday', isPublic: true);
    $newer = createWorkout($me['token'], 'Récent', scheduledDay: 'Thursday');
    $older = createWorkout($me['token'], 'Ancien', scheduledDay: 'Thursday');
    Workout::query()->whereKey($older['id'])->toBase()->update(['created_at' => now()->subDays(5)]);
    Workout::query()->whereKey($deleted['id'])->toBase()->update(['created_at' => now()->subDays(9)]);

    expect(api('GET', '/workouts/next', accessToken: $me['token'])->assertOk()->json('id'))->toBe($older['id']);

    // Ancien fait aujourd'hui : le plus récent prend sa place pour aujourd'hui.
    workoutSession($me['id'], $older['id'], now()->subHours(2), 60);
    expect(api('GET', '/workouts/next', accessToken: $me['token'])->assertOk()->json('id'))->toBe($newer['id']);
});

// Ajouté : une séance encore en cours ne compte pas comme faite aujourd'hui.
it('does not skip a workout whose session today is still running', function () {
    $me = newUser();
    $thursday = createWorkout($me['token'], 'Jeudi', scheduledDay: 'Thursday');
    createWorkout($me['token'], 'Vendredi', scheduledDay: 'Friday');
    workoutSession($me['id'], $thursday['id'], now()->subHour(), null);

    expect(api('GET', '/workouts/next', accessToken: $me['token'])->assertOk()->json('id'))->toBe($thursday['id']);
});
