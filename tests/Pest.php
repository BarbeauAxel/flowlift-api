<?php

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Pest\Support\HigherOrderTapProxy;
use Tests\Support\TestUser;
use Tests\TestCase;

/*
| Tests de l'API : PostgreSQL réel (base flowlift_test), remis à zéro entre les tests, horloge figée
| (TestCase::FIXED_NOW).
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature', 'Unit');

/**
 * Client authentifié (jeton Bearer Sanctum simulé) : actingAsUser()->getJson('/me').
 * Sans argument, un utilisateur de test non enregistré ; en phase L3, passer un App\Models\User.
 */
function actingAsUser(?Authenticatable $user = null): TestCase
{
    $current = test();
    /** @var TestCase $test Pest 5 renvoie le test courant enveloppé dans un HigherOrderTapProxy */
    $test = $current instanceof HigherOrderTapProxy ? $current->target : $current;
    Sanctum::actingAs($user ?? TestUser::make(), ['*'], 'sanctum');

    return $test;
}

/**
 * Nombre de requêtes SQL exécutées par $callback (tests anti-N+1).
 *
 * @param  Closure(): mixed  $callback
 */
function countQueries(Closure $callback): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    try {
        $callback();

        return count(DB::getQueryLog());
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }
}

/**
 * Vérifie qu'une réponse est un ProblemDetails (RFC 9457) complet, comme AssertProblemAsync en C#,
 * et renvoie son corps.
 *
 * @return array<string, mixed>
 */
function assertProblem(TestResponse $response, int $status, ?string $code = null): array
{
    $response->assertStatus($status);
    expect($response->headers->get('Content-Type'))->toBe('application/problem+json');

    /** @var array<string, mixed> $problem */
    $problem = $response->json();
    expect($problem['status'])->toBe($status)
        ->and($problem['title'] ?? null)->toBeString()->not->toBeEmpty()
        ->and($problem['traceId'] ?? null)->toBeString()->not->toBeEmpty()
        ->and($problem['requestId'] ?? null)->toBe($response->headers->get('X-Request-Id'))
        ->and($problem['instance'] ?? null)->toBeString();

    if ($status !== 429) { // ASP.NET Core ne fournit pas de « type » pour 429
        expect($problem['type'] ?? null)->toBeString()->not->toBeEmpty();
    }

    if ($code !== null) {
        expect($problem['code'] ?? null)->toBe($code);
    }

    return $problem;
}
