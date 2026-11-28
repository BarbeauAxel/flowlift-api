<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Format JSON commun : caractères non ASCII et « / » non échappés, dates ISO 8601 avec décalage
 * (« 2026-01-15T10:30:00+00:00 », fraction de seconde seulement si elle existe), comme la version C#.
 */
final class Json
{
    public const ENCODING_OPTIONS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

    /**
     * Toujours en UTC ; la fraction de seconde est écrite sans zéros inutiles (.25, .2698846).
     */
    public static function date(DateTimeInterface $date): string
    {
        $utc = CarbonImmutable::instance($date)->utc();
        $fraction = rtrim($utc->format('u'), '0');

        return $utc->format('Y-m-d\TH:i:s').($fraction === '' ? '' : '.'.$fraction).'+00:00';
    }
}
