<?php

/*
| Rate limiting par IP (RateLimitingTests et ForwardedHeadersTests en C#). Les tests relèvent les limites
| (phpunit.xml) ; ceux-ci remettent celles de la production.
*/

beforeEach(fn () => config([
    'flowlift.rate_limiting.auth' => 10,
    'flowlift.rate_limiting.username_availability' => 60,
]));

/** GET /auth/username-available depuis l'adresse $peer (le pair TCP : reverse proxy ou client). */
function usernameAvailableFrom(string $peer, ?string $forwardedFor = null): int
{
    app('auth')->forgetGuards();
    $test = currentTest()->withServerVariables(['REMOTE_ADDR' => $peer]);
    $headers = $forwardedFor === null ? [] : ['X-Forwarded-For' => $forwardedFor];

    return $test->getJson('/auth/username-available?username=libre_99', $headers)->getStatusCode();
}

// Porté : Eleventh_login_request_in_a_minute_returns_429_problem_details
it('returns a 429 ProblemDetails on the eleventh login request in a minute', function () {
    for ($i = 0; $i < 10; $i++) {
        postLogin('inconnu@example.com', 'Mauvais1234')->assertUnauthorized();
    }

    $rejected = postLogin('inconnu@example.com', 'Mauvais1234');
    $problem = assertProblem($rejected, 429, 'rate_limited');

    expect($rejected->headers->get('Retry-After'))->toBe('60')
        ->and($problem['detail'])->toBe('Trop de requêtes : réessayez dans une minute.')
        ->and($problem)->not->toHaveKey('type')
        ->and($rejected->headers->has('X-RateLimit-Limit'))->toBeFalse();
});

// Ajouté : la fenêtre est d'une minute ; /auth/* partagent un même compteur par IP.
it('shares one counter across /auth routes and resets it after a minute', function () {
    for ($i = 0; $i < 5; $i++) {
        postLogin('inconnu@example.com', 'Mauvais1234')->assertUnauthorized();
        postRefresh('inconnu')->assertUnauthorized();
    }
    assertProblem(api('POST', '/auth/logout', ['refreshToken' => 'x']), 429, 'rate_limited');

    $this->travel(61)->seconds();
    postLogout('x')->assertNoContent();
});

// Porté : Username_availability_has_its_own_wider_limit
it('gives username availability its own wider limit', function () {
    $statuses = [];
    for ($i = 0; $i < 61; $i++) {
        $statuses[] = api('GET', '/auth/username-available?username=libre_42')->getStatusCode();
    }

    expect(array_unique(array_slice($statuses, 0, 60)))->toBe([200])
        ->and($statuses[60])->toBe(429);
    postLogin('inconnu@example.com', 'Mauvais1234')->assertUnauthorized(); // compteur /auth distinct
});

// Porté : Rate_limiting_uses_the_client_ip_forwarded_by_a_trusted_proxy (ForwardedHeadersTests)
it('limits by the client IP forwarded by a trusted proxy', function () {
    config(['trustedproxy.proxies' => ['10.0.0.5'], 'flowlift.rate_limiting.username_availability' => 2]);

    $statuses = [
        usernameAvailableFrom('10.0.0.5', '203.0.113.10'),
        usernameAvailableFrom('10.0.0.5', '203.0.113.10'),
        usernameAvailableFrom('10.0.0.5', '203.0.113.10'),
        usernameAvailableFrom('10.0.0.5', '198.51.100.7'),
    ];

    expect($statuses)->toBe([200, 200, 429, 200]);
});

// Porté : Forwarded_for_from_an_untrusted_peer_is_ignored (ForwardedHeadersTests)
it('ignores X-Forwarded-For from an untrusted peer', function () {
    config(['trustedproxy.proxies' => ['10.0.0.5'], 'flowlift.rate_limiting.username_availability' => 2]);

    // Un client qui change d'X-Forwarded-For à chaque requête ne contourne pas la limite.
    $statuses = array_map(fn (string $spoofed): int => usernameAvailableFrom('192.0.2.50', $spoofed), ['203.0.113.1', '203.0.113.2', '203.0.113.3']);

    expect($statuses)->toBe([200, 200, 429]);
});

// Ajouté : sans proxy configuré (par défaut), X-Forwarded-For n'est jamais cru ; réseaux CIDR acceptés.
it('trusts no proxy by default and accepts CIDR networks', function () {
    config(['flowlift.rate_limiting.username_availability' => 1]);
    expect(config('trustedproxy.proxies'))->toBeNull()
        ->and([usernameAvailableFrom('127.0.0.1', '203.0.113.1'), usernameAvailableFrom('127.0.0.1', '203.0.113.2')])->toBe([200, 429]);

    config(['trustedproxy.proxies' => ['10.0.0.0/8']]);
    expect([usernameAvailableFrom('10.1.2.3', '198.51.100.1'), usernameAvailableFrom('10.9.9.9', '198.51.100.2')])->toBe([200, 200]);
});
