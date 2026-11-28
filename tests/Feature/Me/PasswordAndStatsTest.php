<?php

use App\Actions\Me\GetStats;
use App\Auth\Google\GoogleIdentity;
use App\Enums\SetType;
use App\Models\PersonalAccessToken;
use App\Models\SessionExercise;
use App\Models\Set;
use App\Models\SetValue;
use App\Models\User;
use App\Models\WorkoutSession;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceData;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/*
| PUT /me/password (PasswordTests) et GET /me/stats (StatsTests en C#).
*/

const NEW_PASSWORD = 'Nouveau2026';

function putPassword(?string $currentPassword, string $newPassword, string $accessToken, bool $withCurrent = true): TestResponse
{
    $body = ['newPassword' => $newPassword];
    if ($withCurrent) {
        $body = ['currentPassword' => $currentPassword] + $body;
    }

    return api('PUT', '/me/password', $body, $accessToken);
}

// Porté : Change_with_correct_current_password_revokes_old_sessions_and_returns_new_tokens
it('changes the password, revokes the old sessions and returns new tokens', function () {
    $auth = registerUser();
    $otherDevice = postLogin($auth['user']['email'])->assertOk()->json();

    $tokens = putPassword(TEST_PASSWORD, NEW_PASSWORD, $auth['accessToken'])->assertOk()->json();

    expect($tokens['user']['id'])->toBe($auth['user']['id'])
        ->and(array_keys($tokens))->toBe(['accessToken', 'accessTokenExpiresAt', 'refreshToken', 'refreshTokenExpiresAt', 'user']);
    assertProblem(postRefresh($auth['refreshToken']), 401);
    assertProblem(postRefresh($otherDevice['refreshToken']), 401);
    postRefresh($tokens['refreshToken'])->assertOk();
    assertProblem(postLogin($auth['user']['email']), 401);
    postLogin($auth['user']['email'], NEW_PASSWORD)->assertOk();
});

// Ajouté (écart documenté) : le changement supprime aussi tous les jetons d'accès Sanctum déjà émis.
it('also deletes every access token already issued', function () {
    $auth = registerUser();
    $otherDevice = postLogin($auth['user']['email'])->assertOk()->json();

    $tokens = putPassword(TEST_PASSWORD, NEW_PASSWORD, $auth['accessToken'])->assertOk()->json();

    assertProblem(api('GET', '/me', accessToken: $auth['accessToken']), 401);
    assertProblem(api('GET', '/me', accessToken: $otherDevice['accessToken']), 401);
    api('GET', '/me', accessToken: $tokens['accessToken'])->assertOk();
    expect(PersonalAccessToken::query()->count())->toBe(1);
});

// Porté : Change_with_wrong_or_missing_current_password_returns_401 (2 cas)
it('returns 401 for a wrong or missing current password ({0}) and revokes nothing', function (?string $currentPassword) {
    $auth = registerUser();

    assertProblem(putPassword($currentPassword, NEW_PASSWORD, $auth['accessToken']), 401, 'invalid_credentials');

    postRefresh($auth['refreshToken'])->assertOk(); // rien n'a été révoqué
    api('GET', '/me', accessToken: $auth['accessToken'])->assertOk();
})->with(['Mauvais1234', null]);

// Porté : Weak_new_password_returns_400
it('returns 400 for a weak new password', function () {
    $auth = registerUser();

    expect(assertProblem(putPassword(TEST_PASSWORD, 'faible', $auth['accessToken']), 400)['errors'])->toHaveKey('newPassword')
        ->and(assertProblem(putPassword(str_repeat('a', 129), NEW_PASSWORD, $auth['accessToken']), 400)['errors'])->toHaveKey('currentPassword');
});

// Porté : Google_only_account_can_set_a_password_without_current_password
it('lets a Google-only account set a password without a current password', function () {
    $google = fakeGoogle();
    $identity = new GoogleIdentity('g-'.uniqueSuffix(), uniqueSuffix().'@gmail.com', true);
    $auth = api('POST', '/auth/google', ['idToken' => $google->issue($identity), 'username' => 'g_'.uniqueSuffix()])->assertOk()->json();

    $tokens = putPassword(null, NEW_PASSWORD, $auth['accessToken'], withCurrent: false)->assertOk()->json();

    assertProblem(postRefresh($auth['refreshToken']), 401);
    postLogin($identity->email, NEW_PASSWORD)->assertOk();
    $me = api('GET', '/me', accessToken: $tokens['accessToken'])->json();
    expect($me['hasPassword'])->toBeTrue()
        ->and($me['googleLinked'])->toBeTrue();
});

