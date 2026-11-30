<?php

use App\Models\Exercise;
use Database\Seeders\ReferenceData;
use Illuminate\Testing\TestResponse;

/*
| GET /exercises (ExerciseListTests en C#). Chaque test isole ses exercices par un mot unique dans leur nom,
| utilisé comme recherche.
*/

/** @param  array{items: list<array<string, mixed>>}  $page */
function itemIds(array $page): array
{
    return array_column($page['items'], 'id');
}

function sortedIds(string ...$ids): array
{
    sort($ids);

    return $ids;
}

// Porté : Search_ignores_case_and_accents (3 cas)
it('ignores case and accents in the search ({0})', function (string $term) {
    $me = newUser();
    $token = uniqueSuffix();
    createExercise($me['token'], "Développé {$token} spécial");

    $mine = listExercises($me['token'], 'search='.rawurlencode("{$term} {$token}"));
    $catalog = listExercises($me['token'], 'search='.rawurlencode($term).'&scope=global&pageSize=100');

    expect(array_column($mine['items'], 'label'))->toBe(["Développé {$token} spécial"])
        ->and(array_column($catalog['items'], 'label'))->toContain('Développé couché');
})->with(['developpe', 'DÉVELOPPÉ', 'dEvElOpPe']);

// Porté : Search_treats_like_wildcards_literally
it('treats LIKE wildcards literally', function () {
    $me = newUser();
    $token = uniqueSuffix();
    createExercise($me['token'], "Tirage {$token}");

    expect(listExercises($me['token'], 'search='.rawurlencode("%{$token}_"))['items'])->toBe([]);
});

// Porté : Tag_filter_requires_all_tags
it('requires all the tags of the filter', function () {
    $me = newUser();
    $token = uniqueSuffix();
    $both = createExercise($me['token'], "A {$token}", [ReferenceData::TAG_CHEST, ReferenceData::TAG_TRICEPS]);
    createExercise($me['token'], "B {$token}", [ReferenceData::TAG_CHEST]);
    createExercise($me['token'], "C {$token}", [ReferenceData::TAG_TRICEPS, ReferenceData::TAG_SHOULDERS]);

    $result = listExercises($me['token'], "search={$token}&tagIds=".ReferenceData::TAG_CHEST.'&tagIds='.ReferenceData::TAG_TRICEPS);

    expect(itemIds($result))->toBe([$both['id']]);
});

// Porté : Each_scope_returns_the_expected_exercises
it('returns the expected exercises for each scope', function () {
    $this->withoutContractRequestChecks(); // tolérance testée, hors contrat : scope et sort sans tenir compte de la casse
    $me = newUser();
    $other = newUser();
    $admin = newUser(admin: true);
    $token = uniqueSuffix();
    $minePrivate = createExercise($me['token'], "Moi privé {$token}");
    $minePublic = createExercise($me['token'], "Moi public {$token}", isPublic: true);
    $otherPublic = createExercise($other['token'], "Autre public {$token}", isPublic: true);
    createExercise($other['token'], "Autre privé {$token}");
    $global = createExercise($admin['token'], "Global {$token}", isGlobal: true);

    $scope = fn (string $scope): array => sortedIds(...itemIds(listExercises($me['token'], "search={$token}&scope={$scope}&sort=alpha")));

    expect($scope('all'))->toBe(sortedIds($minePrivate['id'], $minePublic['id'], $otherPublic['id'], $global['id']))
        ->and($scope('mine'))->toBe(sortedIds($minePrivate['id'], $minePublic['id']))
        ->and($scope('global'))->toBe([$global['id']])
        ->and($scope('public'))->toBe(sortedIds($minePublic['id'], $otherPublic['id']))
        ->and($scope('PUBLIC'))->toBe(sortedIds($minePublic['id'], $otherPublic['id'])); // sans tenir compte de la casse
});

