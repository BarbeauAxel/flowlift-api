<?php

namespace App\Actions\Me;

use App\Auth\AuthErrors;
use App\Exceptions\BadRequestException;
use App\Models\User;
use App\Support\TimeZones;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * PATCH /me : seuls les champs présents dans le JSON sont modifiés (« absent » ≠ « null » : birthDate null
 * efface la date). Pseudo pris par un autre (sans tenir compte de la casse) → 409 username_taken ; changer la
 * casse de son propre pseudo est permis. Fuseau non IANA → 400 invalid_time_zone.
 */
final class UpdateProfile
{
    /**
     * @param  array<string, mixed>  $changes  champs présents dans le corps, déjà validés (sauf timeZone)
     */
    public function handle(User $user, array $changes): User
    {
        if (array_key_exists('username', $changes) && is_string($changes['username']) && $changes['username'] !== $user->username) {
            $username = $changes['username'];
            $taken = User::query()
                ->whereKeyNot($user->id)
                ->whereRaw('lower(username) = lower(?)', [$username])
                ->exists();
            if ($taken) {
                throw AuthErrors::usernameTaken();
            }

            $user->username = $username; // casse saisie conservée
        }

        if (array_key_exists('birthDate', $changes)) {
            $user->setAttribute('birth_date', is_string($changes['birthDate']) ? $changes['birthDate'] : null); // cast DateOnly
        }

        if (array_key_exists('weeklyGoal', $changes) && is_int($changes['weeklyGoal'])) {
            $user->weekly_goal = $changes['weeklyGoal'];
        }

        if (array_key_exists('timeZone', $changes)) {
            $timeZone = $changes['timeZone'];
            if (! is_string($timeZone) || ! TimeZones::isValidIanaId($timeZone)) {
                throw new BadRequestException('Fuseau horaire inconnu : utilisez un identifiant IANA comme « Europe/Paris ».', 'invalid_time_zone');
            }

            $user->time_zone = $timeZone;
        }

        try {
            $user->save();
        } catch (UniqueConstraintViolationException $exception) {
            // Pseudo pris entre la vérification et l'enregistrement.
            if (str_contains($exception->getMessage(), 'ix_users_username_lower')) {
                throw AuthErrors::usernameTaken();
            }

            throw $exception;
        }

        return $user;
    }
}
