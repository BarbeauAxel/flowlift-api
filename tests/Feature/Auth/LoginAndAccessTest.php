<?php

use App\Auth\Google\GoogleIdentity;
use App\Models\PersonalAccessToken;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/*
| Connexion et accès aux routes protégées (LoginAndAccessTests en C#).
*/

beforeEach(fn () => registerAuthTestRoutes());

/**
 * Corps d'un ProblemDetails sans requestId ni traceId (propres à chaque requête).
 *
 * @param  array<string, mixed>  $problem
 * @return array<string, mixed>
 */
function withoutRequestIds(array $problem): array
{
    unset($problem['requestId'], $problem['traceId']);

    return $problem;
}

// Porté : Register_then_login_then_call_protected_route
it('registers, logs in, then calls a protected route', function () {
    $registered = registerUser();
    $login = postLogin(strtoupper($registered['user']['email']))->assertOk()->json();

    expect($login['user']['id'])->toBe($registered['user']['id'])
        ->and(api('GET', TEST_ME_PATH, accessToken: $login['accessToken'])->assertOk()->json('id'))->toBe($registered['user']['id']);
});

// Porté : Protected_route_without_token_returns_401_problem_details
it('returns a 401 ProblemDetails with WWW-Authenticate without a token', function () {
    $response = api('GET', TEST_ME_PATH);

    $problem = assertProblem($response, 401);
    expect($response->headers->get('WWW-Authenticate'))->toContain('Bearer')
        ->and($problem)->not->toHaveKey('code');
});

// Porté : Protected_route_with_garbage_token_returns_401
it('returns 401 with a garbage token', function () {
    assertProblem(api('GET', TEST_ME_PATH, accessToken: 'pas.un.jwt'), 401);
    assertProblem(api('GET', TEST_ME_PATH, accessToken: '1|'.str_repeat('x', 40)), 401);
});

// Porté : Access_token_expires_after_15_minutes
it('expires the access token after 15 minutes', function () {
    $auth = registerUser();

    $this->travel(14)->minutes();
    api('GET', TEST_ME_PATH, accessToken: $auth['accessToken'])->assertOk();

    $this->travel(2)->minutes(); // 16 min
    assertProblem(api('GET', TEST_ME_PATH, accessToken: $auth['accessToken']), 401);
});

// Ajouté : limite exacte. Le jeton est valable jusqu'à 15 min pile, refusé au-delà (pas de tolérance de 30 s :
// le jeton est vérifié par le serveur qui l'a émis, avec la même horloge).
it('accepts the access token up to exactly 15 minutes', function () {
    $auth = registerUser();

    $this->travel(15)->minutes();
    api('GET', TEST_ME_PATH, accessToken: $auth['accessToken'])->assertOk();

    $this->travel(1)->second();
    assertProblem(api('GET', TEST_ME_PATH, accessToken: $auth['accessToken']), 401);
});

// Porté : Unknown_email_and_wrong_password_return_the_same_401
it('returns the same 401 for an unknown email and a wrong password', function () {
    $registered = registerUser();

    $first = assertProblem(postLogin(uniqueSuffix().'@example.com'), 401, 'invalid_credentials');
    $second = assertProblem(postLogin($registered['user']['email'], 'Mauvais1234'), 401, 'invalid_credentials');

    expect(withoutRequestIds($first))->toBe(withoutRequestIds($second))
        ->and($first['detail'])->toBe('E-mail ou mot de passe incorrect.');
});

// Porté : Google_only_account_cannot_login_with_password
it('refuses a password login on a Google-only account', function () {
    $google = fakeGoogle();
    $identity = new GoogleIdentity('g-'.uniqueSuffix(), uniqueSuffix().'@gmail.com', true);
    api('POST', '/auth/google', ['idToken' => $google->issue($identity), 'username' => 'g_'.uniqueSuffix()])->assertOk();

    assertProblem(postLogin($identity->email), 401, 'invalid_credentials');
});

