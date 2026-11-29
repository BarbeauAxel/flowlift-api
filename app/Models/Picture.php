<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\PictureFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Image stockée (table pictures) : avatar (sans propriétaire), image d'exercice ou photo de séance,
 * jamais les deux (ck_pictures_single_owner).
 *
 * @property string $id
 * @property string $path
 * @property CarbonImmutable|null $taken_at
 * @property string|null $uploaded_by_user_id
 * @property string|null $exercise_id
 * @property string|null $workout_session_id
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class Picture extends Entity
{
    /** @use HasFactory<PictureFactory> */
    use HasFactory;

    public const PATH_MAX_LENGTH = 512;

    protected $fillable = ['path', 'taken_at', 'uploaded_by_user_id', 'exercise_id', 'workout_session_id'];

    protected function casts(): array
    {
        return [
            'taken_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by_user_id');
    }

    /** @return BelongsTo<Exercise, $this> */
    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class)->withTrashed();
    }

    /** @return BelongsTo<WorkoutSession, $this> */
    public function workoutSession(): BelongsTo
    {
        return $this->belongsTo(WorkoutSession::class);
    }
}
