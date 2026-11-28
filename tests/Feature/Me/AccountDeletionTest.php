<?php

use App\Auth\Google\GoogleIdentity;
use App\Models\Exercise;
use App\Models\Measurement;
use App\Models\PersonalAccessToken;
use App\Models\Picture;
use App\Models\RefreshToken;
use App\Models\SessionExercise;
use App\Models\Set;
use App\Models\User;
use App\Models\Workout;
use App\Models\WorkoutSession;
use App\Services\Storage\FileStorage;
use Database\Seeders\ReferenceData;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\TestImages;

/*
| DELETE /me, suppression du compte (AccountDeletionTests en C#).
*/

function deleteMe(?string $password, string $accessToken): TestResponse
{
    return api('DELETE', '/me', ['password' => $password], $accessToken);
}

/** Image stockée et rattachée (exercice ou séance), comme un envoi : la ligne Picture et son fichier. */
function storedPicture(array $attributes): Picture
{
    $key = app(FileStorage::class)->save(TestImages::encode('webp'));

    return Picture::factory()->create(['path' => $key] + $attributes);
}

// Porté : Wrong_or_missing_password_returns_401_and_deletes_nothing (2 cas)
it('returns 401 and deletes nothing with a wrong or missing password ({0})', function (?string $password) {
    $auth = registerUser();

    assertProblem(deleteMe($password, $auth['accessToken']), 401, 'invalid_credentials');

    expect(User::query()->whereKey($auth['user']['id'])->exists())->toBeTrue();
    api('GET', '/me', accessToken: $auth['accessToken'])->assertOk();
})->with(['Mauvais1234', null]);

// Porté : Deleting_the_account_removes_private_data_keeps_public_content_and_files
it('removes the private data, keeps the public content and deletes the files', function () {
    $auth = registerUser();
    $userId = $auth['user']['id'];
    uploadImage('/me/avatar', TestImages::encode('png'), $auth['accessToken'], 'a.png', 'image/png')->assertOk();
    api('POST', '/me/measurements', ['type' => 'Weight', 'value' => 80], $auth['accessToken'])->assertCreated();
    $privateExercise = Exercise::factory()->create(['created_by_user_id' => $userId]);
    $publicExercise = Exercise::factory()->public()->create(['created_by_user_id' => $userId]);
    $privateWorkout = Workout::factory()->create(['name' => 'Privé', 'created_by_user_id' => $userId]);
    $publicWorkout = Workout::factory()->public()->create(['name' => 'Public', 'created_by_user_id' => $userId]);
    $session = WorkoutSession::factory()->create(['user_id' => $userId, 'started_at' => now()->subHours(2), 'ended_at' => now()->subHour()]);
    $line = SessionExercise::factory()->create(['workout_session_id' => $session->id, 'exercise_id' => ReferenceData::EXERCISE_SQUAT]);
    Set::factory()->create(['session_exercise_id' => $line->id, 'reps' => 5]);
    $sessionPhoto = storedPicture(['uploaded_by_user_id' => $userId, 'workout_session_id' => $session->id]);
    $avatarPath = User::query()->findOrFail($userId)->avatarPicture()->firstOrFail()->path;

    deleteMe(TEST_PASSWORD, $auth['accessToken'])->assertNoContent();

    expect(User::query()->whereKey($userId)->exists())->toBeFalse()
        ->and(Measurement::query()->where('user_id', $userId)->exists())->toBeFalse()
        ->and(WorkoutSession::query()->whereKey($session->id)->exists())->toBeFalse()
        ->and(RefreshToken::query()->where('user_id', $userId)->exists())->toBeFalse()
        ->and(Picture::query()->where('uploaded_by_user_id', $userId)->orWhere('id', $sessionPhoto->id)->orWhere('path', $avatarPath)->exists())->toBeFalse()
        // Contenu privé : supprimé logiquement (invisible) ; contenu public : conservé sans créateur.
        ->and(Exercise::query()->whereKey($privateExercise->id)->exists())->toBeFalse()
        ->and(Workout::query()->whereKey($privateWorkout->id)->exists())->toBeFalse()
        ->and(Exercise::withTrashed()->findOrFail($privateExercise->id)->deleted_at?->toIso8601String())->toBe('2026-01-15T10:30:00+00:00')
        ->and(Workout::query()->findOrFail($publicWorkout->id)->created_by_user_id)->toBeNull()
        ->and(Exercise::query()->findOrFail($publicExercise->id)->created_by_user_id)->toBeNull()
        ->and(storedFileExists($avatarPath))->toBeFalse()
        ->and(storedFileExists($sessionPhoto->path))->toBeFalse();

    // Les jetons ne fonctionnent plus : refresh supprimé en cascade, jeton d'accès supprimé (pas de clé
    // étrangère sur personal_access_tokens).
    assertProblem(postRefresh($auth['refreshToken']), 401, 'invalid_refresh_token');
    assertProblem(api('GET', '/me', accessToken: $auth['accessToken']), 401);
    expect(PersonalAccessToken::query()->where('tokenable_id', $userId)->exists())->toBeFalse();
});

