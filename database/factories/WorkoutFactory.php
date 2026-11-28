<?php

namespace Database\Factories;

use App\Models\Workout;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Workout>
 */
final class WorkoutFactory extends Factory
{
    protected $model = Workout::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Programme '.Str::random(10),
            'scheduled_day' => null,
            'is_public' => false,
            'is_global' => false,
            'created_by_user_id' => null,
        ];
    }

    public function public(): static
    {
        return $this->state(fn (): array => ['is_public' => true]);
    }
}
