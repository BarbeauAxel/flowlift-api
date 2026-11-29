<?php

use App\Auth\AuthTokens;
use App\Models\PersonalAccessToken;
use App\Models\RefreshToken;
use Illuminate\Support\Facades\DB;

/*
| POST /auth/refresh et POST /auth/logout (RefreshTokenTests en C#).
*/

beforeEach(fn () => registerAuthTestRoutes());

function storedToken(string $value): RefreshToken
{
    return RefreshToken::query()->where('token_hash', AuthTokens::hash($value))->sole();
}

function activeTokenCount(string $userId): int
{
    return RefreshToken::query()->where('user_id', $userId)->whereNull('revoked_at')->count();
}

// Porté : Refresh_rotates_the_token
it('rotates the refresh token', function () {
    $registered = registerUser();
    $refreshed = postRefresh($registered['refreshToken'])->assertOk()->json();

    expect($refreshed['refreshToken'])->not->toBe($registered['refreshToken'])
        ->and($refreshed['user'])->toBe($registered['user']);
    api('GET', TEST_ME_PATH, accessToken: $refreshed['accessToken'])->assertOk();

    $old = storedToken($registered['refreshToken']);
    $replacement = storedToken($refreshed['refreshToken']);
    expect($old->revoked_at?->toIso8601String())->toBe('2026-01-15T10:30:00+00:00')
        ->and($old->replaced_by_token_id)->toBe($replacement->id)
        ->and($replacement->revoked_at)->toBeNull();
});

// Ajouté (règle sans test) : chaque rotation donne un token valable 30 jours (durée glissante).
it('gives each rotated token a fresh 30-day lifetime', function () {
    $registered = registerUser();

    $this->travel(20)->days();
    $refreshed = postRefresh($registered['refreshToken'])->assertOk()->json();

    expect($refreshed['refreshTokenExpiresAt'])->toBe('2026-03-06T10:30:00+00:00')
        ->and(storedToken($refreshed['refreshToken'])->expires_at->toIso8601String())->toBe('2026-03-06T10:30:00+00:00');
});

// Porté : Token_replaced_10_seconds_ago_returns_409_refresh_in_progress_and_revokes_nothing
it('returns 409 refresh_in_progress for a token replaced 10 seconds ago and revokes nothing', function () {
    $registered = registerUser();
    $rotated = postRefresh($registered['refreshToken'])->assertOk()->json();

    $this->travel(10)->seconds();
    assertProblem(postRefresh($registered['refreshToken']), 409, 'refresh_in_progress');

    expect(activeTokenCount($registered['user']['id']))->toBe(1);
    postRefresh($rotated['refreshToken'])->assertOk(); // l'appli réessaie avec le nouveau token
});

// Porté : Reusing_a_token_replaced_31_seconds_ago_revokes_every_session_of_the_user
it('revokes every session when a token replaced 31 seconds ago is reused', function () {
    $registered = registerUser();
    $otherDevice = postLogin($registered['user']['email'])->assertOk()->json();
    $rotated = postRefresh($registered['refreshToken'])->assertOk()->json();

    $this->travel(31)->seconds();
    assertProblem(postRefresh($registered['refreshToken']), 401, 'token_reused');

    assertProblem(postRefresh($rotated['refreshToken']), 401, 'invalid_refresh_token');
    assertProblem(postRefresh($otherDevice['refreshToken']), 401, 'invalid_refresh_token');
    expect(activeTokenCount($registered['user']['id']))->toBe(0);
});

// Ajouté : la période de grâce est configurable.
it('uses the configured reuse grace period', function () {
    config(['flowlift.tokens.refresh_reuse_grace_seconds' => 5]);
    $registered = registerUser();
    postRefresh($registered['refreshToken'])->assertOk();

    $this->travel(6)->seconds();
    assertProblem(postRefresh($registered['refreshToken']), 401, 'token_reused');
});

// Porté : Expired_refresh_token_returns_401
it('returns 401 for an expired refresh token', function () {
    $registered = registerUser();

    $this->travel(30)->days();
    $this->travel(1)->second();

    assertProblem(postRefresh($registered['refreshToken']), 401, 'invalid_refresh_token');
});

// Porté : Unknown_refresh_token_returns_401
it('returns 401 for an unknown refresh token', function () {
    $problem = assertProblem(postRefresh('inconnu'), 401, 'invalid_refresh_token');

    expect($problem['detail'])->toBe('Session expirée : reconnectez-vous.');
});

