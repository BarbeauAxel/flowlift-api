<?php

use App\Models\Picture;
use App\Models\User;
use App\Services\Images\ImageProcessor;
use App\Services\Storage\FileStorage;
use Tests\Support\TestImages;

/*
| PUT et DELETE /me/avatar (AvatarTests en C#).
*/

function currentAvatar(string $userId): Picture
{
    return User::query()->findOrFail($userId)->avatarPicture()->firstOrFail();
}

// Porté : Valid_image_becomes_the_avatar (3 cas)
it('makes a valid {0} image the avatar', function (string $format) {
    $auth = registerUser();

    $response = uploadImage('/me/avatar', TestImages::encode($format), $auth['accessToken'])->assertOk();

    $avatarUrl = $response->json('avatarUrl');
    expect(array_keys($response->json()))->toBe(['avatarUrl'])
        ->and($avatarUrl)->toStartWith('/files/')->toEndWith('.webp') // toujours réencodée en WebP
        ->and($avatarUrl)->toMatch('#^/files/2026/01/[0-9a-f]{32}\.webp$#')
        ->and(api('GET', '/me', accessToken: $auth['accessToken'])->json('avatarUrl'))->toBe($avatarUrl);

    $avatar = currentAvatar($auth['user']['id']);
    expect($avatar->uploaded_by_user_id)->toBe($auth['user']['id'])
        ->and($avatar->exercise_id)->toBeNull()
        ->and($avatar->workout_session_id)->toBeNull()
        ->and(storedFileExists($avatar->path))->toBeTrue();
})->with(['png', 'jpeg', 'webp']);

// Porté : Text_file_renamed_as_png_is_rejected
it('rejects a text file renamed as png', function () {
    $auth = registerUser();

    $problem = assertProblem(uploadImage('/me/avatar', 'pas une image, juste du texte', $auth['accessToken'], 'avatar.png', 'image/png'), 400, 'unsupported_image_type');
    expect($problem['detail'])->toBe('Image illisible ou format non pris en charge : JPEG, PNG ou WebP uniquement.');
});

// Porté : Image_over_5_MB_is_rejected
it('rejects an image over 5 MB', function () {
    $auth = registerUser();
    $tooLarge = "\x89PNG\r\n\x1A\n".str_repeat("\x00", ImageProcessor::MAX_UPLOAD_BYTES + 1 - 8);

    $problem = assertProblem(uploadImage('/me/avatar', $tooLarge, $auth['accessToken'], 'avatar.png', 'image/png'), 413, 'file_too_large');
    expect($problem['detail'])->toBe("L'image ne doit pas dépasser 5 Mo.");
});

// Porté : Replacing_the_avatar_deletes_the_previous_file_and_row
it('deletes the previous file and row when replacing the avatar', function () {
    $auth = registerUser();
    uploadImage('/me/avatar', TestImages::encode('png'), $auth['accessToken'], 'a.png', 'image/png')->assertOk();
    $first = currentAvatar($auth['user']['id']);

    uploadImage('/me/avatar', TestImages::encode('jpeg'), $auth['accessToken'], 'b.jpg', 'image/jpeg')->assertOk();
    $second = currentAvatar($auth['user']['id']);

    expect($second->id)->not->toBe($first->id)
        ->and(storedFileExists($first->path))->toBeFalse()
        ->and(storedFileExists($second->path))->toBeTrue()
        ->and(Picture::query()->whereKey($first->id)->exists())->toBeFalse();
});

// Porté : Deleting_the_avatar_removes_file_and_row
it('removes the file and the row when deleting the avatar', function () {
    $auth = registerUser();
    uploadImage('/me/avatar', TestImages::encode('webp'), $auth['accessToken'], 'a.webp', 'image/webp')->assertOk();
    $avatar = currentAvatar($auth['user']['id']);

    api('DELETE', '/me/avatar', accessToken: $auth['accessToken'])->assertNoContent();

    expect(storedFileExists($avatar->path))->toBeFalse()
        ->and(api('GET', '/me', accessToken: $auth['accessToken'])->json('avatarUrl'))->toBeNull()
        ->and(Picture::query()->whereKey($avatar->id)->exists())->toBeFalse();
});

// Ajouté (règle sans test) : DELETE /me/avatar sans avatar → 204, sans effet.
it('returns 204 without effect when deleting a missing avatar', function () {
    $auth = registerUser();

    api('DELETE', '/me/avatar', accessToken: $auth['accessToken'])->assertNoContent();

    expect(Picture::query()->count())->toBe(0);
});

// Porté : Missing_file_returns_400
it('returns 400 when the file is missing', function () {
    $auth = registerUser();

    expect(assertProblem(uploadImage('/me/avatar', '', $auth['accessToken'], field: null), 400)['errors'])->toHaveKey('file');
});

// Ajouté (règle sans test) : si l'enregistrement en base échoue, le fichier ajouté est supprimé.
it('deletes the stored file when saving the picture fails', function () {
    $this->withoutContractChecks(); // panne simulée : 500, hors contrat
    $auth = registerUser();
    Picture::creating(fn () => throw new RuntimeException('base indisponible'));

    assertProblem(uploadImage('/me/avatar', TestImages::encode('png'), $auth['accessToken']), 500);

    expect(Storage::disk(FileStorage::DISK)->allFiles())->toBe([])
        ->and(User::query()->findOrFail($auth['user']['id'])->avatar_picture_id)->toBeNull();
});

// Ajouté : un échec de suppression de l'ancien fichier est journalisé, jamais remonté au client.
it('only logs a failure to delete the previous avatar file', function () {
    $auth = registerUser();
    uploadImage('/me/avatar', TestImages::encode('png'), $auth['accessToken'])->assertOk();
    $first = currentAvatar($auth['user']['id']);
    $storage = Mockery::mock(FileStorage::class)->makePartial();
    $storage->shouldReceive('delete')->andThrow(new RuntimeException('disque en lecture seule'));
    app()->instance(FileStorage::class, $storage);
    Log::spy();

    uploadImage('/me/avatar', TestImages::encode('jpeg'), $auth['accessToken'])->assertOk();

    expect(storedFileExists($first->path))->toBeTrue();
    Log::shouldHaveReceived('warning')->withArgs(fn (string $message): bool => str_contains($message, $first->path))->once();
});

// Ajouté : les fichiers sont servis sans authentification sous /files, en WebP, avec un cache long.
it('serves the stored files under /files without authentication', function () {
    $auth = registerUser();
    $url = uploadImage('/me/avatar', TestImages::encode('png'), $auth['accessToken'])->assertOk()->json('avatarUrl');

    app('auth')->forgetGuards();
    $response = $this->get($url)->assertOk();

    expect($response->headers->get('Content-Type'))->toBe('image/webp')
        ->and($response->headers->get('Cache-Control'))->toContain('immutable')
        ->and(substr((string) file_get_contents($response->baseResponse->getFile()->getPathname()), 8, 4))->toBe('WEBP');
    assertProblem($this->getJson('/files/2026/01/absent.webp'), 404);
    assertProblem($this->getJson('/files/../.env'), 404);
});
