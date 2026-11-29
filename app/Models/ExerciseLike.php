<?php

namespace App\Models;

use App\Models\Concerns\HasCompositeKey;
use Carbon\CarbonImmutable;
use Database\Factories\ExerciseLikeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * « J'aime » d'un utilisateur sur un exercice (table exercise_likes, clé (user_id, exercise_id)).
 *
 * @property string $user_id
 * @property string $exercise_id
 * @property CarbonImmutable $liked_at
 */
final class ExerciseLike extends Model
{
    use HasCompositeKey;

    /** @use HasFactory<ExerciseLikeFactory> */
    use HasFactory;

    protected $primaryKey = 'user_id';

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = ['user_id', 'exercise_id', 'liked_at'];

    public function compositeKey(): array
    {
        return ['user_id', 'exercise_id'];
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

    /** @return BelongsTo<Exercise, $this> */
    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class)->withTrashed();
    }
}
