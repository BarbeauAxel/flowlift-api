<?php

use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceData;

/*
| Paramètres de requête du contrat : chaque paramètre est envoyé sous le nom EXACT écrit dans docs/openapi.json,
| et son effet est vérifié (le résultat change par rapport à l'appel sans lui). Un paramètre renommé dans le
| contrat, ou ignoré par l'API, fait échouer le test.
|
| Chaque opération du contrat qui a des paramètres de requête doit avoir ses sondes ici (premier test).
*/

/**
 * Paramètres de requête d'une opération, tels qu'écrits dans docs/openapi.json.
 *
 * @return array<string, array<string, mixed>> nom → paramètre
 */
function documentedQuery(string $operation): array
{
    static $paths = null;
    if ($paths === null) {
        $document = json_decode((string) file_get_contents(base_path('docs/openapi.json')), true, flags: JSON_THROW_ON_ERROR);
        $paths = $document['paths'];
    }

    [$method, $path] = explode(' ', $operation, 2);
    $parameters = [];
    foreach ($paths[$path][strtolower($method)]['parameters'] ?? [] as $parameter) {
        if ($parameter['in'] === 'query') {
            $parameters[$parameter['name']] = $parameter;
        }
    }

    return $parameters;
}

/** @return list<string> opérations du contrat qui ont des paramètres de requête */
function operationsWithQuery(): array
{
    $document = json_decode((string) file_get_contents(base_path('docs/openapi.json')), true, flags: JSON_THROW_ON_ERROR);
    $operations = [];
    foreach ($document['paths'] as $path => $methods) {
        foreach (array_keys($methods) as $method) {
            if (documentedQuery(strtoupper($method).' '.$path) !== []) {
                $operations[] = strtoupper($method).' '.$path;
            }
        }
    }

    return $operations;
}

/**
 * URL de l'opération avec ces paramètres, qui doivent TOUS être documentés sous ce nom. Un tableau se répète sans
 * crochets (style form, explode), comme le contrat le décrit.
 *
 * @param  array<string, string|int|list<string>>  $query
 */
function contractUrl(string $operation, array $query = []): string
{
    $documented = documentedQuery($operation);
    $pairs = [];
    foreach ($query as $name => $value) {
        expect(array_key_exists($name, $documented))->toBeTrue("« {$name} » n'est pas un paramètre documenté de {$operation}");
        if (($documented[$name]['schema']['type'] ?? null) === 'array') {
            expect($documented[$name]['explode'] ?? false)->toBeTrue()->and($documented[$name]['style'] ?? null)->toBe('form');
        }
        foreach ((array) $value as $item) {
            $pairs[] = rawurlencode($name).'='.rawurlencode((string) $item);
        }
    }

    $path = explode(' ', $operation, 2)[1];

    return $path.($pairs === [] ? '' : '?'.implode('&', $pairs));
}

/**
 * Appelle l'opération (GET, 200) et renvoie le JSON.
 *
 * @param  array<string, string|int|list<string>>  $query
 */
function getWithQuery(string $operation, string $token, array $query = []): mixed
{
    return api('GET', contractUrl($operation, $query), accessToken: $token)->assertOk()->json();
}

/** Sondes par opération : les noms de paramètres couverts. */
const QUERY_PROBES = [
    'GET /auth/username-available' => ['username'],
    'GET /exercises' => ['search', 'tagIds', 'scope', 'sort', 'page', 'pageSize'],
    'GET /me/measurements' => ['type', 'from', 'to'],
    'GET /sessions' => ['status', 'from', 'to', 'workoutId', 'page', 'pageSize'],
    'GET /sessions/calendar' => ['month'],
    'GET /tags' => ['type'],
    'GET /workouts' => ['search', 'tagIds', 'scope', 'sort', 'page', 'pageSize'],
];

it('covers every documented query parameter of every operation', function () {
    $documented = [];
    foreach (operationsWithQuery() as $operation) {
        $documented[$operation] = array_keys(documentedQuery($operation));
    }
    ksort($documented);

    expect($documented)->toBe(QUERY_PROBES);
});

it('reads username as documented on GET /auth/username-available', function () {
    $taken = registerUser()['user']['username'];
    $operation = 'GET /auth/username-available';

    expect(api('GET', contractUrl($operation, ['username' => $taken]))->assertOk()->json('available'))->toBeFalse()
        ->and(api('GET', contractUrl($operation, ['username' => 'libre_'.uniqueSuffix()]))->assertOk()->json('available'))->toBeTrue();
    assertProblem(api('GET', contractUrl($operation)), 400); // obligatoire : il est donc bien lu sous ce nom
});

it('reads search, tagIds, scope, sort, page and pageSize as documented on GET /exercises', function () {
    $operation = 'GET /exercises';
    $me = newUser();
    $token = uniqueSuffix();
    $tag = createTag($me['token'], "Sonde {$token}");
    $alpha = createExercise($me['token'], "Alpha {$token}");
    $this->travel(1)->seconds();
    $zeta = createExercise($me['token'], "Zeta {$token}", [$tag['id']]);
    $ids = fn (array $query): array => array_column(getWithQuery($operation, $me['token'], $query)['items'], 'id');

    expect(getWithQuery($operation, $me['token'])['totalCount'])->toBeGreaterThan(2) // catalogue officiel compris
        ->and($ids(['search' => $token]))->toBe([$alpha['id'], $zeta['id']])
        ->and($ids(['search' => $token, 'tagIds' => [$tag['id']]]))->toBe([$zeta['id']])
        ->and($ids(['search' => $token, 'tagIds' => [$tag['id'], ReferenceData::TAG_CHEST]]))->toBe([]) // répété : tous ces libellés
        ->and(getWithQuery($operation, $me['token'], ['scope' => 'mine'])['totalCount'])->toBe(2)
        ->and($ids(['search' => $token, 'sort' => 'recent']))->toBe([$zeta['id'], $alpha['id']])
        ->and(getWithQuery($operation, $me['token'], ['search' => $token, 'page' => 2, 'pageSize' => 1]))
        ->toMatchArray(['page' => 2, 'pageSize' => 1, 'totalCount' => 2, 'items' => [getWithQuery($operation, $me['token'], ['search' => $token])['items'][1]]]);
});

