<?php

use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Route;

/*
| Portage de RequestIdTests (C#).
*/

beforeEach(function (): void {
    Route::middleware('auth:sanctum')->get('/_test/throw/boom', fn (): never => throw new RuntimeException('Boom'));
});

// Successful_response_carries_request_id_header
it('renvoie l\'en-tête X-Request-Id sur une réponse réussie', function (): void {
    $response = $this->getJson('/ping');

    expect($response->headers->get('X-Request-Id'))->toBeString()->not->toBeEmpty();
});

// Error_response_carries_same_request_id_in_header_and_problem (2 cas)
it('renvoie le même identifiant dans l\'en-tête et le ProblemDetails', function (string $path): void {
    $response = actingAsUser()->getJson($path);

    expect($response->json('requestId'))->toBe($response->headers->get('X-Request-Id'));
})->with(['/does-not-exist', '/_test/throw/boom']);

// ----- Règles du socle sans test dans la version C# -----

it('génère toujours l\'identifiant côté serveur', function (): void {
    $first = $this->withHeader('X-Request-Id', 'fourni-par-le-client')->getJson('/ping');
    $second = $this->getJson('/ping');

    expect($first->headers->get('X-Request-Id'))->not->toBe('fourni-par-le-client')
        ->and($first->headers->get('X-Request-Id'))->not->toBe($second->headers->get('X-Request-Id'));
});

it('met requestId et traceId dans le contexte des logs', function (): void {
    Route::get('/_test/context', fn () => response()->json(Context::all()));

    $response = $this->getJson('/_test/context');

    expect($response->json('requestId'))->toBe($response->headers->get('X-Request-Id'))
        ->and($response->json('traceId'))->toMatch('/^00-[0-9a-f]{32}-[0-9a-f]{16}-00$/');
});
