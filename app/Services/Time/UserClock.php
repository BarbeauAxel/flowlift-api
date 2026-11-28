<?php

namespace App\Services\Time;

use App\Models\User;
use DateTimeZone;
use Throwable;

/**
 * Calendrier de l'utilisateur connecté (IUserClock en C#) : son fuseau (users.time_zone) et l'horloge de
 * l'application (now(), figée dans les tests). Le calendrier est construit une fois par requête et par utilisateur,
 * à partir du compte déjà chargé par l'authentification (aucune requête SQL de plus), et gardé dans les attributs de
 * la requête courante : il ne survit jamais à la requête, même quand l'application, elle, est réutilisée (tests,
 * Octane).
 */
final class UserClock
{
    public const DEFAULT_TIME_ZONE = 'Europe/Paris';

    private const ATTRIBUTE = 'flowlift.calendar.';

    public function calendar(User $user): UserCalendar
    {
        $attributes = request()->attributes;
        $key = self::ATTRIBUTE.$user->id;
        $calendar = $attributes->get($key);
        if (! $calendar instanceof UserCalendar) {
            $calendar = new UserCalendar(self::timeZone($user->time_zone), now()->toImmutable());
            $attributes->set($key, $calendar);
        }

        return $calendar;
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
