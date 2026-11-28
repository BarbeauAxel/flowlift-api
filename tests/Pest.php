<?php

use App\Auth\AuthTokens;
use App\Auth\Google\GoogleTokenVerifier;
use App\Enums\SetType;
use App\Models\PersonalAccessToken;
use App\Models\SessionExercise;
use App\Models\Set;
use App\Models\SetValue;
use App\Models\User;
use App\Models\WorkoutSession;
use App\Services\Storage\FileStorage;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceData;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Pest\Support\HigherOrderTapProxy;
use Tests\Support\FakeGoogleTokenVerifier;
use Tests\TestCase;

/*
| Tests de l'API : PostgreSQL réel (base flowlift_test), remis à zéro entre les tests, horloge figée
| (TestCase::FIXED_NOW).
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

// Concurrence réelle : sans transaction de test (les autres processus doivent voir les données) ; chaque test
// migre si besoin et supprime ce qu'il a créé.
pest()->extend(TestCase::class)->in('Concurrency');

require_once __DIR__.'/Support/concurrency.php';
require_once __DIR__.'/Support/sessions.php';

/** Le test courant (Pest 5 le renvoie enveloppé dans un HigherOrderTapProxy). */
function currentTest(): TestCase
{
    $current = test();

    /** @var TestCase */
    return $current instanceof HigherOrderTapProxy ? $current->target : $current;
}

/**
 * Client authentifié sans passer par /auth (jeton Sanctum simulé) : actingAsUser()->getJson('/me').
 * Sans argument, un nouvel utilisateur avec le rôle « user ». Le jeton porte les rôles de l'utilisateur, comme un
 * vrai jeton d'accès (« role:admin ») : jamais « * », qui accorderait toutes les permissions.
 */
function actingAsUser(?User $user = null): TestCase
{
    if ($user === null) {
        $user = User::factory()->create();
        $user->roles()->attach(ReferenceData::ROLE_USER);
    }

    $roles = $user->roles()->pluck('name')->map(fn (string $role): string => PersonalAccessToken::ROLE_ABILITY_PREFIX.$role)->all();
    Sanctum::actingAs($user, $roles, 'sanctum');

    return currentTest();
}

/** Mot de passe valide des tests (AuthApi.Password en C#). */
const TEST_PASSWORD = 'Motdepasse1';

/** Suffixe unique (TestData.Unique() en C#). */
function uniqueSuffix(): string
{
    return Str::lower(Str::random(10));
}

/**
 * Requête JSON, avec un jeton d'accès le cas échéant. Les guards sont oubliés avant chaque appel : sinon
 * l'utilisateur authentifié par une requête précédente du même test serait réutilisé.
 *
 * @param  array<string, mixed>  $data
 */
function api(string $method, string $uri, array $data = [], ?string $accessToken = null): TestResponse
{
    app('auth')->forgetGuards();
    $test = currentTest();
    $headers = $accessToken === null ? [] : ['Authorization' => 'Bearer '.$accessToken];

    return $test->json($method, $uri, $data, $headers);
}

/** POST /auth/register. */
function postRegister(string $email, string $username, string $password = TEST_PASSWORD): TestResponse
{
    return api('POST', '/auth/register', ['email' => $email, 'username' => $username, 'password' => $password]);
}

/**
 * Inscrit un utilisateur unique et renvoie ses jetons (RegisterAsync en C#).
 *
 * @return array{accessToken: string, accessTokenExpiresAt: string, refreshToken: string, refreshTokenExpiresAt: string, user: array{id: string, username: string, email: string}}
 */
function registerUser(?string $email = null, ?string $username = null): array
{
    $suffix = uniqueSuffix();
    $response = postRegister($email ?? "{$suffix}@example.com", $username ?? "user_{$suffix}")->assertCreated();

    /** @var array{accessToken: string, accessTokenExpiresAt: string, refreshToken: string, refreshTokenExpiresAt: string, user: array{id: string, username: string, email: string}} */
    return $response->json();
}

/** POST /auth/login. */
function postLogin(string $email, string $password = TEST_PASSWORD): TestResponse
{
    return api('POST', '/auth/login', ['email' => $email, 'password' => $password]);
}

/** POST /auth/refresh. */
function postRefresh(string $refreshToken): TestResponse
{
    return api('POST', '/auth/refresh', ['refreshToken' => $refreshToken]);
}

/** POST /auth/logout, avec un jeton d'accès le cas échéant. */
function postLogout(string $refreshToken, ?string $accessToken = null): TestResponse
{
    return api('POST', '/auth/logout', ['refreshToken' => $refreshToken], $accessToken);
}

/**
 * Routes protégées ajoutées uniquement dans les tests (AuthTestEndpointsStartupFilter en C#) : auth:sanctum et
 * la permission s'y appliquent comme sur une route de l'API.
 */
const TEST_ME_PATH = '/_test/auth/me';
const TEST_MANAGE_GLOBAL_PATH = '/_test/auth/manage-global';