// Porté : Pictures_of_private_exercises_are_deleted_but_public_ones_are_kept
// (images d'exercice créées directement : la route d'envoi des images d'exercice arrive avec la phase exercices)
it('deletes the pictures of private exercises and keeps the public ones', function () {
    $auth = registerUser();
    $userId = $auth['user']['id'];
    $privateExercise = Exercise::factory()->create(['created_by_user_id' => $userId]);
    $publicExercise = Exercise::factory()->public()->create(['created_by_user_id' => $userId]);
    $private = storedPicture(['uploaded_by_user_id' => $userId, 'exercise_id' => $privateExercise->id]);
    $public = storedPicture(['uploaded_by_user_id' => $userId, 'exercise_id' => $publicExercise->id]);
    $privateExercise->update(['image_picture_id' => $private->id]);
    $publicExercise->update(['image_picture_id' => $public->id]);

    deleteMe(TEST_PASSWORD, $auth['accessToken'])->assertNoContent();

    expect(storedFileExists($private->path))->toBeFalse()
        ->and(storedFileExists($public->path))->toBeTrue()
        ->and(Picture::query()->whereKey($private->id)->exists())->toBeFalse()
        ->and(Picture::query()->findOrFail($public->id)->uploaded_by_user_id)->toBeNull() // l'auteur a supprimé son compte
        ->and(Exercise::query()->findOrFail($publicExercise->id)->image_picture_id)->toBe($public->id)
        ->and(User::query()->whereKey($userId)->exists())->toBeFalse();
});

// Ajouté (règle sans test) : photos des exercices privés DÉJÀ supprimés logiquement avant.
it('also deletes the pictures of private exercises already soft-deleted', function () {
    $auth = registerUser();
    $exercise = Exercise::factory()->create(['created_by_user_id' => $auth['user']['id']]);
    $picture = storedPicture(['exercise_id' => $exercise->id]);
    $this->travel(-1)->day();
    $exercise->delete();
    $this->travel(1)->day();
    $deletedAt = Exercise::withTrashed()->findOrFail($exercise->id)->deleted_at;

    deleteMe(TEST_PASSWORD, $auth['accessToken'])->assertNoContent();

    expect(Picture::query()->whereKey($picture->id)->exists())->toBeFalse()
        ->and(storedFileExists($picture->path))->toBeFalse()
        ->and(Exercise::withTrashed()->findOrFail($exercise->id)->deleted_at?->equalTo($deletedAt))->toBeTrue(); // date d'origine gardée
});

// Porté : Google_only_account_is_deleted_without_password
it('deletes a Google-only account without a password', function () {
    $google = fakeGoogle();
    $identity = new GoogleIdentity('g-'.uniqueSuffix(), uniqueSuffix().'@gmail.com', true);
    $auth = api('POST', '/auth/google', ['idToken' => $google->issue($identity), 'username' => 'g_'.uniqueSuffix()])->assertOk()->json();

    app('auth')->forgetGuards();
    $this->withHeader('Authorization', 'Bearer '.$auth['accessToken'])->delete('/me')->assertNoContent(); // sans corps

    expect(User::query()->whereKey($auth['user']['id'])->exists())->toBeFalse();
});

// Ajouté (règle sans test) : un échec de suppression de fichier n'interrompt rien (journalisé).
it('only logs a failure to delete a file after the account deletion', function () {
    $auth = registerUser();
    uploadImage('/me/avatar', TestImages::encode('png'), $auth['accessToken'])->assertOk();
    $storage = Mockery::mock(FileStorage::class)->makePartial();
    $storage->shouldReceive('delete')->andThrow(new RuntimeException('disque en lecture seule'));
    app()->instance(FileStorage::class, $storage);
    Log::spy();

    deleteMe(TEST_PASSWORD, $auth['accessToken'])->assertNoContent();

    expect(User::query()->whereKey($auth['user']['id'])->exists())->toBeFalse();
    Log::shouldHaveReceived('warning')->withArgs(fn (string $message): bool => str_contains($message, 'Impossible de supprimer le fichier'))->once();
});

// Ajouté (correction du bug C#) : avec le jeton d'un compte supprimé, TOUTE route répond 401 (POST
// /me/measurements répondait 500 sur la clé étrangère). Jeton supprimé avec le compte, ou resté (compte supprimé
// hors de l'API) : 401, avec account_not_found dans le second cas.
it('answers 401 on every route with the token of a deleted account', function () {
    $auth = registerUser();
    deleteMe(TEST_PASSWORD, $auth['accessToken'])->assertNoContent();

    foreach ([['GET', '/me'], ['POST', '/me/measurements'], ['GET', '/me/stats'], ['PUT', '/me/password'], ['DELETE', '/me/avatar']] as [$method, $uri]) {
        assertProblem(api($method, $uri, ['type' => 'Weight', 'value' => 80], $auth['accessToken']), 401);
    }

    // Compte supprimé sans passer par DELETE /me : le jeton existe encore.
    $other = registerUser();
    DB::table('users')->where('id', $other['user']['id'])->delete();
    foreach ([['GET', '/me'], ['POST', '/me/measurements'], ['GET', '/me/measurements?type=Weight'], ['GET', '/does-not-exist']] as [$method, $uri]) {
        $problem = assertProblem(api($method, $uri, ['type' => 'Weight', 'value' => 80], $other['accessToken']), 401, 'account_not_found');
        expect($problem['detail'])->toBe("Ce compte n'existe plus.");
    }
});
