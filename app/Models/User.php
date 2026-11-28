<?php

namespace App\Models;

use App\Casts\DateOnly;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Laravel\Sanctum\HasApiTokens;

/**
 * Utilisateur (table users).
 *
 * @property string $id
 * @property string $username
 * @property string $email toujours enregistré sans espaces autour et en minuscules
 * @property string|null $password_hash
 * @property string|null $google_id
 * @property string $friend_code
 * @property CarbonImmutable|null $birth_date
 * @property int $weekly_goal
 * @property string|null $avatar_picture_id
 * @property string $time_zone fuseau IANA (Europe/Paris par défaut)
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class User extends Entity implements AuthenticatableContract
{
    use Authenticatable;
    use HasApiTokens;

    /** @use HasFactory<UserFactory> */
    use HasFactory;

    public const USERNAME_MAX_LENGTH = 32;

    public const EMAIL_MAX_LENGTH = 256;

    public const FRIEND_CODE_LENGTH = 10;

    public const DEFAULT_WEEKLY_GOAL = 3;

    public const TIME_ZONE_MAX_LENGTH = 64;

    public const DEFAULT_TIME_ZONE = 'Europe/Paris';

    /** Valeurs par défaut de l'entité C# (aussi défauts SQL). */
    protected $attributes = [
        'weekly_goal' => self::DEFAULT_WEEKLY_GOAL,
        'time_zone' => self::DEFAULT_TIME_ZONE,
    ];

    protected $fillable = [
        'username', 'email', 'password_hash', 'google_id', 'friend_code', 'birth_date', 'weekly_goal',
        'avatar_picture_id', 'time_zone',
    ];

    protected $hidden = ['password_hash'];

    protected function casts(): array
    {
        return [
            'birth_date' => DateOnly::class,
            'weekly_goal' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * E-mail normalisé à l'écriture (Trim + ToLowerInvariant en C#) ; le CHECK ck_users_email_lowercase reste le rempart.
     *
     * @return Attribute<string, string>
     */
    protected function email(): Attribute
    {
        return Attribute::make(set: fn (string $value): string => mb_strtolower(trim($value)));
    }

    /** Colonne du mot de passe haché (et non « password »). */
    public function getAuthPasswordName(): string
    {
        return 'password_hash';
    }

    /** Pas de « remember token » : API sans session. */
    public function getRememberTokenName(): string
    {
        return '';
    }

    /** @return BelongsTo<Picture, $this> */
    public function avatarPicture(): BelongsTo
    {
        return $this->belongsTo(Picture::class, 'avatar_picture_id');
    }

    /** @return BelongsToMany<Role, $this> */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_roles');
    }

    /** @return HasMany<RefreshToken, $this> */
    public function refreshTokens(): HasMany
    {
        return $this->hasMany(RefreshToken::class);
    }

    /** @return HasMany<Measurement, $this> */
    public function measurements(): HasMany
    {
        return $this->hasMany(Measurement::class);
    }

    /** @return HasMany<WorkoutSession, $this> */
    public function workoutSessions(): HasMany
    {
        return $this->hasMany(WorkoutSession::class);
    }

    /** @return HasMany<Exercise, $this> */
    public function exercises(): HasMany
    {
        return $this->hasMany(Exercise::class, 'created_by_user_id');
    }

    /** @return HasMany<Workout, $this> */
    public function workouts(): HasMany
    {
        return $this->hasMany(Workout::class, 'created_by_user_id');
    }

    /** @return HasMany<Tag, $this> */
    public function tags(): HasMany
    {
        return $this->hasMany(Tag::class, 'created_by_user_id');
    }

    /** @return HasMany<ExerciseLike, $this> */
    public function exerciseLikes(): HasMany
    {
        return $this->hasMany(ExerciseLike::class);
    }

    /** @return HasMany<WorkoutLike, $this> */
    public function workoutLikes(): HasMany
    {
        return $this->hasMany(WorkoutLike::class);
    }
}
