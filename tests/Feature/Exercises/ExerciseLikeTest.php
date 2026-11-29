<?php

use App\Models\Exercise;
use App\Models\ExerciseLike;

/*
| Likes des exercices (ExerciseLikeTests en C#). Le test de concurrence réel (20 utilisateurs en parallèle) est
| dans tests/Concurrency : il a besoin de données validées, visibles par d'autres connexions.
*/

// Porté : Liking_twice_counts_once_and_unliking_without_like_is_silent
it('counts a double like once and accepts an unlike without like', function () {
    $me = newUser();
    $exercise = createExercise($me['token'], 'Like '.uniqueSuffix(), isPublic: true);
    $url = "/exercises/{$exercise['id']}/like";

    api('PUT', $url, accessToken: $me['token'])->assertNoContent();
    api('PUT', $url, accessToken: $me['token'])->assertNoContent();
    $liked = getExercise($me['token'], $exercise['id']);

    api('DELETE', $url, accessToken: $me['token'])->assertNoContent();
    api('DELETE', $url, accessToken: $me['token'])->assertNoContent();
    $unliked = getExercise($me['token'], $exercise['id']);

    expect([$liked['likesCount'], $liked['likedByMe']])->toBe([1, true])
        ->and([$unliked['likesCount'], $unliked['likedByMe']])->toBe([0, false])
        ->and(ExerciseLike::query()->where('exercise_id', $exercise['id'])->count())->toBe(0);
});

// Porté : Like_can_be_removed_after_the_exercise_became_private
it('lets a like be removed after the exercise became private', function () {
    $owner = newUser();
    $fan = newUser();
    $exercise = createExercise($owner['token'], 'Bientôt privé '.uniqueSuffix(), isPublic: true);
    api('PUT', "/exercises/{$exercise['id']}/like", accessToken: $fan['token'])->assertNoContent();
    api('PATCH', "/exercises/{$exercise['id']}", ['isPublic' => false], $owner['token'])->assertOk();

    api('DELETE', "/exercises/{$exercise['id']}/like", accessToken: $fan['token'])->assertNoContent();

    expect(getExercise($owner['token'], $exercise['id'])['likesCount'])->toBe(0);
    // Sans like, l'exercice devenu invisible répond 404.
    assertProblem(api('DELETE', "/exercises/{$exercise['id']}/like", accessToken: $fan['token']), 404, 'exercise_not_found');
});

// Ajouté (règle sans test) : like d'un exercice supprimé → 404 ; retirer un like existant reste possible.
it('answers 404 when liking a deleted exercise', function () {
    $owner = newUser();
    $fan = newUser();
    $exercise = createExercise($owner['token'], 'Supprimé '.uniqueSuffix(), isPublic: true);
    api('PUT', "/exercises/{$exercise['id']}/like", accessToken: $fan['token'])->assertNoContent();
    api('DELETE', "/exercises/{$exercise['id']}", accessToken: $owner['token'])->assertNoContent();

    assertProblem(api('PUT', "/exercises/{$exercise['id']}/like", accessToken: $owner['token']), 404, 'exercise_not_found');
    api('DELETE', "/exercises/{$exercise['id']}/like", accessToken: $fan['token'])->assertNoContent();

    expect(Exercise::withTrashed()->findOrFail($exercise['id'])->likes_count)->toBe(0);
});

// Ajouté (règle sans test) : le compteur ne descend jamais sous 0, même s'il diverge des lignes.
it('never lets the counter go below zero', function () {
    $me = newUser();
    $exercise = createExercise($me['token'], 'Divergent '.uniqueSuffix(), isPublic: true);
    api('PUT', "/exercises/{$exercise['id']}/like", accessToken: $me['token'])->assertNoContent();
    Exercise::query()->whereKey($exercise['id'])->toBase()->update(['likes_count' => 0]);

    api('DELETE', "/exercises/{$exercise['id']}/like", accessToken: $me['token'])->assertNoContent();

    expect(Exercise::query()->findOrFail($exercise['id'])->likes_count)->toBe(0)
        ->and(ExerciseLike::query()->where('exercise_id', $exercise['id'])->exists())->toBeFalse();
});

// Ajouté : le like enregistre la date de l'horloge et ne modifie pas updated_at de l'exercice.
it('records the like date without touching the exercise', function () {
    $me = newUser();
    $exercise = createExercise($me['token'], 'Daté '.uniqueSuffix(), isPublic: true);
    $this->travel(10)->minutes();

    api('PUT', "/exercises/{$exercise['id']}/like", accessToken: $me['token'])->assertNoContent();

    $like = ExerciseLike::query()->where('exercise_id', $exercise['id'])->sole();
    expect($like->liked_at->toIso8601String())->toBe(now()->toIso8601String())
        ->and($like->user_id)->toBe($me['id'])
        ->and(Exercise::query()->findOrFail($exercise['id'])->updated_at->toIso8601String())->toBe(now()->subMinutes(10)->toIso8601String());
});
