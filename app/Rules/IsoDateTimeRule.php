<?php

namespace App\Rules;

use App\Support\IsoDateTime;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Date-heure ISO 8601 (voir IsoDateTime), et non n'importe quel texte que strtotime() comprendrait (« tomorrow »).
 */
final class IsoDateTimeRule implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (IsoDateTime::parse($value) === null) {
            $fail('Le champ :attribute doit être une date ISO 8601 (ex. 2026-01-15T10:30:00+00:00).');
        }
    }
}
