<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\WorkoutSessionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Séance (table workout_sessions), éventuellement issue d'un programme.
 *
 * @property string $id
 * @property string $user_id
 * @property string|null $workout_id
 * @property string $name
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable|null $ended_at
 * @property string|null $feedback
 * @property string|null $score numeric sans précision, lu sous forme de chaîne exacte
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class WorkoutSession extends Entity
{
    /** @use HasFactory<WorkoutSessionFactory> */
    use HasFactory;

    public const NAME_MAX_LENGTH = 128;

    public const FEEDBACK_MAX_LENGTH = 1000;

    protected $fillable = ['user_id', 'workout_id', 'name', 'started_at', 'ended_at', 'feedback', 'score'];

    protected function casts(): array
    {
        return [
            'started_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Le programme d'origine, même supprimé : l'historique reste complet.
     *
     * @return BelongsTo<Workout, $this>
     */
    public function workout(): BelongsTo
    {
        return $this->belongsTo(Workout::class)->withTrashed();
    }

    /**
     * Exercices réalisés, dans l'ordre.
     *
     * @return HasMany<SessionExercise, $this>
     */
    public function exercises(): HasMany
    {
        return $this->hasMany(SessionExercise::class)->orderBy('order');
    }

    /** @return BelongsToMany<Tag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'workout_session_tags');
    }

    /** @return HasMany<Picture, $this> */
    public function pictures(): HasMany
    {
        return $this->hasMany(Picture::class);
    }
}
