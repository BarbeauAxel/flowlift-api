<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ExerciseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Exercice (table exercises), supprimé logiquement (deleted_at) : masqué des requêtes par défaut, mais
 * toujours chargé depuis l'historique (lignes de séance et de programme, en withTrashed).
 *
 * @property string $id
 * @property string $label
 * @property int $difficulty de 1 à 5
 * @property bool $is_public
 * @property bool $is_global
 * @property int $likes_count
 * @property string|null $created_by_user_id
 * @property CarbonImmutable|null $deleted_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property string|null $image_picture_id
 */
final class Exercise extends Entity
{
    /** @use HasFactory<ExerciseFactory> */
    use HasFactory;

    use SoftDeletes;

    public const LABEL_MAX_LENGTH = 128;

    /** Valeurs par défaut de l'entité C#. */
    protected $attributes = [
        'difficulty' => 1,
        'is_public' => false,
        'is_global' => false,
        'likes_count' => 0,
    ];

    protected $fillable = ['label', 'difficulty', 'is_public', 'is_global', 'created_by_user_id', 'image_picture_id'];

    protected function casts(): array
    {
        return [
            'difficulty' => 'integer',
            'is_public' => 'boolean',
            'is_global' => 'boolean',
            'likes_count' => 'integer',
            'deleted_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * LA règle de visibilité des exercices (ExerciseVisibility en C#) : non supprimé (portée SoftDeletes) ET
     * (global OU public OU créé par $userId). Toute route qui lit, modifie, like ou illustre un exercice part de
     * là : un exercice invisible répond 404 exercise_not_found, jamais 403. La modification, elle, passe par
     * ExercisePolicy.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, string $userId): void
    {
        $query->where(fn (Builder $visible) => $visible
            ->where('exercises.is_global', true)
            ->orWhere('exercises.is_public', true)
            ->orWhere('exercises.created_by_user_id', $userId));
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /** @return BelongsTo<Picture, $this> */
    public function imagePicture(): BelongsTo
    {
        return $this->belongsTo(Picture::class, 'image_picture_id');
    }

    /** @return BelongsToMany<Metric, $this> */
    public function metrics(): BelongsToMany
    {
        return $this->belongsToMany(Metric::class, 'exercise_metrics');
    }

    /** @return BelongsToMany<Tag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'exercise_tags');
    }

    /** @return HasMany<ExerciseLike, $this> */
    public function likes(): HasMany
    {
        return $this->hasMany(ExerciseLike::class);
    }

    /** @return HasMany<Picture, $this> */
    public function pictures(): HasMany
    {
        return $this->hasMany(Picture::class);
    }
}
