<?php

use App\Exceptions\ConflictException;
use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use Illuminate\Support\Facades\Route;

/*
| Portage de ProblemDetailsTests (C#). Les routes qui lèvent des exceptions n'existent que dans les tests,
| comme ThrowingEndpointsStartupFilter : protégées comme toute route de l'API.
*/

beforeEach(function (): void {
    Route::middleware('auth:sanctum')->get('/_test/throw/{kind}', function (string $kind): never {
        throw match ($kind) {
            'not-found' => new NotFoundException('Séance introuvable.', 'workout_not_found'),
            'conflict' => new ConflictException('Ce pseudo est déjà pris.'),
            'forbidden' => new ForbiddenException('Accès refusé à cette séance.'),
            'extensions' => (new ConflictException('Bloqué.', 'tag_required_by_exercise'))
                ->with('exercises', [['id' => 'a', 'label' => 'Développé couché']])
                ->with('otherPrivateCount', 1),
            default => new RuntimeException('Boom: secret interne'),
        };
    });
});

// Unknown_route_returns_404_problem_details
it('renvoie un 404 ProblemDetails pour une route inconnue', function (): void {
    $problem = assertProblem(actingAsUser()->getJson('/does-not-exist'), 404);

    expect($problem['instance'])->toBe('GET /does-not-exist')
        ->and($problem['type'])->toBe('https://tools.ietf.org/html/rfc9110#section-15.5.5')
        ->and($problem['title'])->toBe('Not Found');
});

// Business_exception_is_converted_to_problem_details (3 cas)
it('convertit une exception métier en ProblemDetails', function (string $kind, int $status, string $detail): void {
    $problem = assertProblem(actingAsUser()->getJson('/_test/throw/'.$kind), $status);

    expect($problem['detail'])->toBe($detail);
})->with([
    ['not-found', 404, 'Séance introuvable.'],
    ['conflict', 409, 'Ce pseudo est déjà pris.'],
    ['forbidden', 403, 'Accès refusé à cette séance.'],
]);

// Business_exception_code_is_exposed_as_extension
it('expose le code de l\'exception métier en extension', function (): void {
    assertProblem(actingAsUser()->getJson('/_test/throw/not-found'), 404, 'workout_not_found');
});

// Unhandled_exception_returns_500_without_internal_details_outside_development
it('renvoie un 500 sans détail interne hors local', function (): void {
    $response = actingAsUser()->getJson('/_test/throw/boom');

    $problem = assertProblem($response, 500);
    expect($problem)->not->toHaveKey('detail')
        ->and($problem['title'])->toBe('An error occurred while processing your request.')
        ->and($response->getContent())->not->toContain('secret interne');
});

// Malformed_json_returns_400_problem_details
it('renvoie un 400 ProblemDetails pour un JSON illisible', function (): void {
    $response = $this->call('POST', '/ping/echo', server: ['CONTENT_TYPE' => 'application/json'], content: '{ not json');

    $problem = assertProblem($response, 400);
    expect($problem)->not->toHaveKey('detail'); // le détail n'est donné qu'en local
});

// ----- Règles du socle sans test dans la version C# -----

it('ajoute les données supplémentaires de l\'exception métier au ProblemDetails', function (): void {
    $problem = assertProblem(actingAsUser()->getJson('/_test/throw/extensions'), 409, 'tag_required_by_exercise');

    expect($problem['exercises'])->toBe([['id' => 'a', 'label' => 'Développé couché']])
        ->and($problem['otherPrivateCount'])->toBe(1);
});

it('donne le détail d\'un 500 en local seulement', function (): void {
    app()->detectEnvironment(fn (): string => 'local');
    config(['app.debug' => true]);

    $problem = assertProblem(actingAsUser()->getJson('/_test/throw/boom'), 500);

    expect($problem['detail'])->toContain('Boom: secret interne');
});

it('renvoie 401 avec WWW-Authenticate pour une route inconnue sans jeton', function (): void {
    $response = $this->getJson('/does-not-exist');

    assertProblem($response, 401);
    expect($response->headers->get('WWW-Authenticate'))->toBe('Bearer');
});

it('signale un jeton invalide dans WWW-Authenticate', function (): void {
    $response = $this->withToken('pas-un-jeton')->getJson('/does-not-exist');

    assertProblem($response, 401);
    expect($response->headers->get('WWW-Authenticate'))->toBe('Bearer error="invalid_token"');
});

it('renvoie 405 ProblemDetails avec Allow pour une mauvaise méthode', function (): void {
    $response = actingAsUser()->deleteJson('/ping');

    $problem = assertProblem($response, 405);
    expect($problem['title'])->toBe('Method Not Allowed')
        ->and($response->headers->get('Allow'))->toContain('GET');
});

it('renvoie 401 pour une mauvaise méthode sans jeton, comme une route inconnue', function (): void {
    assertProblem($this->deleteJson('/ping'), 401);
});

it('renvoie 415 pour un corps qui n\'est pas du JSON', function (): void {
    $response = $this->call('POST', '/ping/echo', server: ['CONTENT_TYPE' => 'text/plain'], content: 'message=salut');

    assertProblem($response, 415);
});

it('renvoie 429 ProblemDetails avec rate_limited et Retry-After', function (): void {
    Route::middleware('throttle:1,1')->get('/_test/throttled', fn () => response()->noContent());

    $this->getJson('/_test/throttled')->assertNoContent();
    $response = $this->getJson('/_test/throttled');

    $problem = assertProblem($response, 429, 'rate_limited');
    expect($problem['detail'])->toBe('Trop de requêtes : réessayez dans une minute.')
        ->and($problem)->not->toHaveKey('type')
        ->and($response->headers->get('Retry-After'))->toBe('60');
});

it('renvoie 413 au-delà de 1 Mo de corps', function (): void {
    $body = json_encode(['message' => str_repeat('a', 1024 * 1024), 'repeat' => 1], JSON_THROW_ON_ERROR);

    $response = $this->call('POST', '/ping/echo', server: ['CONTENT_TYPE' => 'application/json'], content: $body);

    $problem = assertProblem($response, 413);
    expect($problem['title'])->toBe('Content Too Large');
});
