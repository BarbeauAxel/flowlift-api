<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * Date-heure ISO 8601 reçue dans un corps JSON ou une requête (DateTimeOffset en C#) :
 * « 2026-01-10T18:00:00+01:00 », « 2026-01-10T17:00:00Z », fraction de seconde facultative (7 chiffres au plus,
 * comme .NET). Sans décalage : UTC. Le résultat garde son décalage ; il est ramené en UTC à l'enregistrement.
 */
final class IsoDateTime
{
    private const PATTERN = '/^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2}(?::\d{2})?)(?:\.(\d{1,7}))?(Z|[+-]\d{2}:\d{2})?$/D';

    public static function parse(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match(self::PATTERN, $value, $parts, PREG_UNMATCHED_AS_NULL) !== 1) {
            return null;
        }

        $fraction = $parts[3] !== null ? '.'.substr($parts[3], 0, 6) : '';
        $offset = $parts[4] !== null && $parts[4] !== 'Z' ? $parts[4] : '+00:00';

        try {
            $date = CarbonImmutable::parse("{$parts[1]}T{$parts[2]}{$fraction}{$offset}");
        } catch (Throwable) {
            return null;
        }

        // Refuse les dates impossibles que PHP corrigerait (31 février).
        return $date->format('Y-m-d') === $parts[1] ? $date : null;
    }
}
