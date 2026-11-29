<?php

namespace App\Models;

use App\Enums\TagType;
use App\Support\Visibility\TagVisibility;
use Carbon\CarbonImmutable;
use Database\Factories\TagFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Libellé (table tags) : global (created_by_user_id NULL) ou personnel. Libellé unique par propriétaire,
 * sans tenir compte de la casse, NULL compris (ix_tags_created_by_user_id_label_lower).
 *
 * @property string $id
 * @property string $label
 * @property TagType $type
 * @property string|null $created_by_user_id
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class Tag extends Entity
{
    /** @use HasFactory<TagFactory> */
    use HasFactory;

    public const LABEL_MAX_LENGTH = 64;

    protected $fillable = ['label', 'type', 'created_by_user_id'];

    protected function casts(): array
    {
        return [
            'type' => TagType::class,
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * Libellés visibles par $userId : globaux et les siens ({@see TagVisibility}).
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, string $userId): void
    {
        $query->whereRaw(TagVisibility::sql('tags'), [$userId]);
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /** @return BelongsToMany<Exercise, $this> */
    public function exercises(): BelongsToMany
    {
        return $this->belongsToMany(Exercise::class, 'exercise_tags');
    }

    /** @return BelongsToMany<Workout, $this> */
    public function workouts(): BelongsToMany
    {
        return $this->belongsToMany(Workout::class, 'workout_tags');
    }

    /** @return BelongsToMany<WorkoutSession, $this> */
    public function workoutSessions(): BelongsToMany
    {
        return $this->belongsToMany(WorkoutSession::class, 'workout_session_tags');
    }

    /** @return BelongsToMany<SessionExercise, $this> */
    public function sessionExercises(): BelongsToMany
    {
        return $this->belongsToMany(SessionExercise::class, 'session_exercise_tags');
    }
}
