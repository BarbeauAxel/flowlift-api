<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\WorkoutExerciseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ligne de programme (table workout_exercises) : un exercice, son rang et ses objectifs.
 *
 * @property string $id
 * @property string $workout_id
 * @property string $exercise_id
 * @property int $order
 * @property int|null $target_sets
 * @property int|null $target_reps
 * @property int|null $rest_time_seconds
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class WorkoutExercise extends Entity
{
    /** @use HasFactory<WorkoutExerciseFactory> */
    use HasFactory;

    protected $fillable = ['workout_id', 'exercise_id', 'order', 'target_sets', 'target_reps', 'rest_time_seconds'];

    protected function casts(): array
    {
        return [
            'order' => 'integer',
            'target_sets' => 'integer',
            'target_reps' => 'integer',
            'rest_time_seconds' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Workout, $this> */
    public function workout(): BelongsTo
    {
        return $this->belongsTo(Workout::class)->withTrashed();
    }

    /**
     * L'exercice, même supprimé : un programme garde ses lignes.
     *
     * @return BelongsTo<Exercise, $this>
     */
    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class)->withTrashed();
    }
}
