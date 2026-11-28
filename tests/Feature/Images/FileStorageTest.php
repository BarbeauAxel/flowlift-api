<?php

use App\Http\Resources\MeasurementResource;
use App\Models\Measurement;
use App\Services\Storage\FileStorage;
use App\Support\Json;

/*
| Stockage local des fichiers et nombres décimaux dans le JSON (règles transversales).
*/

// Ajouté (règle sans test en C#) : tout chemin qui sortirait du dossier de stockage est refusé.
it('refuses the path {0} that would leave the storage folder', function (string $key) {
    expect(fn () => app(FileStorage::class)->delete($key))->toThrow(InvalidArgumentException::class, 'hors du stockage');
})->with(['../outside.webp', '2026/../../outside.webp', '/etc/passwd', 'C:/Windows/win.ini', '..\\outside.webp', "2026/01/a\0.webp", '', '.', '2026/..']);

// Ajouté : les clés produites sont « aaaa/mm/<uuid v7 sans tirets>.webp » (mois UTC), relues telles quelles.
it('stores files under aaaa/mm/<uuid>.webp and builds the public URL', function () {
    $storage = app(FileStorage::class);
    $this->travelTo('2026-03-31T23:30:00-02:00'); // 1er avril en UTC

    $key = $storage->save('contenu');

    expect($key)->toMatch('#^2026/04/[0-9a-f]{12}7[0-9a-f]{19}\.webp$#')
        ->and($storage->exists($key))->toBeTrue()
        ->and(storedFile($key))->toBe('contenu')
        ->and($storage->publicUrl($key))->toBe('/files/'.$key)
        ->and($storage->checked('2026/04/./a/../b.webp'))->toBe('2026/04/./a/../b.webp');

    config(['flowlift.storage.public_base_url' => 'https://api.flowlift.app/files/']);
    expect($storage->publicUrl($key))->toBe('https://api.flowlift.app/files/'.$key);

    $storage->delete($key);
    $storage->delete($key); // fichier absent : sans erreur
    expect($storage->exists($key))->toBeFalse();
});

// Ajouté : les décimaux lus en chaîne (numeric) sortent en NOMBRES JSON, sans zéros inutiles, comme en C#.
it('outputs decimals as JSON numbers', function () {
    expect(Json::number('80.50'))->toBe(80.5)
        ->and(Json::number('2140.000'))->toBe(2140)
        ->and(Json::number('0'))->toBe(0)
        ->and(Json::number('0.125'))->toBe(0.125)
        ->and(Json::number('-3.10'))->toBe(-3.1);

    $auth = registerUser();
    $created = api('POST', '/me/measurements', ['type' => 'Weight', 'value' => 79.9], $auth['accessToken'])->assertCreated();
    api('POST', '/me/measurements', ['type' => 'Height', 'value' => 180], $auth['accessToken'])->assertCreated();
    $me = api('GET', '/me', accessToken: $auth['accessToken']);

    expect(Measurement::query()->findOrFail($created->json('id'))->value)->toBe('79.90') // chaîne exacte en PHP
        ->and($created->getContent())->toContain('"value":79.9')
        ->and($me->getContent())->toContain('"value":79.9,')->toContain('"value":180,')
        ->and(MeasurementResource::shape(Measurement::query()->findOrFail($created->json('id')))['value'])->toBeFloat()
        ->and(json_decode($me->getContent(), false)->latestHeight->value)->toBeInt();
});