// Porté : Login_rehashes_password_when_algorithm_is_outdated
// Hash ASP.NET Identity v2 de « Motdepasse1 », produit par PasswordHasher (CompatibilityMode IdentityV2) de .NET.
it('rehashes an outdated password hash at login', function () {
    $registered = registerUser();
    DB::table('users')->where('id', $registered['user']['id'])
        ->update(['password_hash' => 'ALNY+2o9ch9V6Doz2mNEZz0t2ekQUiPQZC34WM1zQ8txUPkgmEZWypr/e8pxrSAmNg==']);

    postLogin($registered['user']['email'])->assertOk();

    $hash = User::query()->findOrFail($registered['user']['id'])->password_hash;
    expect($hash)->toStartWith('$2y$') // Hash de Laravel (bcrypt)
        ->and(password_verify(TEST_PASSWORD, (string) $hash))->toBeTrue();
});

// Ajouté (migration des hashes) : un hash ASP.NET Identity v3 de la version C# (PBKDF2-HMAC-SHA512, 100 000
// itérations, produit par .NET 10) est vérifié, puis recalculé ; un mauvais mot de passe reste refusé.
it('verifies an ASP.NET Identity v3 hash from the C# version, then rehashes it', function () {
    $registered = registerUser();
    $v3 = 'AQAAAAIAAYagAAAAEJELngqZ/07VslshMsglzXNM8oH3oqc44HpwixW4pbLm9iKxOYtVn35uLEGnM4ifgA==';
    DB::table('users')->where('id', $registered['user']['id'])->update(['password_hash' => $v3]);

    assertProblem(postLogin($registered['user']['email'], 'Mauvais1234'), 401, 'invalid_credentials');
    expect(User::query()->findOrFail($registered['user']['id'])->password_hash)->toBe($v3);

    postLogin($registered['user']['email'])->assertOk();
    expect(User::query()->findOrFail($registered['user']['id'])->password_hash)->toStartWith('$2y$');
});

// Ajouté : un hash à jour n'est pas réécrit au login (aucune écriture sur users).
it('does not rewrite an up-to-date hash at login', function () {
    $registered = registerUser();
    $before = User::query()->findOrFail($registered['user']['id']);

    $this->travel(1)->hour();
    postLogin($registered['user']['email'])->assertOk();

    $after = User::query()->findOrFail($registered['user']['id']);
    expect($after->password_hash)->toBe($before->password_hash)
        ->and($after->updated_at->equalTo($before->updated_at))->toBeTrue();
});

// Ajouté (règle sans test) : 400 de validation pour un e-mail ou un mot de passe vide.
it('returns 400 for an empty email or password at login', function () {
    $problem = assertProblem(api('POST', '/auth/login', ['email' => '', 'password' => '']), 400);

    expect($problem['errors'])->toHaveKeys(['email', 'password'])
        ->and($problem['errors']['email'][0])->toContain('ne doit pas être vide');
    expect(assertProblem(api('POST', '/auth/login', ['email' => 'a@b.c', 'password' => str_repeat('a', 129)]), 400)['errors'])->toHaveKey('password');
});

// Porté : Unknown_route_without_token_returns_401
it('returns 401 for an unknown route without a token', function () {
    assertProblem(api('GET', '/does-not-exist'), 401);
});

// Ajouté (équivalent de « pas d'e-mail dans le JWT ») : le jeton d'accès est opaque. Il ne contient ni l'e-mail,
// ni l'identifiant, ni les rôles ; seul son hash SHA-256 est en base, les rôles sont à côté (abilities).
it('issues an opaque access token that reveals nothing', function () {
    $auth = registerUser();
    $token = $auth['accessToken'];
    [$id, $secret] = explode('|', $token, 2);

    expect($token)->not->toContain($auth['user']['email'])
        ->and($token)->not->toContain($auth['user']['id'])
        ->and($token)->not->toContain('user')
        ->and($token)->toMatch('/^\d+\|[A-Za-z0-9]{48}$/'); // 40 caractères aléatoires + CRC32 (Sanctum)

    $stored = PersonalAccessToken::query()->findOrFail((int) $id);
    expect($stored->token)->toBe(hash('sha256', $secret))
        ->and($stored->abilities)->toBe(['role:user'])
        ->and($stored->expires_at?->toIso8601String())->toBe('2026-01-15T10:45:00+00:00');
});