it('reads search, tagIds, scope, sort, page and pageSize as documented on GET /workouts', function () {
    $operation = 'GET /workouts';
    $me = newUser();
    $other = newUser();
    $token = uniqueSuffix();
    createWorkout($me['token'], 'Autre programme');
    $alpha = createWorkout($me['token'], "Alpha {$token}");
    $this->travel(1)->seconds();
    $zeta = createWorkout($me['token'], "Zeta {$token}", tagIds: [ReferenceData::TAG_BACK]);
    $public = createWorkout($other['token'], "Public {$token}", isPublic: true);
    $ids = fn (array $query): array => array_column(getWithQuery($operation, $me['token'], $query)['items'], 'id');

    expect(getWithQuery($operation, $me['token'])['totalCount'])->toBe(3)
        ->and($ids(['search' => $token]))->toBe([$zeta['id'], $alpha['id']]) // recent par défaut
        ->and($ids(['search' => $token, 'tagIds' => [ReferenceData::TAG_BACK]]))->toBe([$zeta['id']])
        ->and($ids(['search' => $token, 'scope' => 'public']))->toBe([$public['id']])
        ->and($ids(['search' => $token, 'sort' => 'alpha']))->toBe([$alpha['id'], $zeta['id']])
        ->and(getWithQuery($operation, $me['token'], ['search' => $token, 'page' => 2, 'pageSize' => 1]))
        ->toMatchArray(['page' => 2, 'pageSize' => 1, 'totalCount' => 2]);
    expect(array_column(getWithQuery($operation, $me['token'], ['search' => $token, 'page' => 2, 'pageSize' => 1])['items'], 'id'))->toBe([$alpha['id']]);
});

it('reads type, from and to as documented on GET /me/measurements', function () {
    $operation = 'GET /me/measurements';
    $me = newUser();
    $at = fn (int $hours): string => now()->subHours($hours)->toIso8601String();
    foreach ([['Weight', 80, 48], ['Weight', 81, 24], ['Height', 180, 24]] as [$type, $value, $hours]) {
        api('POST', '/me/measurements', ['type' => $type, 'value' => $value, 'measuredAt' => $at($hours)], $me['token'])->assertCreated();
    }
    $values = fn (array $query): array => array_column(getWithQuery($operation, $me['token'], $query), 'value');
    $middle = now()->subHours(36)->toIso8601String();

    expect($values(['type' => 'Weight']))->toBe([80, 81])
        ->and($values(['type' => 'Height']))->toBe([180])
        ->and($values(['type' => 'Weight', 'from' => $middle]))->toBe([81])
        ->and($values(['type' => 'Weight', 'to' => $middle]))->toBe([80]);
    assertProblem(api('GET', contractUrl($operation), accessToken: $me['token']), 400); // type obligatoire
});

it('reads type as documented on GET /tags', function () {
    $operation = 'GET /tags';
    $me = newUser();
    $equipment = createTag($me['token'], 'Sangle '.uniqueSuffix(), 'Equipment');
    $types = fn (array $query): array => array_values(array_unique(array_column(getWithQuery($operation, $me['token'], $query), 'type')));

    expect($types([]))->toBe(['Muscle', 'Equipment'])
        ->and($types(['type' => 'Equipment']))->toBe(['Equipment'])
        ->and(array_column(getWithQuery($operation, $me['token'], ['type' => 'Equipment']), 'id'))->toBe([$equipment['id']]);
});

it('reads status, from, to, workoutId, page and pageSize as documented on GET /sessions', function () {
    $operation = 'GET /sessions';
    $me = newUser();
    $workout = createWorkout($me['token'], 'Programme');
    $old = syncSession($me['token'], benchSession(now()->subDays(10)));
    $recent = syncSession($me['token'], benchSession(now()->subDays(2), $workout['id']));
    $running = syncSession($me['token'], sessionBody(now()->subMinutes(20), null, []));
    $ids = fn (array $query): array => array_column(getWithQuery($operation, $me['token'], $query)['items'], 'id');
    $middle = now()->subDays(5)->toIso8601String();

    expect($ids([]))->toBe([$recent['id'], $old['id']])
        ->and($ids(['status' => 'inProgress']))->toBe([$running['id']])
        ->and($ids(['from' => $middle]))->toBe([$recent['id']])
        ->and($ids(['to' => $middle]))->toBe([$old['id']])
        ->and($ids(['workoutId' => $workout['id']]))->toBe([$recent['id']])
        ->and($ids(['page' => 2, 'pageSize' => 1]))->toBe([$old['id']]);
});

it('reads month as documented on GET /sessions/calendar', function () {
    $operation = 'GET /sessions/calendar';
    $me = newUser();
    $session = syncSession($me['token'], benchSession(CarbonImmutable::parse('2026-01-13T10:00:00+00:00')));

    expect(getWithQuery($operation, $me['token'], ['month' => '2026-01']))->toBe([
        ['date' => '2026-01-13', 'sessions' => [['id' => $session['id'], 'name' => $session['name']]]],
    ])
        ->and(getWithQuery($operation, $me['token'], ['month' => '2025-12']))->toBe([]);
    assertProblem(api('GET', contractUrl($operation), accessToken: $me['token']), 400); // month obligatoire
});
