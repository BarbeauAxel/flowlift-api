<?php

use App\Http\Problems\ProblemRenderer;
use App\Http\Requests\ApiRequest;

/*
| Portage d'EchoValidationTests (C#) et règles de format de la validation.
*/

// Valid_request_is_echoed
it('renvoie la requête valide', function (): void {
    $response = $this->postJson('/ping/echo', ['message' => 'salut', 'repeat' => 2]);

    $response->assertOk()->assertExactJson([
        'message' => 'salut',
        'repeat' => 2,
        'receivedAt' => '2026-01-15T10:30:00+00:00',
    ]);
});

// Invalid_request_returns_validation_problem_with_camel_case_fields
it('renvoie un ValidationProblem 400 avec les champs en camelCase', function (): void {
    $response = $this->postJson('/ping/echo', ['message' => '', 'repeat' => 0]);

    $problem = assertProblem($response, 400);
    expect($problem['title'])->toBe(ProblemRenderer::VALIDATION_TITLE)
        ->and($problem['type'])->toBe('https://tools.ietf.org/html/rfc9110#section-15.5.1')
        ->and($problem['errors'])->toHaveCount(2)
        ->and($problem['errors']['message'][0])->toContain('ne doit pas être vide')
        ->and($problem['errors']['repeat'])->not->toBeEmpty();
});

// ----- Règles du socle sans test dans la version C# -----

it('signale un corps absent avec la clé vide', function (?string $content): void {
    $response = $this->call('POST', '/ping/echo', server: ['CONTENT_TYPE' => 'application/json'], content: $content);

    $problem = assertProblem($response, 400);
    expect($problem['errors'])->toBe(['' => [ApiRequest::BODY_REQUIRED]]);
})->with(['vide' => [''], 'null' => ['null']]);

it('accepte un entier envoyé en texte, comme la version C#', function (): void {
    $this->postJson('/ping/echo', ['message' => 'salut', 'repeat' => '3'])->assertOk()->assertJsonPath('repeat', 3);
});

it('ne modifie pas les valeurs reçues (pas de trim implicite)', function (): void {
    $this->postJson('/ping/echo', ['message' => '  salut  ', 'repeat' => 1])->assertJsonPath('message', '  salut  ');
});

it('refuse une valeur faite seulement d\'espaces pour un champ obligatoire', function (): void {
    $problem = assertProblem($this->postJson('/ping/echo', ['message' => '   ', 'repeat' => 1]), 400);

    expect($problem['errors'])->toHaveKey('message');
});

it('convertit les chemins de champs au format de la version C#', function (string $laravel, string $csharp): void {
    expect(ProblemRenderer::toCamelCasePath($laravel))->toBe($csharp);
})->with([
    ['message', 'message'],
    ['sets.0.repCount', 'sets[0].repCount'],
    ['exercises.2.sets.10.values', 'exercises[2].sets[10].values'],
    ['Exercises.0.Sets.1.Reps', 'exercises[0].sets[1].reps'],
    ['', ''],
]);

it('rend les messages de validation en français', function (): void {
    $problem = assertProblem($this->postJson('/ping/echo', ['message' => str_repeat('a', 201), 'repeat' => 11]), 400);

    expect($problem['errors']['message'][0])->toBe('Le champ message ne doit pas dépasser 200 caractères.')
        ->and($problem['errors']['repeat'][0])->toBe('Le champ répétitions doit être compris entre 1 et 10.');
});
