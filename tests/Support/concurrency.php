<?php

use App\Auth\AuthTokens;
use App\Models\PersonalAccessToken;
use App\Models\User;
use Database\Seeders\ReferenceData;
use Symfony\Component\Process\Process;

/*
| Concurrence réelle (tests/Concurrency) : données validées en base, requêtes lancées depuis des processus PHP
| séparés (tests/Support/http-worker.php), qui partent ensemble. Chargé par tests/Pest.php.
*/

/** @var list<string> Utilisateurs créés par le test de concurrence courant, supprimés par cleanUpConcurrency(). */
$GLOBALS['concurrencyUsers'] = [];

/** Prépare un test de concurrence : base migrée (même si ce test passe en premier), horloge réelle. */
function prepareConcurrency(): void
{
    currentTest()->artisan('migrate')->assertSuccessful();
    currentTest()->travelBack(); // les processus séparés lisent l'heure réelle : jetons émis à l'heure réelle
}

/** Utilisateur validé en base, suivi pour être supprimé à la fin du test. */
function concurrencyUser(): User
{
    $user = User::factory()->create();
    $user->roles()->attach(ReferenceData::ROLE_USER);
    $GLOBALS['concurrencyUsers'][] = $user->id;

    return $user;
}

function accessTokenFor(User $user): string
{
    return app(AuthTokens::class)->issue($user)->accessToken;
}

/** Supprime les utilisateurs du test (likes et refresh tokens en cascade ; jetons Sanctum à part). */
function cleanUpConcurrency(): void
{
    PersonalAccessToken::query()->whereIn('tokenable_id', $GLOBALS['concurrencyUsers'])->delete(); // polymorphe : sans cascade
    User::query()->whereIn('id', $GLOBALS['concurrencyUsers'])->delete();
    $GLOBALS['concurrencyUsers'] = [];
}

/**
 * Lance une requête par jeton, chacune dans son propre processus (sa connexion PostgreSQL), toutes en même temps.
 *
 * @param  list<string>  $tokens
 * @return list<int> statuts HTTP
 */
function parallelRequests(string $method, string $uri, array $tokens): array
{
    return array_column(parallelResponses($method, $uri, $tokens), 'status');
}

/**
 * Comme parallelRequests(), avec un corps JSON facultatif (le même pour toutes), et les réponses complètes.
 *
 * @param  list<string>  $tokens
 * @param  array<string, mixed>|null  $body
 * @return list<array{status: int, body: string}>
 */
function parallelResponses(string $method, string $uri, array $tokens, ?array $body = null): array
{
    $json = $body === null ? null : (string) json_encode($body);
    $startFile = sys_get_temp_dir().'/flowlift-start-'.bin2hex(random_bytes(8));
    /** @var array{host: string, port: string|int, database: string, username: string, password: string} $connection */
    $connection = config('database.connections.pgsql');
    $env = [
        'APP_ENV' => 'testing',
        'DB_CONNECTION' => 'pgsql',
        'DB_HOST' => (string) $connection['host'],
        'DB_PORT' => (string) $connection['port'],
        'DB_DATABASE' => (string) $connection['database'],
        'DB_USERNAME' => (string) $connection['username'],
        'DB_PASSWORD' => (string) $connection['password'],
        'CACHE_STORE' => 'array',
        'LOG_CHANNEL' => 'null',
    ];

    $processes = array_map(function (string $token) use ($method, $uri, $startFile, $env, $json): Process {
        $arguments = [PHP_BINARY, base_path('tests/Support/http-worker.php'), $method, $uri, $token, $startFile];
        if ($json !== null) {
            $arguments[] = $json;
        }
        $process = new Process($arguments, base_path(), $env, timeout: 60);
        $process->start();

        return $process;
    }, $tokens);

    try {
        foreach ($processes as $process) {
            $process->waitUntil(fn (): bool => str_contains($process->getOutput(), "ready\n"));
        }
        touch($startFile); // tous prêts : départ simultané

        return array_map(function (Process $process): array {
            $process->wait();
            if (preg_match('/status:(\d+)\nbody:([A-Za-z0-9+\/=]*)/', $process->getOutput(), $match) !== 1) {
                throw new RuntimeException("Processus sans réponse : {$process->getErrorOutput()}");
            }

            return ['status' => (int) $match[1], 'body' => (string) base64_decode($match[2], true)];
        }, $processes);
    } finally {
        @unlink($startFile);
    }
}