// Porté : Each_sort_orders_the_results
it('orders the results for each sort', function () {
    $this->withoutContractRequestChecks(); // tolérance testée, hors contrat : scope et sort sans tenir compte de la casse
    $me = newUser();
    $token = uniqueSuffix();
    $banana = createExercise($me['token'], "Banane {$token}", isPublic: true);
    $apple = createExercise($me['token'], "Abricot {$token}", isPublic: true);
    $cherry = createExercise($me['token'], "Cerise {$token}", isPublic: true);

    // Popularité : cerise 2 likes, banane 1, abricot 0.
    foreach ([newUser(), newUser()] as $liker) {
        api('PUT', "/exercises/{$cherry['id']}/like", accessToken: $liker['token'])->assertNoContent();
    }
    api('PUT', "/exercises/{$banana['id']}/like", accessToken: $me['token'])->assertNoContent();

    // Récence : dates de création forcées (l'horloge des tests est figée).
    foreach ([[$apple['id'], 3], [$banana['id'], 1], [$cherry['id'], 2]] as [$id, $days]) {
        Exercise::query()->whereKey($id)->toBase()->update(['created_at' => now()->subDays($days)]);
    }

    $sort = fn (?string $sort): array => itemIds(listExercises($me['token'], "search={$token}".($sort === null ? '' : "&sort={$sort}")));

    expect($sort(null))->toBe([$cherry['id'], $banana['id'], $apple['id']]) // popular par défaut
        ->and($sort('popular'))->toBe([$cherry['id'], $banana['id'], $apple['id']])
        ->and($sort('alpha'))->toBe([$apple['id'], $banana['id'], $cherry['id']])
        ->and($sort('recent'))->toBe([$banana['id'], $cherry['id'], $apple['id']])
        ->and($sort('Recent'))->toBe([$banana['id'], $cherry['id'], $apple['id']]);
});

// Porté : Pagination_returns_pages_and_total
it('returns pages and the total', function () {
    $me = newUser();
    $token = uniqueSuffix();
    foreach (range(1, 5) as $i) {
        createExercise($me['token'], "Ex {$i} {$token}");
    }

    $first = listExercises($me['token'], "search={$token}&sort=alpha&page=1&pageSize=2");
    $last = listExercises($me['token'], "search={$token}&sort=alpha&page=3&pageSize=2");

    expect($first['totalCount'])->toBe(5)
        ->and([$first['page'], $first['pageSize']])->toBe([1, 2])
        ->and(array_column($first['items'], 'label'))->toBe(["Ex 1 {$token}", "Ex 2 {$token}"])
        ->and(array_column($last['items'], 'label'))->toBe(["Ex 5 {$token}"]);
});

// Porté : List_item_has_the_expected_shape
it('gives list items the expected shape', function () {
    $me = newUser();
    $token = uniqueSuffix();
    $created = createExercise($me['token'], "Forme {$token}", [ReferenceData::TAG_TRICEPS, ReferenceData::TAG_CHEST], [ReferenceData::METRIC_WEIGHT]);
    api('PUT', "/exercises/{$created['id']}/like", accessToken: $me['token'])->assertNoContent();

    $items = listExercises($me['token'], "search={$token}")['items'];

    expect($items)->toHaveCount(1);
    $item = $items[0];
    expect(array_keys($item))->toBe(['id', 'label', 'difficulty', 'tags', 'metrics', 'imageUrl', 'likesCount', 'likedByMe', 'isGlobal', 'isPublic', 'isMine'])
        ->and(array_column($item['tags'], 'label'))->toBe(['Pectoraux', 'Triceps']) // triés par libellé
        ->and($item['tags'][0])->toBe(['id' => ReferenceData::TAG_CHEST, 'label' => 'Pectoraux', 'type' => 'Muscle'])
        ->and($item['metrics'])->toBe([['id' => ReferenceData::METRIC_WEIGHT, 'key' => 'weight', 'label' => 'Poids', 'unit' => 'kg']])
        ->and([$item['likesCount'], $item['likedByMe'], $item['isMine'], $item['isGlobal'], $item['isPublic']])->toBe([1, true, true, false, false])
        ->and($item['difficulty'])->toBe(2)
        ->and($item['imageUrl'])->toBeNull();
});

// Porté : Invalid_query_returns_400 (4 cas)
it('returns 400 for an invalid query ({0})', function (string $queryString) {
    $me = newUser();

    assertProblem(api('GET', "/exercises?{$queryString}", accessToken: $me['token']), 400);
})->with(['scope=inconnu', 'sort=hasard', 'pageSize=101', 'page=0']);

// Ajouté : une valeur numérique de scope ou de sort est refusée, comme en C#.
it('refuses numeric scope and sort values', function (string $queryString) {
    $me = newUser();

    $problem = assertProblem(api('GET', "/exercises?{$queryString}", accessToken: $me['token']), 400);
    expect(array_keys($problem['errors']))->toBe([explode('=', $queryString)[0]]);
})->with(['scope=1', 'sort=0']);