// Ajouté (règle sans test) : la valeur de currentPassword est ignorée pour un compte Google seul.
it('ignores the current password of a Google-only account', function () {
    $google = fakeGoogle();
    $identity = new GoogleIdentity('g-'.uniqueSuffix(), uniqueSuffix().'@gmail.com', true);
    $auth = api('POST', '/auth/google', ['idToken' => $google->issue($identity), 'username' => 'g_'.uniqueSuffix()])->assertOk()->json();

    putPassword('nimporte_quoi', NEW_PASSWORD, $auth['accessToken'])->assertOk();

    expect(User::query()->findOrFail($auth['user']['id'])->password_hash)->not->toBeNull();
});

/**
 * Séance de $userId commencée à $startedAt, terminée après $minutes (null : en cours), avec des lignes
 * [exerciseId, [[type, reps, kg] | [metricId => valeur]…]].
 *
 * @param  list<array{0: string, 1: list<array<int|string, mixed>>}>  $lines
 */
function statsSession(string $userId, CarbonImmutable $startedAt, ?int $minutes, array $lines): void
{
    $session = WorkoutSession::factory()->create([
        'user_id' => $userId,
        'started_at' => $startedAt,
        'ended_at' => $minutes === null ? null : $startedAt->addMinutes($minutes),
    ]);
    foreach ($lines as $order => [$exerciseId, $sets]) {
        $line = SessionExercise::factory()->create(['workout_session_id' => $session->id, 'exercise_id' => $exerciseId, 'order' => $order + 1]);
        foreach ($sets as $index => $set) {
            $isWeighted = array_is_list($set);
            $model = Set::factory()->create([
                'session_exercise_id' => $line->id,
                'order' => $index + 1,
                'type' => $isWeighted ? $set[0] : SetType::Normal,
                'reps' => $isWeighted ? $set[1] : null,
            ]);
            $values = $isWeighted ? [ReferenceData::METRIC_WEIGHT => $set[2]] : $set;
            foreach ($values as $metricId => $value) {
                SetValue::factory()->create(['set_id' => $model->id, 'metric_id' => $metricId, 'value' => $value]);
            }
        }
    }
}

// Porté : Stats_count_finished_sessions_only_and_exclude_warmups_from_volume
it('counts finished sessions only and excludes warmups from the volume', function () {
    $auth = registerUser();
    $other = registerUser();
    $start = now()->subDays(3);

    // Terminée, 1 h : 10×100 + 8×80 (dégressive) = 1640 kg ; échauffement, série sans reps et gainage exclus.
    statsSession($auth['user']['id'], $start, 60, [
        [ReferenceData::EXERCISE_BENCH_PRESS, [[SetType::Warmup, 10, 40], [SetType::Normal, 10, 100], [SetType::Drop, 8, 80], [SetType::Normal, null, 100]]],
        [ReferenceData::EXERCISE_PLANK, [[ReferenceData::METRIC_DURATION => 60]]],
    ]);
    // Terminée, 30 min : 5×100 = 500 kg (série à l'échec comptée).
    statsSession($auth['user']['id'], $start->addDay(), 30, [[ReferenceData::EXERCISE_SQUAT, [[SetType::Failure, 5, 100]]]]);
    // En cours : exclue.
    statsSession($auth['user']['id'], $start->addDays(2), null, [[ReferenceData::EXERCISE_SQUAT, [[SetType::Normal, 10, 100]]]]);
    // Séance d'un autre utilisateur : exclue.
    statsSession($other['user']['id'], $start, 120, [[ReferenceData::EXERCISE_SQUAT, [[SetType::Normal, 10, 200]]]]);

    expect(api('GET', '/me/stats', accessToken: $auth['accessToken'])->assertOk()->json())
        ->toBe(['sessionsCount' => 2, 'totalDurationSeconds' => 5400, 'totalVolumeKg' => 2140]);
});

// Porté : Stats_are_zero_without_sessions
it('returns zero stats without sessions', function () {
    $auth = registerUser();

    expect(api('GET', '/me/stats', accessToken: $auth['accessToken'])->assertOk()->json())
        ->toBe(['sessionsCount' => 0, 'totalDurationSeconds' => 0, 'totalVolumeKg' => 0]);
});

// Ajouté : une seule requête SQL agrégée (hors authentification), volume décimal en nombre JSON.
it('computes the stats in a single SQL query with a decimal volume', function () {
    $auth = registerUser();
    statsSession($auth['user']['id'], now()->subDay(), 90, [[ReferenceData::EXERCISE_SQUAT, [[SetType::Normal, 3, 82.5], [SetType::Normal, 1, 0.125]]]]);
    $user = User::query()->findOrFail($auth['user']['id']);

    $queries = countQueries(fn () => app(GetStats::class)->handle($user));

    expect($queries)->toBe(1);
    $response = api('GET', '/me/stats', accessToken: $auth['accessToken']);
    expect($response->json())->toBe(['sessionsCount' => 1, 'totalDurationSeconds' => 5400, 'totalVolumeKg' => 247.625])
        ->and($response->getContent())->toContain('"totalVolumeKg":247.625');
    DB::flushQueryLog();
});
