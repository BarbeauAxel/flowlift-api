<?php

use App\Models\SessionExercise;
use App\Models\Set;
use App\Models\WorkoutSession;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceData;

/*
| Deux PUT simultanés de la même NOUVELLE séance (le téléphone renvoie sa file d'attente), depuis des processus
| séparés qui partent ensemble : jamais de 500 ni de doublon. Le premier crée (201), l'autre obtient le même
| résultat (200, même corps). Les données sont validées en base, puis supprimées avec l'utilisateur (cascade).
*/

beforeEach(fn () => prepareConcurrency());

afterEach(fn () => cleanUpConcurrency());

it('never gives a 500 or a duplicate for concurrent PUTs of the same new session', function (int $copies) {
    $user = concurrencyUser();
    $token = accessTokenFor($user);
    $id = newId();
    $start = CarbonImmutable::now()->subHours(2)->startOfSecond();
    $body = sessionBody($start, $start->addHour(), [
        sessionLine(newId(), ReferenceData::EXERCISE_BENCH_PRESS, [sessionSet(newId(), 10, [kg(100)]), sessionSet(newId(), 8, [kg(80)])]),
        sessionLine(newId(), ReferenceData::EXERCISE_SQUAT, [sessionSet(newId(), 5, [kg(120)])]),
    ], tagIds: [ReferenceData::TAG_CHEST], feedback: 'File d\'attente');

    $responses = parallelResponses('PUT', "/sessions/{$id}", array_fill(0, $copies, $token), $body);

    $statuses = array_column($responses, 'status');
    sort($statuses);
    $details = array_map(fn (array $response): mixed => json_decode($response['body'], true), $responses);
    expect($statuses)->toBe([...array_fill(0, $copies - 1, 200), 201]) // un seul crée, aucun 500 ni 409
        ->and(array_unique(array_map('serialize', $details)))->toHaveCount(1) // tous obtiennent le même résultat
        ->and($details[0]['volumeKg'])->toBe(1640 + 600)
        ->and(WorkoutSession::query()->whereKey($id)->count())->toBe(1)
        ->and(SessionExercise::query()->where('workout_session_id', $id)->count())->toBe(2)
        ->and(Set::query()->whereHas('sessionExercise', fn ($line) => $line->where('workout_session_id', $id))->count())->toBe(3);
})->with([2, 8]);