// Ajouté (règle sans test) : recherche vide ou faite seulement d'espaces = pas de recherche.
it('treats an empty or blank search as no search', function (string $search) {
    $me = newUser();
    createExercise($me['token'], 'Vide '.uniqueSuffix());

    $all = listExercises($me['token'], 'scope=mine');
    $searched = listExercises($me['token'], 'scope=mine&search='.rawurlencode($search));

    expect($searched['totalCount'])->toBe($all['totalCount'])->toBe(1);
})->with(['', '   ']);

// Ajouté (règle sans test) : espaces de début et de fin ignorés dans la recherche.
it('trims the search', function () {
    $me = newUser();
    $token = uniqueSuffix();
    createExercise($me['token'], "Rameur {$token}");

    expect(listExercises($me['token'], 'search='.rawurlencode("  {$token}  "))['totalCount'])->toBe(1);
});

// Ajouté (règle sans test) : 100 caractères de recherche et 10 tagIds au plus.
it('limits the search to 100 characters and the tag filter to 10 tags', function () {
    $me = newUser();
    $tags = array_map(fn (int $i): string => sprintf('00000000-0000-7000-8000-0004%08d', $i), range(1, 11));

    listExercises($me['token'], 'search='.str_repeat('é', 100));
    listExercises($me['token'], 'tagIds='.implode('&tagIds=', array_slice($tags, 0, 10)));
    $longSearch = assertProblem(api('GET', '/exercises?search='.str_repeat('a', 101), accessToken: $me['token']), 400);
    $tooManyTags = assertProblem(api('GET', '/exercises?tagIds='.implode('&tagIds=', $tags), accessToken: $me['token']), 400);
    $invalidTag = assertProblem(api('GET', '/exercises?tagIds=pas-un-guid', accessToken: $me['token']), 400);

    expect(array_keys($longSearch['errors']))->toBe(['search'])
        ->and($tooManyTags['errors'])->toBe(['tagIds' => ['10 libellés au maximum.']])
        ->and(array_keys($invalidTag['errors']))->toBe(['tagIds[0]']);
});

// Porté : List_runs_a_constant_number_of_sql_queries
it('runs a constant number of SQL queries', function () {
    $user = actingAsUser();
    $token = uniqueSuffix();
    $me = auth()->user();
    foreach (range(0, 11) as $i) {
        $exercise = Exercise::factory()->create(['label' => "N1 {$i} {$token}", 'created_by_user_id' => $me?->getAuthIdentifier()]);
        $exercise->tags()->attach([ReferenceData::TAG_CHEST, ReferenceData::TAG_BACK]);
        $exercise->metrics()->attach([ReferenceData::METRIC_WEIGHT, ReferenceData::METRIC_DURATION]);
        $exercise->likes()->create(['user_id' => $me?->getAuthIdentifier(), 'liked_at' => now()]);
    }

    $response = null;
    $queries = countQueries(function () use ($user, $token, &$response): void {
        $response = $user->getJson("/exercises?search={$token}&pageSize=50");
    });

    /** @var TestResponse $response */
    $items = $response->assertOk()->json('items');
    expect($items)->toHaveCount(12)
        ->and(array_unique(array_map(fn (array $item): int => count($item['tags']), $items)))->toBe([2])
        ->and(array_unique(array_column($items, 'likedByMe')))->toBe([true])
        ->and($queries)->toBe(2); // COUNT(*) + la page, quel que soit le nombre d'exercices
});

// Ajouté : le filtre tagIds ne compte pas de requête de plus.
it('filters by tags without extra SQL queries', function () {
    $user = actingAsUser();

    $queries = countQueries(fn () => $user->getJson('/exercises?tagIds='.ReferenceData::TAG_CHEST.'&tagIds='.ReferenceData::TAG_TRICEPS.'&search=a')->assertOk());

    expect($queries)->toBe(2);
});

// Ajouté : la liste exige un jeton, comme toute la bibliothèque.
it('requires a token', function (string $method, string $uri) {
    assertProblem(api($method, $uri), 401);
})->with([
    ['GET', '/exercises'],
    ['GET', '/tags'],
    ['GET', '/metrics'],
]);
