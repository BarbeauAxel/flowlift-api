<?php

namespace Database\Factories;

use App\Models\Exercise;
use App\Models\Workout;
use App\Models\WorkoutExercise;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WorkoutExercise>
 */
final class WorkoutExerciseFactory extends Factory
{
    protected $model = WorkoutExercise::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'workout_id' => Workout::factory(),
            'exercise_id' => Exercise::factory(),
            'order' => 1,
            'target_sets' => 3,
            'target_reps' => 10,
            'rest_time_seconds' => 90,
        ];
    }
}
