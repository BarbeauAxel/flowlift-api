<?php

use App\Auth\FriendCodeGenerator;
use App\Auth\Google\GoogleApiTokenVerifier;
use App\Auth\Google\GoogleIdentity;
use App\Auth\Google\GoogleTokenVerifier;
use App\Models\User;
use Database\Seeders\ReferenceData;
use Firebase\JWT\JWT;
use Illuminate\Testing\TestResponse;

/*
| POST /auth/google (GoogleLoginTests en C#). Le vérificateur Google est simulé (FakeGoogleTokenVerifier).
*/

function newGoogleIdentity(bool $emailVerified = true): GoogleIdentity
{
    return new GoogleIdentity('g-'.uniqueSuffix(), 'Google.'.uniqueSuffix().'@gmail.com', $emailVerified);
}

function postGoogle(string $idToken, ?string $username): TestResponse
{
    return api('POST', '/auth/google', ['idToken' => $idToken, 'username' => $username]);
}

// Porté : New_google_user_without_username_gets_400_then_same_token_with_username_creates_account
it('asks a new Google user for a username, then creates the account with the same idToken', function () {
    $google = fakeGoogle();
    $identity = newGoogleIdentity();
    $idToken = $google->issue($identity);
    $username = 'G.'.uniqueSuffix();

    $problem = assertProblem(postGoogle($idToken, null), 400, 'username_required');
    expect($problem['detail'])->toBe("Choisissez un pseudo pour terminer l'inscription.");

    $created = postGoogle($idToken, $username)->assertOk()->json(); // 200, et non 201
    expect($created['user']['username'])->toBe($username)
        ->and($created['user']['email'])->toBe(strtolower($identity->email));

    $user = User::query()->findOrFail($created['user']['id']);
    expect($user->google_id)->toBe($identity->subject)
        ->and($user->password_hash)->toBeNull()
        ->and($user->roles()->pluck('roles.id')->all())->toBe([ReferenceData::ROLE_USER])
        ->and($user->friend_code)->toMatch('/^['.FriendCodeGenerator::ALPHABET.']{10}$/');
});

// Porté : Known_google_id_logs_in_and_ignores_username
it('logs a known Google id in and ignores the username', function () {
    $google = fakeGoogle();
    $identity = newGoogleIdentity();
    $created = postGoogle($google->issue($identity), 'g_'.uniqueSuffix())->assertOk()->json();

    $again = postGoogle($google->issue($identity), 'autre_pseudo')->assertOk()->json();

    expect($again['user'])->toBe($created['user']);
});

// Porté : Verified_google_email_is_linked_to_existing_account
it('links a verified Google email to the existing account', function () {
    $google = fakeGoogle();
    $registered = registerUser();
    $identity = new GoogleIdentity('g-'.uniqueSuffix(), strtoupper($registered['user']['email']), true);

    $linked = postGoogle($google->issue($identity), null)->assertOk()->json();

    $user = User::query()->findOrFail($registered['user']['id']);
    expect($linked['user']['id'])->toBe($registered['user']['id'])
        ->and($user->google_id)->toBe($identity->subject)
        ->and($user->password_hash)->not->toBeNull(); // la connexion par mot de passe reste possible
    postLogin($registered['user']['email'])->assertOk();
});

// Porté : Unverified_google_email_matching_an_account_is_refused_and_not_linked
it('refuses and does not link an unverified Google email matching an account', function () {
    $google = fakeGoogle();
    $registered = registerUser();
    $identity = new GoogleIdentity('g-'.uniqueSuffix(), $registered['user']['email'], false);

    assertProblem(postGoogle($google->issue($identity), 'g_'.uniqueSuffix()), 409, 'email_taken');

    expect(User::query()->findOrFail($registered['user']['id'])->google_id)->toBeNull();
});

// Ajouté (règle sans test) : compte trouvé par e-mail mais déjà lié à un autre GoogleId → 409, jamais de liaison.
it('refuses an email whose account is already linked to another Google id', function () {
    $google = fakeGoogle();
    $first = newGoogleIdentity();
    $created = postGoogle($google->issue($first), 'g_'.uniqueSuffix())->assertOk()->json();
    $other = new GoogleIdentity('g-'.uniqueSuffix(), $first->email, true);

    assertProblem(postGoogle($google->issue($other), null), 409, 'email_taken');

    expect(User::query()->findOrFail($created['user']['id'])->google_id)->toBe($first->subject);
});

