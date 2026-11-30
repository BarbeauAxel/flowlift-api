<?php

use App\Models\Exercise;
use App\Models\Picture;
use App\Services\Images\ImageProcessor;
use App\Services\Storage\FileStorage;
use Database\Seeders\ReferenceData;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\TestImages;

/*
| Image principale des exercices (tests d'image de ExerciseWriteTests en C#).
*/

function exerciseImagePath(string $exerciseId): string
{
    return Exercise::query()->findOrFail($exerciseId)->imagePicture()->firstOrFail()->path;
}

// Porté : Exercise_image_is_processed_replaced_and_deleted
it('processes, replaces and deletes the exercise image', function () {
    $me = newUser();
    $exercise = createExercise($me['token'], 'Image '.uniqueSuffix());
    $url = "/exercises/{$exercise['id']}/image";

    $first = uploadImage($url, TestImages::png(3000, 1500), $me['token'], 'grand.png', 'image/png')->assertOk();
    $firstPath = exerciseImagePath($exercise['id']);
    expect(TestImages::size(storedFile($firstPath)))->toBe([1024, 512])
        ->and(array_keys($first->json()))->toBe(['imageUrl'])
        ->and($first->json('imageUrl'))->toBe("/files/{$firstPath}");

    $detail = getExercise($me['token'], $exercise['id']);
    expect($detail['imageUrl'])->toEndWith($firstPath)
        ->and($detail['pictures'])->toHaveCount(1)
        ->and($detail['pictures'][0]['url'])->toBe($detail['imageUrl'])
        ->and(listExercises($me['token'], 'search='.rawurlencode($exercise['label']))['items'][0]['imageUrl'])->toBe($detail['imageUrl']);

    $picture = Picture::query()->where('path', $firstPath)->sole();
    expect([$picture->exercise_id, $picture->uploaded_by_user_id, $picture->workout_session_id])->toBe([$exercise['id'], $me['id'], null]);

    uploadImage($url, TestImages::jpegWithExif(orientation: 1), $me['token'], 'photo.jpg', 'image/jpeg')->assertOk();
    $secondPath = exerciseImagePath($exercise['id']);
    expect($secondPath)->not->toBe($firstPath)
        ->and(storedFileExists($firstPath))->toBeFalse()
        ->and(getExercise($me['token'], $exercise['id'])['pictures'])->toHaveCount(1);

    api('DELETE', $url, accessToken: $me['token'])->assertNoContent();
    $after = getExercise($me['token'], $exercise['id']);
    expect(storedFileExists($secondPath))->toBeFalse()
        ->and($after['imageUrl'])->toBeNull()
        ->and($after['pictures'])->toBe([])
        ->and(Picture::query()->where('exercise_id', $exercise['id'])->exists())->toBeFalse();
});

// Porté : Image_of_a_public_exercise_of_someone_else_is_forbidden
it('forbids the image of a public exercise of someone else', function () {
    $owner = newUser();
    $other = newUser();
    $exercise = createExercise($owner['token'], 'Public '.uniqueSuffix(), isPublic: true);

    assertProblem(uploadImage("/exercises/{$exercise['id']}/image", TestImages::png(), $other['token'], 'a.png', 'image/png'), 403, 'exercise_forbidden');

    expect(Storage::disk(FileStorage::DISK)->allFiles())->toBe([]); // rien n'est stocké avant le contrôle des droits
});

// Ajouté (règle sans test) : DELETE de l'image sans image → 204.
it('accepts deleting a missing image', function () {
    $me = newUser();
    $exercise = createExercise($me['token'], 'Sans image '.uniqueSuffix());

    api('DELETE', "/exercises/{$exercise['id']}/image", accessToken: $me['token'])->assertNoContent();
});

