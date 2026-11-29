<?php

use App\Auth\FriendCodeGenerator;
use App\Models\User;
use Database\Seeders\ReferenceData;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/*
| GET et PATCH /me (MeProfileTests en C#, et le test du fuseau de SessionReadTests).
*/

/** PATCH /me avec un corps JSON brut (pour distinguer « absent » de « null »). */
function patchMe(string $json, string $accessToken): TestResponse
{
    app('auth')->forgetGuards();

    return currentTest()->call('PATCH', '/me', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_AUTHORIZATION' => 'Bearer '.$accessToken,
    ], $json);
}

// Porté : Get_me_returns_the_full_profile
it('returns the full profile', function () {
    $auth = registerUser();
    $token = $auth['accessToken'];
    api('POST', '/me/measurements', ['type' => 'Weight', 'value' => 80.5, 'measuredAt' => now()->subDays(2)->toIso8601String()], $token)->assertCreated();
    api('POST', '/me/measurements', ['type' => 'Weight', 'value' => 79.9, 'measuredAt' => now()->subDay()->toIso8601String()], $token)->assertCreated();

    $me = api('GET', '/me', accessToken: $token)->assertOk()->json();

    expect(array_keys($me))->toBe(['id', 'username', 'email', 'birthDate', 'weeklyGoal', 'timeZone', 'friendCode', 'avatarUrl', 'hasPassword', 'googleLinked', 'roles', 'createdAt', 'latestWeight', 'latestHeight'])
        ->and($me['id'])->toBe($auth['user']['id'])
        ->and($me['username'])->toBe($auth['user']['username'])
        ->and($me['email'])->toBe($auth['user']['email'])
        ->and($me['birthDate'])->toBeNull()
        ->and($me['weeklyGoal'])->toBe(3)
        ->and($me['timeZone'])->toBe('Europe/Paris')
        ->and($me['friendCode'])->toMatch('/^['.FriendCodeGenerator::ALPHABET.']{10}$/')
        ->and($me['avatarUrl'])->toBeNull()
        ->and($me['hasPassword'])->toBeTrue()
        ->and($me['googleLinked'])->toBeFalse()
        ->and($me['roles'])->toBe(['user'])
        ->and($me['createdAt'])->toBe('2026-01-15T10:30:00+00:00')
        ->and($me['latestWeight']['value'])->toBe(79.9)
        ->and($me['latestHeight'])->toBeNull();
});

// Ajouté (règle sans test) : départage de latestWeight à measuredAt égal (la plus récemment créée).
it('breaks a latestWeight tie on measuredAt with the most recently created', function () {
    $auth = registerUser();
    $at = now()->subDay()->toIso8601String();
    api('POST', '/me/measurements', ['type' => 'Weight', 'value' => 80, 'measuredAt' => $at], $auth['accessToken'])->assertCreated();
    $this->travel(1)->second();
    $second = api('POST', '/me/measurements', ['type' => 'Weight', 'value' => 81, 'measuredAt' => $at], $auth['accessToken'])->json();
    api('POST', '/me/measurements', ['type' => 'Height', 'value' => 180, 'measuredAt' => $at], $auth['accessToken'])->assertCreated();

    $me = api('GET', '/me', accessToken: $auth['accessToken'])->json();

    expect($me['latestWeight'])->toBe($second)
        ->and($me['latestHeight']['value'])->toBe(180);
});

// Ajouté : les rôles sont triés par ordre alphabétique.
it('sorts the roles alphabetically', function () {
    $auth = registerUser();
    User::query()->findOrFail($auth['user']['id'])->roles()->attach(ReferenceData::ROLE_ADMIN);

    expect(api('GET', '/me', accessToken: $auth['accessToken'])->json('roles'))->toBe(['admin', 'user']);
});

// Porté : Patch_changes_only_the_fields_provided
it('changes only the fields provided', function () {
    $auth = registerUser();
    patchMe('{"birthDate":"1992-04-03","weeklyGoal":4}', $auth['accessToken'])->assertOk();

    $me = patchMe('{"weeklyGoal":5}', $auth['accessToken'])->assertOk()->json();

    expect($me['weeklyGoal'])->toBe(5)
        ->and($me['birthDate'])->toBe('1992-04-03')
        ->and($me['username'])->toBe($auth['user']['username']);
});

// Ajouté : un corps vide {} est accepté et ne change rien.
it('accepts an empty body and changes nothing', function () {
    $auth = registerUser();
    $before = api('GET', '/me', accessToken: $auth['accessToken'])->json();

    expect(patchMe('{}', $auth['accessToken'])->assertOk()->json())->toBe($before);
});

// Porté : Patch_with_explicit_null_birth_date_clears_it
it('clears the birth date with an explicit null', function () {
    $auth = registerUser();
    patchMe('{"birthDate":"1992-04-03"}', $auth['accessToken'])->assertOk();

    expect(patchMe('{"birthDate":null}', $auth['accessToken'])->assertOk()->json('birthDate'))->toBeNull();
});

