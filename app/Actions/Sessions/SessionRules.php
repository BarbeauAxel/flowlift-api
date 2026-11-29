<?php

namespace App\Actions\Sessions;

use App\Support\Text;

/** Règles des séances (SessionRules en C#). */
final class SessionRules
{
    public const MAX_EXERCISES = 50;

    public const MAX_SETS_PER_EXERCISE = 50;

    public const MAX_VALUES_PER_SET = 10;

    public const MAX_TAGS = 20;

    public const MAX_REPS = 1000;

    public const MAX_DURATION_HOURS = 24;

    /** Tolérance pour l'horloge du téléphone, un peu en avance sur celle du serveur. */
    public const FUTURE_TOLERANCE_MINUTES = 5;

    public const FREE_SESSION_NAME = 'Séance libre';

    /**
     * Bornes incluses d'une valeur, par clé de métrique (unités du seed : kg, s, m).
     *
     * @return array{0: int, 1: int}
     */
    public static function bounds(string $metricKey): array
    {
        return match ($metricKey) {
            'weight' => [0, 1000],
            'duration' => [0, 86_400],
            default => [0, 1_000_000],
        };
    }

    /** Texte sans les blancs de début et de fin ; null s'il est vide ou blanc (feedback, nom). */
    public static function text(?string $value): ?string
    {
        $trimmed = $value === null ? '' : Text::trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    /** Valeur décimale (3 décimales au plus) écrite comme en base : « 80.500 ». */
    public static function decimal(int|float $value): string
    {
        return number_format($value, 3, '.', '');
    }
}
