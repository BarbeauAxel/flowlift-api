<?php

use App\Models\Workout;
use App\Models\WorkoutExercise;
use App\Models\WorkoutLike;
use Database\Seeders\ReferenceData;
use Illuminate\Support\Facades\DB;

/*
| Likes de programme en parallèle RÉEL (WorkoutContentTests.Twenty_parallel_likes_count_exactly_twenty en C#), même
| mécanique que les exercices : processus séparés, départ simultané, données validées puis supprimées.
*/

beforeEach(fn () => prepareConcurrency());

afterEach(function () {
    Workout::withTrashed()->where('name', 'like', 'Populaire concurrent %')->forceDelete();
    cleanUpConcurrency();
});

// Porté : Twenty_parallel_likes_count_exactly_twenty
it('counts exactly twenty for twenty users liking a workout in parallel, twice each', function () {
    $owner = concurrencyUser();
    $workout = Workout::factory()->create(['name' => 'Populaire concurrent '.uniqueSuffix(), 'is_public' => true, 'created_by_user_id' => $owner->id]);
    WorkoutExercise::factory()->create(['workout_id' => $workout->id, 'exercise_id' => ReferenceData::EXERCISE_SQUAT]);
    $tokens = array_map(fn (): string => accessTokenFor(concurrencyUser()), range(1, 20));

    $likes = parallelRequests('PUT', "/workouts/{$workout->id}/like", [...$tokens, ...$tokens]);

    expect(array_unique($likes))->toBe([204])
        ->and($likes)->toHaveCount(40)
        ->and(DB::table('workouts')->where('id', $workout->id)->value('likes_count'))->toBe(20)
        ->and(WorkoutLike::query()->where('workout_id', $workout->id)->count())->toBe(20);

    // Un liker voit 20 likes et le sien, comme en C#.
    $liked = api('GET', "/workouts/{$workout->id}", accessToken: $tokens[0])->assertOk();
    expect([$liked->json('likesCount'), $liked->json('likedByMe')])->toBe([20, true]);

    // Tous retirent leur like en même temps, plus un retrait sans like : 204 partout.
    $unlikes = parallelRequests('DELETE', "/workouts/{$workout->id}/like", [...$tokens, $tokens[0]]);

    expect(array_unique($unlikes))->toBe([204])
        ->and(DB::table('workouts')->where('id', $workout->id)->value('likes_count'))->toBe(0)
        ->and(WorkoutLike::query()->where('workout_id', $workout->id)->count())->toBe(0);
});