function registerAuthTestRoutes(): void
{
    Route::middleware(['api', 'auth:sanctum'])->group(function (): void {
        Route::get(TEST_ME_PATH, fn (Request $request): array => ['id' => $request->user()?->getAuthIdentifier()]);
        Route::get(TEST_MANAGE_GLOBAL_PATH, fn (): string => 'ok')->middleware('permission:exercises.manage_global');
    });
}

/**
 * PUT multipart d'un fichier « file » (TestImages.UploadAsync en C#), avec un jeton d'accès.
 * Sans $field : aucun fichier, un champ texte « autre » à la place.
 */
function uploadImage(string $uri, string $bytes, string $accessToken, string $fileName = 'photo.bin', string $contentType = 'application/octet-stream', ?string $field = 'file'): TestResponse
{
    app('auth')->forgetGuards();
    $file = UploadedFile::fake()->createWithContent($fileName, $bytes)->mimeType($contentType);
    $data = $field === null ? ['autre' => 'x'] : [$field => $file];

    return currentTest()->withHeader('Authorization', 'Bearer '.$accessToken)->put($uri, $data, ['Accept' => 'application/json']);
}

/** Contenu d'un fichier du stockage des images (FlowliftApiFactory.StoredFile en C#). */
function storedFile(string $key): string
{
    return (string) Storage::disk(FileStorage::DISK)->get($key);
}

function storedFileExists(string $key): bool
{
    return Storage::disk(FileStorage::DISK)->exists($key);
}

