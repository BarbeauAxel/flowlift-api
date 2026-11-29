<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\MetricFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Grandeur mesurée sur une série (table metrics) : poids, durée, distance.
 *
 * @property string $id
 * @property string $key
 * @property string $label
 * @property string $unit
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class Metric extends Entity
{
    /** @use HasFactory<MetricFactory> */
    use HasFactory;

    public const KEY_MAX_LENGTH = 32;

    public const LABEL_MAX_LENGTH = 64;

    public const UNIT_MAX_LENGTH = 16;

    protected $fillable = ['key', 'label', 'unit'];

    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsToMany<Exercise, $this> */
    public function exercises(): BelongsToMany
    {
        return $this->belongsToMany(Exercise::class, 'exercise_metrics');
    }
}