// Porté : New_google_user_with_taken_username_returns_409
it('returns 409 for a new Google user with a taken username', function () {
    $google = fakeGoogle();
    $registered = registerUser();

    assertProblem(postGoogle($google->issue(newGoogleIdentity()), strtoupper($registered['user']['username'])), 409, 'username_taken');
});

// Porté : Invalid_id_token_returns_401
it('returns 401 for an invalid idToken', function () {
    fakeGoogle();

    $problem = assertProblem(postGoogle('faux-jeton', 'g_'.uniqueSuffix()), 401, 'invalid_google_token');
    expect($problem['detail'])->toBe('Connexion Google impossible : jeton invalide ou expiré.');
});

// Ajouté : validation (idToken obligatoire, 4096 caractères au plus ; pseudo vide ou mal formé refusé).
it('validates the idToken and the optional username', function () {
    fakeGoogle();

    expect(assertProblem(api('POST', '/auth/google', ['username' => null]), 400)['errors'])->toHaveKey('idToken')
        ->and(assertProblem(postGoogle(str_repeat('a', 4097), null), 400)['errors'])->toHaveKey('idToken')
        ->and(assertProblem(postGoogle('jeton', ''), 400)['errors'])->toHaveKey('username')
        ->and(assertProblem(postGoogle('jeton', '_mal'), 400)['errors'])->toHaveKey('username');
});

// Porté : Real_validator_rejects_everything_while_no_client_id_is_configured
it('makes the real verifier reject everything while no client id is configured', function () {
    expect(app(GoogleTokenVerifier::class))->toBeInstanceOf(GoogleApiTokenVerifier::class)
        ->and(config('google.client_ids'))->toBe([])
        ->and(app(GoogleTokenVerifier::class)->verify('eyJhbGciOiJSUzI1NiJ9.e30.c2ln'))->toBeNull();

    // Même un jeton « valide » (décodage simulé) est refusé sans audience configurée.
    $verifier = new GoogleApiTokenVerifier([], fn (): array => ['aud' => 'x', 'sub' => '1', 'email' => 'a@b.c']);
    expect($verifier->verify('jeton'))->toBeNull();
});

// Ajouté (règle sans test) : un idToken valide sans e-mail est refusé ; l'audience doit être un des client IDs.
it('makes the real verifier check the audience, the email and email_verified', function () {
    $payloads = [
        'valid' => ['aud' => 'android', 'sub' => '42', 'email' => 'Max@Gmail.com', 'email_verified' => true],
        'web' => ['aud' => 'web', 'sub' => '43', 'email' => 'max@gmail.com', 'email_verified' => 'true'],
        'unverified' => ['aud' => 'android', 'sub' => '44', 'email' => 'max@gmail.com'],
        'no-email' => ['aud' => 'android', 'sub' => '45', 'email_verified' => true],
        'other-app' => ['aud' => 'someone-else', 'sub' => '46', 'email' => 'max@gmail.com'],
    ];
    $verifier = new GoogleApiTokenVerifier(['android', 'web'], fn (string $token): mixed => $payloads[$token] ?? false);

    expect($verifier->verify('valid'))->toEqual(new GoogleIdentity('42', 'Max@Gmail.com', true))
        ->and($verifier->verify('web')?->emailVerified)->toBeTrue()
        ->and($verifier->verify('unverified')?->emailVerified)->toBeFalse()
        ->and($verifier->verify('no-email'))->toBeNull()
        ->and($verifier->verify('other-app'))->toBeNull()
        ->and($verifier->verify('garbage'))->toBeNull();

    // L'expiration est contrôlée avec l'horloge de l'application.
    $seen = null;
    (new GoogleApiTokenVerifier(['android'], function () use (&$seen): bool {
        $seen = JWT::$timestamp;

        return false;
    }))->verify('jeton');
    expect($seen)->toBe(now()->getTimestamp());
});