/** Vérificateur Google simulé, lié dans le container pour le test courant. */
function fakeGoogle(): FakeGoogleTokenVerifier
{
    $fake = new FakeGoogleTokenVerifier;
    app()->instance(GoogleTokenVerifier::class, $fake);

    return $fake;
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
 * Vérifie que $callback échoue sur la contrainte PostgreSQL attendue (AssertViolatesAsync en C#), par son
 * SQLSTATE (23505 unicité, 23514 CHECK, 23503 clé étrangère) et, s'il est donné, son nom. Le callback tourne dans un point de
 * sauvegarde : l'échec n'interrompt pas la transaction du test.
 *
 * @param  Closure(): mixed  $callback
 */
function assertViolates(Closure $callback, string $sqlState, ?string $constraint = null): QueryException
{
    try {
        DB::transaction($callback);
    } catch (QueryException $exception) {
        preg_match('/constraint "([^"]+)"/', $exception->getMessage(), $match);
        expect($exception->errorInfo[0] ?? null)->toBe($sqlState, $exception->getMessage());
        if ($constraint !== null) {
            expect($match[1] ?? null)->toBe($constraint, $exception->getMessage());
        }

        return $exception;
    }

    throw new RuntimeException("La contrainte {$constraint} ({$sqlState}) n'a pas été violée.");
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

/**
 * Utilisateur avec un vrai jeton d'accès (CreateUserAsync, ou CreateAdminAsync avec $admin, en C#).
 *
 * @return array{id: string, username: string, token: string}
 */
function newUser(bool $admin = false): array
{
    $user = User::factory()->create();
    $user->roles()->attach($admin ? [ReferenceData::ROLE_USER, ReferenceData::ROLE_ADMIN] : [ReferenceData::ROLE_USER]);

    return ['id' => $user->id, 'username' => $user->username, 'token' => app(AuthTokens::class)->issue($user)->accessToken];
}

/**
 * POST /exercises (ExerciseApi.PostExerciseAsync en C#) : par défaut le libellé Pectoraux et la métrique Poids.
 *
 * @param  list<string>|null  $tagIds
 * @param  list<string>|null  $metricIds
 */
function postExercise(string $token, string $label, ?array $tagIds = null, ?array $metricIds = null, bool $isPublic = false, bool $isGlobal = false, int $difficulty = 2): TestResponse
{
    return api('POST', '/exercises', [
        'label' => $label,
        'difficulty' => $difficulty,
        'tagIds' => $tagIds ?? [ReferenceData::TAG_CHEST],
        'metricIds' => $metricIds ?? [ReferenceData::METRIC_WEIGHT],
        'isPublic' => $isPublic,
        'isGlobal' => $isGlobal,
    ], $token);
}

/**
 * Crée un exercice (201) et renvoie son détail (ExerciseApi.CreateExerciseAsync en C#).
 *
 * @param  list<string>|null  $tagIds
 * @param  list<string>|null  $metricIds
 * @return array<string, mixed>
 */
function createExercise(string $token, string $label, ?array $tagIds = null, ?array $metricIds = null, bool $isPublic = false, bool $isGlobal = false): array
{
    /** @var array<string, mixed> */
    return postExercise($token, $label, $tagIds, $metricIds, $isPublic, $isGlobal)->assertCreated()->json();
}

/** @return array<string, mixed> détail d'un exercice (200) */
function getExercise(string $token, string $id): array
{
    /** @var array<string, mixed> */
    return api('GET', "/exercises/{$id}", accessToken: $token)->assertOk()->json();
}

/** @return array{items: list<array<string, mixed>>, page: int, pageSize: int, totalCount: int} */
function listExercises(string $token, string $queryString): array
{
    /** @var array{items: list<array<string, mixed>>, page: int, pageSize: int, totalCount: int} */
    return api('GET', "/exercises?{$queryString}", accessToken: $token)->assertOk()->json();
}

/**
 * Crée un libellé (201) et le renvoie (ExerciseWriteTests.CreateTagAsync en C#).
 *
 * @return array{id: string, label: string, type: string, isGlobal: bool}
 */
function createTag(string $token, string $label, string $type = 'Other', bool $isGlobal = false): array
{
    /** @var array{id: string, label: string, type: string, isGlobal: bool} */
    return api('POST', '/tags', ['label' => $label, 'type' => $type, 'isGlobal' => $isGlobal], $token)->assertCreated()->json();
}

/**
 * Ligne de programme (WorkoutApi.Line en C#).
 *
 * @return array{id: string|null, exerciseId: string, targetSets: int|null, targetReps: int|null, restTimeSeconds: int|null}
 */
function line(string $exerciseId, ?int $sets = null, ?int $reps = null, ?int $rest = null, ?string $id = null): array
{
    return ['id' => $id, 'exerciseId' => $exerciseId, 'targetSets' => $sets, 'targetReps' => $reps, 'restTimeSeconds' => $rest];
}

/** @return list<array<string, mixed>> lignes par défaut : développé couché 4×8 (120 s) et squat sans objectif */
function defaultLines(): array
{
    return [line(ReferenceData::EXERCISE_BENCH_PRESS, 4, 8, 120), line(ReferenceData::EXERCISE_SQUAT)];
}

/**
 * POST /workouts (WorkoutApi.PostWorkoutAsync en C#).
 *
 * @param  list<array<string, mixed>>|null  $lines
 * @param  list<string>|null  $tagIds
 */
function postWorkout(string $token, string $name, ?array $lines = null, bool $isPublic = false, ?array $tagIds = null, ?string $scheduledDay = null, bool $isGlobal = false): TestResponse
{
    return api('POST', '/workouts', [
        'name' => $name, 'scheduledDay' => $scheduledDay, 'tagIds' => $tagIds, 'isPublic' => $isPublic, 'isGlobal' => $isGlobal,
        'exercises' => $lines ?? defaultLines(),
    ], $token);
}

/**
 * Crée un programme (201) et renvoie son détail.
 *
 * @param  list<array<string, mixed>>|null  $lines
 * @param  list<string>|null  $tagIds
 * @return array<string, mixed>
 */
function createWorkout(string $token, string $name, ?array $lines = null, bool $isPublic = false, ?array $tagIds = null, ?string $scheduledDay = null, bool $isGlobal = false): array
{
    /** @var array<string, mixed> */
    return postWorkout($token, $name, $lines, $isPublic, $tagIds, $scheduledDay, $isGlobal)->assertCreated()->json();
}

/**
 * PUT /workouts/{id} (remplacement complet).
 *
 * @param  list<array<string, mixed>>  $lines
 * @param  list<string>|null  $tagIds
 */
function putWorkout(string $token, string $id, string $name, array $lines, bool $isPublic = false, ?array $tagIds = null, ?string $scheduledDay = null): TestResponse
{
    return api('PUT', "/workouts/{$id}", ['name' => $name, 'scheduledDay' => $scheduledDay, 'tagIds' => $tagIds, 'isPublic' => $isPublic, 'exercises' => $lines], $token);
}

/** @return array<string, mixed> détail d'un programme (200) */
function getWorkout(string $token, string $id): array
{
    /** @var array<string, mixed> */
    return api('GET', "/workouts/{$id}", accessToken: $token)->assertOk()->json();
}

/** @return array{items: list<array<string, mixed>>, page: int, pageSize: int, totalCount: int} */
function listWorkouts(string $token, string $queryString): array
{
    /** @var array{items: list<array<string, mixed>>, page: int, pageSize: int, totalCount: int} */
    return api('GET', "/workouts?{$queryString}", accessToken: $token)->assertOk()->json();
}

/**
 * Séance d'un programme (terminée si $minutes est donné), avec des séries pesées [type, reps, kg] sur le développé
 * couché (WorkoutApi.Session en C#).
 *
 * @param  list<array{0: SetType, 1: int, 2: string}>  $sets
 */
function workoutSession(string $userId, string $workoutId, CarbonImmutable $startedAt, ?int $minutes, array $sets = []): WorkoutSession
{
    $session = WorkoutSession::factory()->create([
        'user_id' => $userId,
        'workout_id' => $workoutId,
        'started_at' => $startedAt,
        'ended_at' => $minutes === null ? null : $startedAt->addMinutes($minutes),
    ]);
    if ($sets !== []) {
        $line = SessionExercise::factory()->create(['workout_session_id' => $session->id, 'exercise_id' => ReferenceData::EXERCISE_BENCH_PRESS]);
        foreach ($sets as $index => [$type, $reps, $kg]) {
            $set = Set::factory()->create(['session_exercise_id' => $line->id, 'order' => $index + 1, 'type' => $type, 'reps' => $reps]);
            SetValue::factory()->create(['set_id' => $set->id, 'metric_id' => ReferenceData::METRIC_WEIGHT, 'value' => $kg]);
        }
    }

    return $session;
}
