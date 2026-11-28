<?php

namespace App\Actions\Me;

use App\Models\Measurement;
use App\Models\User;

/**
 * Profil de l'utilisateur (MeResponse en C#), rendu par MeResource.
 */
final readonly class Profile
{
    /** @param  list<string>  $roles  noms des rôles, triés */
    public function __construct(
        public User $user,
        public array $roles,
        public ?Measurement $latestWeight,
        public ?Measurement $latestHeight,
    ) {}
}
