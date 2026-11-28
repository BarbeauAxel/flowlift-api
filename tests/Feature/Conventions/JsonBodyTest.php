<?php

use Illuminate\Testing\TestResponse;

/*
| Corps JSON qui n'est pas un objet sur une route qui attend un objet : 400, comme un JSON illisible (la
| désérialisation échoue en C#), et non un objet vide lu silencieusement. Règle de ApiRequest.
*/

/** Requête avec un corps JSON brut et, le cas échéant, un jeton. */
function rawJson(string $method, string $uri, string $body, ?string $token = null): TestResponse
{
    app('auth')->forgetGuards();
    $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
    if ($token !== null) {
        $server['HTTP_AUTHORIZATION'] = "Bearer {$token}";
    }

    return currentTest()->call($method, $uri, server: $server, content: $body);
}

it('refuses a JSON body that is not an object ({0} {1}, {2})', function (string $method, string $uri, string $body) {
    $me = newUser();

    $problem = assertProblem(rawJson($method, $uri, $body, $me['token']), 400);

    expect($problem)->not->toHaveKey('errors') // pas une validation : la lecture du corps échoue
        ->and($problem)->not->toHaveKey('detail'); // détail donné en local seulement
})->with([
    ['POST', '/ping/echo', '[]'],
    ['POST', '/workouts', '"texte"'],
    ['POST', '/exercises', '42'],
    ['PUT', '/me/password', '[]'],
    ['PUT', '/me/password', 'true'],
    ['PATCH', '/me', '[]'],
    ['PATCH', '/me', '[{"username":"x"}]'],
]);

it('still reads an empty object and still requires a body', function () {
    $me = newUser();

    rawJson('PATCH', '/me', '{}', $me['token'])->assertOk();
    rawJson('PATCH', '/me', ' {"weeklyGoal": 4}', $me['token'])->assertOk()->assertJsonPath('weeklyGoal', 4);
    $missing = assertProblem(rawJson('PATCH', '/me', 'null', $me['token']), 400);

    expect($missing['errors'])->toBe(['' => ['Le corps de la requête est obligatoire.']]);
});
