<?php

use App\Models\Exercise;
use App\Models\ExerciseLike;
use Database\Seeders\ReferenceData;
use Illuminate\Support\Facades\DB;

/*
| Likes d'exercice en parallèle RÉEL (ExerciseLikeTests.Twenty_parallel_likes_from_twenty_users_count_exactly_twenty
| en C#) : chaque requête part d'un processus PHP séparé, avec sa propre connexion PostgreSQL, et toutes partent
| ensemble. Les données sont validées en base, hors de toute transaction de test, puis supprimées.
*/

beforeEach(fn () => prepareConcurrency());

afterEach(function () {
    Exercise::withTrashed()->where('label', 'like', 'Populaire concurrent %')->forceDelete();
    cleanUpConcurrency();
});

// Porté : Twenty_parallel_likes_from_twenty_users_count_exactly_twenty
it('counts exactly twenty for twenty users liking an exercise in parallel, twice each', function () {
    $owner = concurrencyUser();
    $exercise = Exercise::factory()->create(['label' => 'Populaire concurrent '.uniqueSuffix(), 'is_public' => true, 'created_by_user_id' => $owner->id]);
    $exercise->tags()->attach(ReferenceData::TAG_CHEST);
    $tokens = array_map(fn (): string => accessTokenFor(concurrencyUser()), range(1, 20));

    // Chaque utilisateur like deux fois : 40 requêtes, 40 processus, en même temps.
    $likes = parallelRequests('PUT', "/exercises/{$exercise->id}/like", [...$tokens, ...$tokens]);

    expect(array_unique($likes))->toBe([204])
        ->and($likes)->toHaveCount(40)
        ->and(DB::table('exercises')->where('id', $exercise->id)->value('likes_count'))->toBe(20)
        ->and(ExerciseLike::query()->where('exercise_id', $exercise->id)->count())->toBe(20);

    $unlikes = parallelRequests('DELETE', "/exercises/{$exercise->id}/like", $tokens);

    expect(array_unique($unlikes))->toBe([204])
        ->and(DB::table('exercises')->where('id', $exercise->id)->value('likes_count'))->toBe(0)
        ->and(ExerciseLike::query()->where('exercise_id', $exercise->id)->count())->toBe(0);
});
