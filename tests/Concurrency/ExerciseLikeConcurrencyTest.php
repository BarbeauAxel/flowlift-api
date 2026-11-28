<?php

use App\Auth\AuthTokens;
use App\Models\Exercise;
use App\Models\ExerciseLike;
use App\Models\PersonalAccessToken;
use App\Models\User;
use Database\Seeders\ReferenceData;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

/*
| Likes en parallèle RÉEL (ExerciseLikeTests.Twenty_parallel_likes_from_twenty_users_count_exactly_twenty en C#) :
| chaque requête part d'un processus PHP séparé, avec sa propre connexion PostgreSQL, et tous partent ensemble
| (barrière). Les données sont donc validées en base, hors de toute transaction de test, puis supprimées.
*/

/** @var list<string> Utilisateurs créés par le test courant (supprimés à la fin, likes et jetons en cascade). */
$GLOBALS['concurrencyUsers'] = [];

beforeEach(function () {
    $this->artisan('migrate')->assertSuccessful(); // base de test prête, même si ce test passe en premier
    $this->travelBack(); // les processus séparés lisent l'heure réelle : jetons émis à l'heure réelle
});

afterEach(function () {
    Exercise::withTrashed()->where('label', 'like', 'Populaire concurrent %')->forceDelete();
    PersonalAccessToken::query()->whereIn('tokenable_id', $GLOBALS['concurrencyUsers'])->delete(); // polymorphe : sans cascade
    User::query()->whereIn('id', $GLOBALS['concurrencyUsers'])->delete();
    $GLOBALS['concurrencyUsers'] = [];
});

/**
 * Lance une requête par jeton, chacune dans son propre processus, toutes en même temps.
 *
 * @param  list<string>  $tokens
 * @return list<int> statuts HTTP
 */
function parallelRequests(string $method, string $uri, array $tokens): array
{
    $startFile = sys_get_temp_dir().'/flowlift-start-'.bin2hex(random_bytes(8));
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

    $processes = array_map(function (string $token) use ($method, $uri, $startFile, $env): Process {
        $process = new Process([PHP_BINARY, base_path('tests/Support/http-worker.php'), $method, $uri, $token, $startFile], base_path(), $env, timeout: 60);
        $process->start();

        return $process;
    }, $tokens);

    try {
        foreach ($processes as $process) {
            $process->waitUntil(fn (string $type, string $output): bool => str_contains($process->getOutput(), "ready\n"));
        }
        touch($startFile); // tous prêts : départ simultané

        return array_map(function (Process $process): int {
            $process->wait();
            if (preg_match('/status:(\d+)/', $process->getOutput(), $match) !== 1) {
                throw new RuntimeException("Processus sans réponse : {$process->getErrorOutput()}");
            }

            return (int) $match[1];
        }, $processes);
    } finally {
        @unlink($startFile);
    }
}

// Porté : Twenty_parallel_likes_from_twenty_users_count_exactly_twenty
it('counts exactly twenty for twenty users liking in parallel, twice each', function () {
    $owner = User::factory()->create();
    $GLOBALS['concurrencyUsers'][] = $owner->id;
    $exercise = Exercise::factory()->create(['label' => 'Populaire concurrent '.uniqueSuffix(), 'is_public' => true, 'created_by_user_id' => $owner->id]);
    $exercise->tags()->attach(ReferenceData::TAG_CHEST);

    $tokens = [];
    foreach (range(1, 20) as $i) {
        $liker = User::factory()->create();
        $liker->roles()->attach(ReferenceData::ROLE_USER);
        $GLOBALS['concurrencyUsers'][] = $liker->id;
        $tokens[] = app(AuthTokens::class)->issue($liker)->accessToken;
    }

    // Chaque utilisateur like deux fois : 40 requêtes, 40 processus, en même temps.
    $likes = parallelRequests('PUT', "/exercises/{$exercise->id}/like", [...$tokens, ...$tokens]);

    expect(array_unique($likes))->toBe([204])
        ->and($likes)->toHaveCount(40)
        ->and(DB::table('exercises')->where('id', $exercise->id)->value('likes_count'))->toBe(20)
        ->and(ExerciseLike::query()->where('exercise_id', $exercise->id)->count())->toBe(20);

    $unlikes = parallelRequests('DELETE', "/exercises/{$exercise->id}/like", $tokens);

    expect(array_unique($unlikes))->toBe([204])
        ->and(DB::table('exercises')->where('id', $exercise->id)->value('likes_count'))->toBe(0)
        ->and(ExerciseLike::query()->where('exercise_id', $exercise->id)->count())->toBe(0);
});
