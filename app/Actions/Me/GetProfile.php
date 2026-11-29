<?php

namespace App\Actions\Me;

use App\Enums\MeasurementType;
use App\Models\Measurement;
use App\Models\Role;
use App\Models\User;

/**
 * GET /me : le profil complet, avec la dernière mesure de poids et de taille (measuredAt le plus récent, à
 * égalité la plus récemment créée).
 */
final class GetProfile
{
    public function handle(User $user): Profile
    {
        $user->load(['avatarPicture', 'roles' => fn ($query) => $query->orderBy('name')]);

        return new Profile(
            $user,
            array_values($user->roles->map(fn (Role $role): string => $role->name)->all()),
            $this->latest($user, MeasurementType::Weight),
            $this->latest($user, MeasurementType::Height),
        );
    }

    private function latest(User $user, MeasurementType $type): ?Measurement
    {
        return Measurement::query()
            ->where('user_id', $user->id)
            ->where('type', $type)
            ->orderByDesc('measured_at')
            ->orderByDesc('created_at')
            ->first();
    }
}
