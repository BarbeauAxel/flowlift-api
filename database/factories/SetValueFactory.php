<?php

namespace Database\Factories;

use App\Models\Metric;
use App\Models\Set;
use App\Models\SetValue;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SetValue>
 */
final class SetValueFactory extends Factory
{
    protected $model = SetValue::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'set_id' => Set::factory(),
            'metric_id' => Metric::factory(),
            'value' => '80.000',
        ];
    }
}
