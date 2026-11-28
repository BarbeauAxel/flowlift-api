<?php

namespace App\Models;

use App\Enums\SetType;
use Carbon\CarbonImmutable;
use Database\Factories\SetFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Série (table sets) : rang, type (Normal par défaut), répétitions et valeurs mesurées.
 *
 * @property string $id
 * @property string $session_exercise_id
 * @property int $order
 * @property SetType $type
 * @property int|null $reps
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class Set extends Entity
{
    /** @use HasFactory<SetFactory> */
    use HasFactory;

    protected $table = 'sets';

    /** Valeur par défaut de l'entité C# (aussi défaut SQL). */
    protected $attributes = ['type' => 'Normal'];

    protected $fillable = ['session_exercise_id', 'order', 'type', 'reps'];

    protected function casts(): array
    {
        return [
            'order' => 'integer',
            'type' => SetType::class,
            'reps' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<SessionExercise, $this> */
    public function sessionExercise(): BelongsTo
    {
        return $this->belongsTo(SessionExercise::class);
    }

    /** @return HasMany<SetValue, $this> */
    public function values(): HasMany
    {
        return $this->hasMany(SetValue::class);
    }
}
