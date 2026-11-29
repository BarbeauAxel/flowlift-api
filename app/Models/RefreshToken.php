<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\RefreshTokenFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Jeton de rafraîchissement (table refresh_tokens) : seul son empreinte est stockée.
 *
 * @property string $id
 * @property string $user_id
 * @property string $token_hash
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $revoked_at
 * @property string|null $replaced_by_token_id
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class RefreshToken extends Entity
{
    /** @use HasFactory<RefreshTokenFactory> */
    use HasFactory;

    public const TOKEN_HASH_MAX_LENGTH = 128;

    protected $fillable = ['user_id', 'token_hash', 'expires_at', 'revoked_at', 'replaced_by_token_id'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<RefreshToken, $this> */
    public function replacedBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaced_by_token_id');
    }
}
