<?php

namespace App\Support;

use BackedEnum;

/**
 * Énumération lue dans un corps JSON, comme JsonStringEnumConverter en C# : nom sans tenir compte de la casse
 * (« muscle », « Muscle ») ou entier (rang de la valeur dans l'énumération).
 */
final class JsonEnum
{
    /**
     * @template T of BackedEnum
     *
     * @param  class-string<T>  $enum
     * @return T|null
     */
    public static function parse(string $enum, mixed $value): ?BackedEnum
    {
        $cases = $enum::cases();
        if (is_int($value)) {
            return $cases[$value] ?? null;
        }

        if (! is_string($value)) {
            return null;
        }

        foreach ($cases as $case) {
            if (strcasecmp($case->name, $value) === 0) {
                return $case;
            }
        }

        return null;
    }
}
