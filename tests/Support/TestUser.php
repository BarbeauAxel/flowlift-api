<?php

namespace Tests\Support;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

/**
 * Utilisateur authentifié des tests du socle, jamais enregistré : la table des utilisateurs arrive en phase L2.
 * En phase L3, actingAsUser() recevra un vrai App\Models\User (fabrique) à la place.
 */
final class TestUser extends Authenticatable
{
    use HasApiTokens;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    public static function make(): self
    {
        $user = new self;
        $user->setAttribute('id', (string) Str::uuid7());

        return $user;
    }
}
