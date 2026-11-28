<?php

namespace Database\Factories;

use App\Enums\SetType;
use App\Models\SessionExercise;
use App\Models\Set;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Set>
 */
final class SetFactory extends Factory
{
    protected $model = Set::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'session_exercise_id' => SessionExercise::factory(),
            'order' => 1,
            'type' => SetType::Normal,
            'reps' => 10,
        ];
    }
}
