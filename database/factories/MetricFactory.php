<?php

namespace Database\Factories;

use App\Models\Metric;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Metric>
 */
final class MetricFactory extends Factory
{
    protected $model = Metric::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'key' => 'm_'.Str::lower(Str::random(10)),
            'label' => 'Grandeur',
            'unit' => 'u',
        ];
    }
}
