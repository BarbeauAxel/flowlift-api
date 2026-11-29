<?php

namespace App\Support;

use App\Models\User;
use DateTimeZone;

/**
 * Fuseaux horaires des utilisateurs (TimeZones en C#) : identifiants IANA uniquement (« Europe/Paris »,
 * « America/New_York »), plus « UTC » et « Etc/UTC ». Les identifiants Windows (« Romance Standard Time ») et
 * les noms inconnus sont refusés.
 */
final class TimeZones
{
    public static function isValidIanaId(mixed $id): bool
    {
        return is_string($id)
            && trim($id) !== ''
            && strlen($id) <= User::TIME_ZONE_MAX_LENGTH
            && in_array($id, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true);
    }
}
