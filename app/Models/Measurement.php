<?php

namespace App\Models;

use App\Enums\MeasurementType;
use Carbon\CarbonImmutable;
use Database\Factories\MeasurementFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mesure corporelle (table measurements) : poids en kg, taille en cm.
 *
 * @property string $id
 * @property string $user_id
 * @property MeasurementType $type
 * @property string $value numeric(6,2), lu sous forme de chaîne exacte (« 80.50 »)
 * @property CarbonImmutable $measured_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class Measurement extends Entity
{
    /** @use HasFactory<MeasurementFactory> */
    use HasFactory;

    protected $fillable = ['user_id', 'type', 'value', 'measured_at'];

    protected function casts(): array
    {
        return [
            'type' => MeasurementType::class,
            'value' => 'decimal:2',
            'measured_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
