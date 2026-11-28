<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\PermissionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Permission (table permissions), identifiée par son slug (« exercises.manage_global »…).
 *
 * @property string $id
 * @property string $slug
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class Permission extends Entity
{
    /** @use HasFactory<PermissionFactory> */
    use HasFactory;

    public const SLUG_MAX_LENGTH = 64;

    protected $fillable = ['slug'];

    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsToMany<Role, $this> */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_permissions');
    }
}
