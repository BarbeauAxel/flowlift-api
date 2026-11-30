<?php

/*
| Réponses communes du contrat, déduites des middlewares (App\OpenApi\ContractTransformer) : vérifiées sur CHAQUE
| opération de docs/openapi.json. Chaque réponse est en plus validée contre le contrat (tests/Support/Contract.php).
*/

/**
 * Opérations du contrat : [méthode, chemin, opération].
 *
 * @return array<string, array{string, string, array<string, mixed>}>
 */
function contractOperations(): array
{
    $document = json_decode((string) file_get_contents(dirname(__DIR__, 3).'/docs/openapi.json'), true, flags: JSON_THROW_ON_ERROR);
    $operations = [];
    foreach ($document['paths'] as $path => $methods) {
        foreach ($methods as $method => $operation) {
            $operations[strtoupper($method).' '.$path] = [strtoupper($method), $path, $operation];
        }
    }

    return $operations;
}

/** Chemin concret : un Id inconnu, la clé d'un fichier absent. */
function concretePath(string $path): string
{
    return str_replace(['{id}', '{key}'], ['01900000-0000-7000-8000-000000000001', 'absent.webp'], $path);
}

dataset('secured operations', fn (): array => array_filter(contractOperations(), fn (array $operation): bool => isset($operation[2]['security'])));

dataset('json body operations', fn (): array => array_filter(
    contractOperations(),
    fn (array $operation): bool => isset($operation[2]['requestBody']['content']['application/json']),
));

it('documents a Bearer token on every route that requires one, and answers 401 without it', function (string $method, string $path, array $operation) {
    expect($operation['security'])->toBe([['Bearer' => []]]);

    assertProblem(api($method, concretePath($path)), 401);
})->with('secured operations');

it('leaves anonymous exactly the routes declared anonymous', function () {
    $anonymous = array_keys(array_filter(contractOperations(), fn (array $operation): bool => ! isset($operation[2]['security'])));
    sort($anonymous);

    expect($anonymous)->toBe([
        'GET /auth/username-available', 'GET /files/{key}', 'GET /health', 'GET /ping',
        'POST /auth/google', 'POST /auth/login', 'POST /auth/logout', 'POST /auth/refresh', 'POST /auth/register', 'POST /ping/echo',
    ]);
});

it('answers 415 to a body that is not JSON and 413 to a body over 1 MB', function (string $method, string $path, array $operation) {
    $token = newUser()['token'];
    $uri = concretePath($path);
    $headers = ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];

    if ($operation['requestBody']['required'] ?? false) {
        expect($operation['responses'])->toHaveKey('415');
        $response = $this->call($method, $uri, [], [], [], $this->transformHeadersToServerVars($headers + ['Content-Type' => 'text/plain']), 'pas du JSON');
        assertProblem($response, 415);
    }

    expect($operation['responses'])->toHaveKey('413');
    $body = json_encode(['padding' => str_repeat('a', 1024 * 1024)]);
    $response = $this->call($method, $uri, [], [], [], $this->transformHeadersToServerVars($headers + ['Content-Type' => 'application/json']), $body);
    assertProblem($response, 413);
})->with('json body operations');