// Porté : Logout_then_refresh_returns_401
it('returns 401 when refreshing after a logout', function () {
    $registered = registerUser();

    postLogout($registered['refreshToken'])->assertNoContent();
    assertProblem(postRefresh($registered['refreshToken']), 401, 'invalid_refresh_token');
});

// Porté : Logout_with_unknown_token_is_silent
it('stays silent on a logout with an unknown token', function () {
    postLogout('inconnu')->assertNoContent();
});

// Ajouté (règle sans test) : déconnexion pendant la grâce → c'est le remplaçant qui est révoqué.
it('revokes the replacement on a logout during the grace period', function () {
    $registered = registerUser();
    $otherDevice = postLogin($registered['user']['email'])->assertOk()->json();
    $rotated = postRefresh($registered['refreshToken'])->assertOk()->json();

    $this->travel(10)->seconds();
    postLogout($registered['refreshToken'])->assertNoContent();

    assertProblem(postRefresh($rotated['refreshToken']), 401, 'invalid_refresh_token');
    postRefresh($otherDevice['refreshToken'])->assertOk(); // les autres sessions restent actives
});

// Ajouté (règle sans test) : déconnexion au-delà de la grâce → signal de vol, tout est révoqué.
it('revokes every session on a logout with a token replaced long ago', function () {
    $registered = registerUser();
    postLogin($registered['user']['email'])->assertOk();
    postRefresh($registered['refreshToken'])->assertOk();

    $this->travel(31)->seconds();
    postLogout($registered['refreshToken'])->assertNoContent();

    expect(activeTokenCount($registered['user']['id']))->toBe(0);
});

// Ajouté : déconnexion d'un token révoqué sans remplacement : rien ne change.
it('does nothing on a logout with a token revoked without replacement', function () {
    $registered = registerUser();
    $other = postLogin($registered['user']['email'])->assertOk()->json();
    postLogout($registered['refreshToken'])->assertNoContent();

    postLogout($registered['refreshToken'])->assertNoContent();

    expect(activeTokenCount($registered['user']['id']))->toBe(1);
    postRefresh($other['refreshToken'])->assertOk();
});

// Ajouté (écart documenté) : la déconnexion supprime aussi le jeton d'accès de la requête, s'il est valide.
it('also deletes the access token of the logout request', function () {
    $registered = registerUser();
    $other = postLogin($registered['user']['email'])->assertOk()->json();

    postLogout($registered['refreshToken'], $registered['accessToken'])->assertNoContent();

    assertProblem(api('GET', TEST_ME_PATH, accessToken: $registered['accessToken']), 401);
    api('GET', TEST_ME_PATH, accessToken: $other['accessToken'])->assertOk(); // l'autre appareil garde le sien
    expect(PersonalAccessToken::query()->count())->toBe(1);
    postLogout('inconnu', 'pas.un.jeton')->assertNoContent(); // jeton invalide : ignoré
});

// Ajouté (règle sans test) : refresh concurrent perdu à la révocation conditionnelle → 409, rien n'est écrit.
// La course est simulée : un autre refresh révoque le token juste avant notre révocation conditionnelle.
it('returns 409 when a concurrent refresh wins the conditional revocation', function () {
    $registered = registerUser();
    $old = storedToken($registered['refreshToken']);

    RefreshToken::created(function (RefreshToken $replacement) use ($old): void {
        DB::table('refresh_tokens')->where('id', $old->id)->update(['revoked_at' => now()]);
    });

    assertProblem(postRefresh($registered['refreshToken']), 409, 'refresh_in_progress');

    // Transaction annulée : ni nouveau token, ni révocation (celle du gagnant simulé comprise).
    expect(RefreshToken::query()->where('user_id', $registered['user']['id'])->count())->toBe(1)
        ->and(activeTokenCount($registered['user']['id']))->toBe(1);
});

// Ajouté : la ligne du refresh token est verrouillée (SELECT … FOR UPDATE) pendant la rotation : deux refresh
// simultanés du même token ne passent jamais tous les deux (le second attend puis voit le token remplacé).
it('locks the refresh token row during the rotation', function () {
    $registered = registerUser();

    DB::enableQueryLog();
    postRefresh($registered['refreshToken'])->assertOk();
    $queries = array_column(DB::getQueryLog(), 'query');
    DB::disableQueryLog();

    expect(collect($queries)->contains(fn (string $sql): bool => str_contains($sql, 'from "refresh_tokens"') && str_ends_with($sql, 'for update')))->toBeTrue();
});
