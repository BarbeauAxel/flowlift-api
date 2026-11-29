<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\Workout;
use App\Models\WorkoutLike;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WorkoutLike>
 */
final class WorkoutLikeFactory extends Factory
{
    protected $model = WorkoutLike::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'workout_id' => Workout::factory()->public(),
            'liked_at' => now(),
        ];
    }
}
