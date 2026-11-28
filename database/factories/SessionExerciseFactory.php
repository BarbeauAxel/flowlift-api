<?php

namespace Database\Factories;

use App\Models\Exercise;
use App\Models\SessionExercise;
use App\Models\WorkoutSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SessionExercise>
 */
final class SessionExerciseFactory extends Factory
{
    protected $model = SessionExercise::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'workout_session_id' => WorkoutSession::factory(),
            'exercise_id' => Exercise::factory(),
            'order' => 1,
        ];
    }
}
