<?php

use App\Http\Middleware\SecurityHeaders;
use App\Support\Json;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/*
| Portage de HealthCheckTests et PingTests (C#), et règles transversales du socle.
*/

// Health_returns_healthy_when_database_is_reachable
it('répond Healthy quand la base est joignable', function (): void {
    $response = $this->get('/health');

    $response->assertOk();
    expect($response->getContent())->toBe('Healthy')
        ->and($response->headers->get('Content-Type'))->toStartWith('text/plain');
});

// Get_ping_returns_server_time_from_TimeProvider
it('renvoie l\'heure du serveur de l\'horloge figée', function (): void {
    $this->getJson('/ping')->assertOk()->assertExactJson(['serverTime' => '2026-01-15T10:30:00+00:00']);
});

// ----- Règles du socle sans test dans la version C# -----

it('répond Unhealthy (503) quand la base est injoignable', function (): void {
    // Connexion « health » vers un port fermé, le temps de la requête : la connexion des tests reste intacte.
    config(['database.connections.unreachable' => ['port' => 1] + config('database.connections.pgsql')]);
    config(['database.default' => 'unreachable']);

    $response = $this->get('/health');

    config(['database.default' => 'pgsql']);
    DB::purge('unreachable');
    $response->assertStatus(503);
    expect($response->getContent())->toBe('Unhealthy');
});

it('ajoute les en-têtes de sécurité sur toutes les réponses', function (string $method, string $path, int $status): void {
    $response = $this->json($method, $path);

    $response->assertStatus($status);
    expect($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->headers->get('X-Frame-Options'))->toBe('DENY')
        ->and($response->headers->get('Referrer-Policy'))->toBe('no-referrer')
        ->and($response->headers->get('Permissions-Policy'))->toBe('camera=(), microphone=(), geolocation=()')
        ->and($response->headers->get('Cross-Origin-Opener-Policy'))->toBe('same-origin')
        ->and($response->headers->get('Content-Security-Policy'))->toBe("default-src 'none'; frame-ancestors 'none'")
        ->and($response->headers->has('X-Powered-By'))->toBeFalse()
        ->and($response->headers->has('Server'))->toBeFalse()
        ->and($response->headers->has('Strict-Transport-Security'))->toBeFalse();
})->with([
    'succès' => ['GET', '/ping', 200],
    'erreur' => ['GET', '/nulle-part', 401],
]);

it('envoie HSTS en production sur HTTPS uniquement', function (): void {
    app()->detectEnvironment(fn (): string => 'production');

    $https = $this->get('https://api.flowlift.app/ping');
    $http = $this->get('http://api.flowlift.app/ping');
    $local = $this->get('https://localhost/ping');

    expect($https->headers->get('Strict-Transport-Security'))->toBe(SecurityHeaders::HSTS)
        ->and($http->headers->has('Strict-Transport-Security'))->toBeFalse()
        ->and($local->headers->has('Strict-Transport-Security'))->toBeFalse();
});

it('n\'expose pas la documentation OpenAPI hors local', function (string $path): void {
    assertProblem($this->get($path), 401); // route inexistante, comme Scalar hors Development
})->with(['/docs/api', '/docs/api.json']);

it('n\'expose pas le health check de Laravel (/up)', function (): void {
    assertProblem($this->get('/up'), 401);
});

it('sérialise les dates en ISO 8601 UTC avec décalage, comme la version C#', function (string $input, string $expected): void {
    expect(Json::date(CarbonImmutable::parse($input)))->toBe($expected);
})->with([
    ['2026-01-15T10:30:00Z', '2026-01-15T10:30:00+00:00'],
    ['2026-11-27T18:00:00+01:00', '2026-11-27T17:00:00+00:00'],
    ['2026-11-27T17:58:48.269884Z', '2026-11-27T17:58:48.269884+00:00'],
    ['2026-11-27T17:58:48.250000Z', '2026-11-27T17:58:48.25+00:00'],
]);

it('écrit le JSON sans échapper « / » ni les accents', function (): void {
    Route::get('/_test/json', fn () => response()->json(['url' => '/files/a.webp', 'label' => 'Développé']));

    expect($this->getJson('/_test/json')->getContent())->toBe('{"url":"/files/a.webp","label":"Développé"}');
});

it('fige l\'horloge des tests sur FIXED_NOW', function (): void {
    expect(now()->toIso8601String())->toBe('2026-01-15T10:30:00+00:00')
        ->and(now())->toBeInstanceOf(CarbonImmutable::class);
});
