<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\SessionExerciseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Exercice réalisé pendant une séance (table session_exercises).
 *
 * @property string $id
 * @property string $workout_session_id
 * @property string $exercise_id
 * @property int $order
 * @property string|null $score numeric sans précision, lu sous forme de chaîne exacte
 * @property string|null $feedback
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class SessionExercise extends Entity
{
    /** @use HasFactory<SessionExerciseFactory> */
    use HasFactory;

    public const FEEDBACK_MAX_LENGTH = 1000;

    protected $fillable = ['workout_session_id', 'exercise_id', 'order', 'score', 'feedback'];

    protected function casts(): array
    {
        return [
            'order' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<WorkoutSession, $this> */
    public function workoutSession(): BelongsTo
    {
        return $this->belongsTo(WorkoutSession::class);
    }

    /**
     * L'exercice, même supprimé depuis : l'historique reste complet.
     *
     * @return BelongsTo<Exercise, $this>
     */
    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class)->withTrashed();
    }

    /**
     * Séries, dans l'ordre.
     *
     * @return HasMany<Set, $this>
     */
    public function sets(): HasMany
    {
        return $this->hasMany(Set::class)->orderBy('order');
    }

    /** @return BelongsToMany<Tag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'session_exercise_tags');
    }
}