// Ajouté (règle sans test) : image de plus de 5 Mo et image illisible sur cette route.
it('refuses an image over 5 MB or unreadable on the exercise route', function () {
    $me = newUser();
    $url = '/exercises/'.createExercise($me['token'], 'Refus '.uniqueSuffix())['id'].'/image';
    $tooLarge = "\x89PNG\r\n\x1A\n".str_repeat("\x00", ImageProcessor::MAX_UPLOAD_BYTES + 1 - 8);

    $large = assertProblem(uploadImage($url, $tooLarge, $me['token'], 'grand.png', 'image/png'), 413, 'file_too_large');
    assertProblem(uploadImage($url, TestImages::corruptedPng(), $me['token'], 'corrompu.png', 'image/png'), 400, 'unsupported_image_type');
    assertProblem(uploadImage($url, TestImages::gif(), $me['token'], 'anim.gif', 'image/gif'), 400, 'unsupported_image_type');
    $missing = assertProblem(uploadImage($url, '', $me['token'], field: null), 400);

    expect($large['detail'])->toBe("L'image ne doit pas dépasser 5 Mo.")
        ->and(array_keys($missing['errors']))->toBe(['file'])
        ->and(Storage::disk(FileStorage::DISK)->allFiles())->toBe([]);
});

// Ajouté : l'admin illustre un exercice global ; la photo garde son auteur.
it('lets an admin set the image of a global exercise', function () {
    $admin = newUser(admin: true);

    uploadImage('/exercises/'.ReferenceData::EXERCISE_SQUAT.'/image', TestImages::png(), $admin['token'], 'a.png', 'image/png')->assertOk();

    expect(Exercise::query()->findOrFail(ReferenceData::EXERCISE_SQUAT)->imagePicture()->firstOrFail()->uploaded_by_user_id)->toBe($admin['id']);
});

// Ajouté : si l'enregistrement échoue, le fichier ajouté est supprimé et l'ancienne image reste.
it('removes the new file and keeps the previous image when saving fails', function () {
    $this->withoutContractChecks(); // panne simulée : 500, hors contrat
    $me = newUser();
    $exercise = createExercise($me['token'], 'Échec '.uniqueSuffix());
    $url = "/exercises/{$exercise['id']}/image";
    uploadImage($url, TestImages::png(), $me['token'], 'a.png', 'image/png')->assertOk();
    $previous = exerciseImagePath($exercise['id']);
    DB::statement("create function fail_picture() returns trigger language plpgsql as \$\$ begin raise exception 'échec simulé'; end \$\$");
    DB::statement('create trigger fail_picture before insert on pictures for each row execute function fail_picture()');

    assertProblem(uploadImage($url, TestImages::png(), $me['token'], 'b.png', 'image/png'), 500);

    expect(Storage::disk(FileStorage::DISK)->allFiles())->toBe([$previous])
        ->and(exerciseImagePath($exercise['id']))->toBe($previous);
});

// Ajouté : l'envoi de l'image met à jour updated_at de l'exercice.
it('updates updatedAt when the image changes', function () {
    $me = newUser();
    $exercise = createExercise($me['token'], 'Horodaté '.uniqueSuffix());
    $this->travel(10)->minutes();

    uploadImage("/exercises/{$exercise['id']}/image", TestImages::png(), $me['token'], 'a.png', 'image/png')->assertOk();

    expect(Exercise::query()->findOrFail($exercise['id'])->updated_at->toIso8601String())->toBe(now()->toIso8601String());
});

// Ajouté : anti N+1 du détail, une seule requête SQL quel que soit le nombre de libellés, métriques et photos.
it('reads the detail in a single SQL query', function () {
    $user = actingAsUser();
    $me = auth()->user();
    $exercise = Exercise::factory()->create(['created_by_user_id' => $me?->getAuthIdentifier()]);
    $exercise->tags()->attach([ReferenceData::TAG_CHEST, ReferenceData::TAG_BACK, ReferenceData::TAG_ABS]);
    $exercise->metrics()->attach([ReferenceData::METRIC_WEIGHT, ReferenceData::METRIC_DURATION]);
    foreach (range(1, 3) as $i) {
        Picture::factory()->create(['exercise_id' => $exercise->id, 'path' => "2026/01/photo{$i}.webp"]);
    }

    $response = null;
    $queries = countQueries(function () use ($user, $exercise, &$response): void {
        $response = $user->getJson("/exercises/{$exercise->id}");
    });

    /** @var TestResponse $response */
    $detail = $response->assertOk()->json();
    expect($queries)->toBe(1)
        ->and($detail['tags'])->toHaveCount(3)
        ->and($detail['metrics'])->toHaveCount(2)
        ->and(array_column($detail['pictures'], 'url'))->toBe(['/files/2026/01/photo1.webp', '/files/2026/01/photo2.webp', '/files/2026/01/photo3.webp'])
        ->and($detail['createdBy']['id'] ?? null)->toBe($me?->getAuthIdentifier());
});
