<?php

namespace App\Services\Time;

use App\Models\User;
use DateTimeZone;
use Throwable;

/**
 * Calendrier de l'utilisateur connecté (IUserClock en C#) : son fuseau (users.time_zone) et l'horloge de
 * l'application (now(), figée dans les tests). Service « scoped » : le calendrier est construit une fois par
 * requête, à partir du compte déjà chargé par l'authentification (aucune requête SQL de plus).
 */
final class UserClock
{
    public const DEFAULT_TIME_ZONE = 'Europe/Paris';

    private ?UserCalendar $calendar = null;

    public function calendar(User $user): UserCalendar
    {
        return $this->calendar ??= new UserCalendar(self::timeZone($user->time_zone), now()->toImmutable());
    }

    /** Fuseau IANA de l'utilisateur, ou Europe/Paris s'il est inconnu (TimeZones.FindOrDefault en C#). */
    public static function timeZone(?string $id): DateTimeZone
    {
        try {
            return new DateTimeZone($id ?? self::DEFAULT_TIME_ZONE);
        } catch (Throwable) {
            return new DateTimeZone(self::DEFAULT_TIME_ZONE);
        }
    }
}
