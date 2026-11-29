<?php

namespace Database\Factories;

use App\Enums\MeasurementType;
use App\Models\Measurement;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Measurement>
 */
final class MeasurementFactory extends Factory
{
    protected $model = Measurement::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'type' => MeasurementType::Weight,
            'value' => '80.50',
            'measured_at' => now(),
        ];
    }
}
