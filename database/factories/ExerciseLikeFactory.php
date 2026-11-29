<?php

namespace Database\Factories;

use App\Models\Exercise;
use App\Models\ExerciseLike;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ExerciseLike>
 */
final class ExerciseLikeFactory extends Factory
{
    protected $model = ExerciseLike::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'exercise_id' => Exercise::factory()->public(),
            'liked_at' => now(),
        ];
    }
}
