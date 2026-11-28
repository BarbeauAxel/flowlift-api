<?php

namespace App\Models;

use App\Models\Concerns\HasCompositeKey;
use Carbon\CarbonImmutable;
use Database\Factories\WorkoutLikeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * « J'aime » d'un utilisateur sur un programme (table workout_likes, clé (user_id, workout_id)).
 *
 * @property string $user_id
 * @property string $workout_id
 * @property CarbonImmutable $liked_at
 */
final class WorkoutLike extends Model
{
    use HasCompositeKey;

    /** @use HasFactory<WorkoutLikeFactory> */
    use HasFactory;

    protected $primaryKey = 'user_id';

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = ['user_id', 'workout_id', 'liked_at'];

    public function compositeKey(): array
    {
        return ['user_id', 'workout_id'];
    }

    protected function casts(): array
    {
        return ['liked_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Workout, $this> */
    public function workout(): BelongsTo
    {
        return $this->belongsTo(Workout::class)->withTrashed();
    }
}
