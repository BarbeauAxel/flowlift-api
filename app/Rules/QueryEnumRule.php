<?php

namespace App\Rules;

use BackedEnum;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Énumération passée en texte dans la query string (QueryEnums en C#) : vide (valeur par défaut) ou nom d'une
 * valeur, sans tenir compte de la casse (« scope=PUBLIC »). Les nombres sont refusés.
 */
final class QueryEnumRule implements ValidationRule
{
    /** @param  class-string<BackedEnum>  $enum */
    public function __construct(private readonly string $enum) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if (! is_string($value) || self::parse($this->enum, $value) === null) {
            $names = implode(', ', array_map(fn (BackedEnum $case): string => strtolower($case->name), $this->enum::cases()));
            $fail("Valeurs possibles : {$names}.");
        }
    }

    /**
     * @template T of BackedEnum
     *
     * @param  class-string<T>  $enum
     * @return T|null
     */
    public static function parse(string $enum, mixed $value): ?BackedEnum
    {
        if (! is_string($value) || preg_match('/^\s*[+-]?\d+\s*$/', $value) === 1) {
            return null;
        }

        foreach ($enum::cases() as $case) {
            if (strcasecmp($case->name, trim($value)) === 0) {
                return $case;
            }
        }

        return null;
    }
}