// Porté : Patch_username_keeps_case_and_allows_changing_the_case_of_its_own
it('keeps the username case and allows changing the case of its own', function () {
    $auth = registerUser();
    $upper = strtoupper($auth['user']['username']);

    expect(patchMe(json_encode(['username' => $upper]) ?: '', $auth['accessToken'])->assertOk()->json('username'))->toBe($upper);
});

// Porté : Patch_username_taken_by_someone_else_with_different_case_returns_409
it('returns 409 for a username taken by someone else with a different case', function () {
    $auth = registerUser();
    $other = registerUser();

    assertProblem(patchMe(json_encode(['username' => strtoupper($other['user']['username'])]) ?: '', $auth['accessToken']), 409, 'username_taken');
});

// Porté : Patch_with_invalid_values_returns_400 (7 cas)
it('returns 400 for the invalid PATCH {0}', function (string $json, string $field) {
    $auth = registerUser();

    expect(assertProblem(patchMe($json, $auth['accessToken']), 400)['errors'])->toHaveKey($field);
})->with([
    ['{"weeklyGoal":0}', 'weeklyGoal'],
    ['{"weeklyGoal":8}', 'weeklyGoal'],
    ['{"weeklyGoal":null}', 'weeklyGoal'],
    ['{"username":"_bad"}', 'username'],
    ['{"username":null}', 'username'],
    ['{"birthDate":"1899-12-31"}', 'birthDate'],
    'lendemain de FixedNow' => ['{"birthDate":"2026-01-16"}', 'birthDate'],
]);

// Ajouté (règle sans test) : une date de naissance égale à aujourd'hui (UTC) est acceptée, comme 1900-01-01.
it('accepts a birth date of today and of 1900-01-01', function () {
    $auth = registerUser();

    expect(patchMe('{"birthDate":"2026-01-15"}', $auth['accessToken'])->assertOk()->json('birthDate'))->toBe('2026-01-15')
        ->and(patchMe('{"birthDate":"1900-01-01"}', $auth['accessToken'])->assertOk()->json('birthDate'))->toBe('1900-01-01');
    expect(assertProblem(patchMe('{"birthDate":"15/01/2026"}', $auth['accessToken']), 400)['errors'])->toHaveKey('birthDate')
        ->and(assertProblem(patchMe('{"weeklyGoal":"4"}', $auth['accessToken']), 400)['errors'])->toHaveKey('weeklyGoal');
});

// Porté : Me_routes_require_authentication
it('requires authentication on /me routes', function () {
    assertProblem(api('GET', '/me'), 401);
});

// Porté : Patch_with_own_unchanged_username_succeeds
it('accepts its own unchanged username', function () {
    $auth = registerUser();

    patchMe(json_encode(['username' => $auth['user']['username']]) ?: '', $auth['accessToken'])->assertOk();
});

// Porté : Time_zone_is_validated_and_returned_by_get_me (4 cas, SessionReadTests)
it('validates the time zone {0} and returns it from GET /me', function (string $timeZone, int $expected) {
    $auth = registerUser();
    expect(api('GET', '/me', accessToken: $auth['accessToken'])->json('timeZone'))->toBe('Europe/Paris');

    $response = patchMe(json_encode(['timeZone' => $timeZone]) ?: '', $auth['accessToken']);

    if ($expected === 200) {
        expect($response->assertOk()->json('timeZone'))->toBe($timeZone)
            ->and(api('GET', '/me', accessToken: $auth['accessToken'])->json('timeZone'))->toBe($timeZone);
    } else {
        assertProblem($response, 400, 'invalid_time_zone');
    }
})->with([
    ['America/New_York', 200],
    ['UTC', 200],
    ['Mars/Olympus_Mons', 400],
    'identifiant Windows, pas IANA' => ['Romance Standard Time', 400],
]);

// Ajouté (règle sans test) : fuseau null, de plus de 64 caractères ; Etc/UTC accepté.
it('rejects a null or too long time zone and accepts Etc/UTC', function () {
    $auth = registerUser();

    $problem = assertProblem(patchMe('{"timeZone":null}', $auth['accessToken']), 400, 'invalid_time_zone');
    expect($problem['detail'])->toBe('Fuseau horaire inconnu : utilisez un identifiant IANA comme « Europe/Paris ».');
    assertProblem(patchMe(json_encode(['timeZone' => 'Europe/'.str_repeat('a', 60)]) ?: '', $auth['accessToken']), 400, 'invalid_time_zone');
    expect(patchMe('{"timeZone":"Etc/UTC"}', $auth['accessToken'])->assertOk()->json('timeZone'))->toBe('Etc/UTC');
});

// Ajouté (règle sans test) : pseudo pris entre la vérification et l'enregistrement → 409 aussi.
it('returns 409 when the username is taken during the save', function () {
    $auth = registerUser();
    $wanted = 'race_'.uniqueSuffix();

    User::updating(function (User $user) use ($wanted): void {
        if ($user->username === $wanted) {
            DB::table('users')->insert([
                'id' => (string) str()->uuid7(), 'username' => strtoupper($wanted), 'email' => uniqueSuffix().'@example.com',
                'password_hash' => 'hash', 'friend_code' => 'ZZZZZZZZZZ', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    });

    assertProblem(patchMe(json_encode(['username' => $wanted]) ?: '', $auth['accessToken']), 409, 'username_taken');
});
