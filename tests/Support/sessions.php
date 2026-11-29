<?php

use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceData;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/*
| Corps de PUT /sessions/{id}, comme les enverrait l'appli (elle génère les Id) : SessionApi en C#. Chargé par
| tests/Pest.php.
*/

function newId(): string
{
    return (string) Str::uuid();
}

/** @return array{metricId: string, value: int|float} */
function metricValue(string $metricId, int|float $value): array
{
    return ['metricId' => $metricId, 'value' => $value];
}

/** @return array{metricId: string, value: int|float} */
function kg(int|float $value): array
{
    return metricValue(ReferenceData::METRIC_WEIGHT, $value);
}

/**
 * Série (Normal par défaut).
 *
 * @param  list<array{metricId: string, value: int|float}>  $values
 * @return array<string, mixed>
 */
function sessionSet(string $id, ?int $reps, array $values = [], string $type = 'Normal'): array
{
    return ['id' => $id, 'type' => $type, 'reps' => $reps, 'values' => $values];
}

/**
 * Exercice de séance.
 *
 * @param  list<array<string, mixed>>  $sets
 * @param  list<string>|null  $tagIds
 * @return array<string, mixed>
 */
function sessionLine(string $id, string $exerciseId, array $sets = [], ?array $tagIds = null): array
{
    return ['id' => $id, 'exerciseId' => $exerciseId, 'feedback' => null, 'tagIds' => $tagIds, 'sets' => $sets];
}

/**
 * Corps complet d'une séance.
 *
 * @param  list<array<string, mixed>>  $exercises
 * @param  list<string>|null  $tagIds
 * @return array<string, mixed>
 */
function sessionBody(CarbonImmutable $startedAt, ?CarbonImmutable $endedAt, array $exercises, ?string $workoutId = null, ?string $name = null, ?array $tagIds = null, ?string $feedback = null): array
{
    return [
        'workoutId' => $workoutId, 'name' => $name,
        'startedAt' => $startedAt->toIso8601String(), 'endedAt' => $endedAt?->toIso8601String(),
        'feedback' => $feedback, 'tagIds' => $tagIds, 'exercises' => $exercises,
    ];
}

/**
 * Séance terminée d'une heure : développé couché 2 séries (10×100, 8×80) = 1640 kg.
 *
 * @return array<string, mixed>
 */
function benchSession(CarbonImmutable $startedAt, ?string $workoutId = null): array
{
    return sessionBody($startedAt, $startedAt->addHour(), [
        sessionLine(newId(), ReferenceData::EXERCISE_BENCH_PRESS, [sessionSet(newId(), 10, [kg(100)]), sessionSet(newId(), 8, [kg(80)])]),
    ], $workoutId);
}

/** @param  array<string, mixed>  $body */
function putSession(string $token, string $id, array $body): TestResponse
{
    return api('PUT', "/sessions/{$id}", $body, $token);
}

/**
 * Synchronise (201 ou 200) et renvoie le détail.
 *
 * @param  array<string, mixed>  $body
 * @return array<string, mixed>
 */
function syncSession(string $token, array $body, ?string $id = null): array
{
    $response = putSession($token, $id ?? newId(), $body);
    expect($response->status())->toBeIn([200, 201], (string) $response->getContent());

    /** @var array<string, mixed> */
    return $response->json();
}

/** @return array{items: list<array<string, mixed>>, page: int, pageSize: int, totalCount: int} */
function listSessions(string $token, string $queryString = ''): array
{
    /** @var array{items: list<array<string, mixed>>, page: int, pageSize: int, totalCount: int} */
    return api('GET', '/sessions'.($queryString === '' ? '' : "?{$queryString}"), accessToken: $token)->assertOk()->json();
}

/**
 * Requêtes SQL d'écriture (INSERT, UPDATE, DELETE) exécutées par $callback.
 *
 * @param  Closure(): mixed  $callback
 * @return list<string>
 */
function writeQueries(Closure $callback): array
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    try {
        $callback();

        return array_values(array_filter(
            array_map(fn (array $query): string => (string) $query['query'], DB::getQueryLog()),
            fn (string $sql): bool => preg_match('/^\s*(insert|update|delete)\b/i', $sql) === 1,
        ));
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }
}
