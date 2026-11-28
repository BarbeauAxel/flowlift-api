<?php

namespace App\Models;

use App\Enums\DayOfWeek;
use Carbon\CarbonImmutable;
use Database\Factories\WorkoutFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Programme (table workouts), supprimé logiquement (deleted_at) comme les exercices.
 *
 * @property string $id
 * @property string $name
 * @property DayOfWeek|null $scheduled_day
 * @property bool $is_public
 * @property bool $is_global
 * @property int $likes_count
 * @property string|null $created_by_user_id
 * @property string|null $forked_from_workout_id
 * @property CarbonImmutable|null $deleted_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class Workout extends Entity
{
    /** @use HasFactory<WorkoutFactory> */
    use HasFactory;

    use SoftDeletes;

    public const NAME_MAX_LENGTH = 128;

    /** Valeurs par défaut de l'entité C#. */
    protected $attributes = [
        'is_public' => false,
        'is_global' => false,
        'likes_count' => 0,
    ];

    protected $fillable = ['name', 'scheduled_day', 'is_public', 'is_global', 'created_by_user_id', 'forked_from_workout_id'];

    protected function casts(): array
    {
        return [
            'scheduled_day' => DayOfWeek::class,
            'is_public' => 'boolean',
            'is_global' => 'boolean',
            'likes_count' => 'integer',
            'deleted_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * LA règle de visibilité des programmes (WorkoutVisibility en C#, même règle que les exercices) : non supprimé
     * (portée SoftDeletes) ET (global OU public OU créé par $userId). Invisible → 404 workout_not_found, jamais
     * 403. La modification passe par WorkoutPolicy.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, string $userId): void
    {
        $query->where(fn (Builder $visible) => $visible
            ->where('workouts.is_global', true)
            ->orWhere('workouts.is_public', true)
            ->orWhere('workouts.created_by_user_id', $userId));
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /**
     * Programme d'origine d'une copie, même supprimé.
     *
     * @return BelongsTo<Workout, $this>
     */
    public function forkedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'forked_from_workout_id')->withTrashed();
    }

    /**
     * Lignes du programme, dans l'ordre.
     *
     * @return HasMany<WorkoutExercise, $this>
     */
    public function exercises(): HasMany
    {
        return $this->hasMany(WorkoutExercise::class)->orderBy('order');
    }

    /** @return BelongsToMany<Tag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'workout_tags');
    }

    /** @return HasMany<WorkoutLike, $this> */
    public function likes(): HasMany
    {
        return $this->hasMany(WorkoutLike::class);
    }
}
