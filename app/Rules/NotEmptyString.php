<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Champ facultatif (null accepté) mais jamais vide ni blanc quand il est fourni, comme NotEmpty() appliqué
 * « When(x is not null) » en C#. Implicite : sinon Laravel ne lancerait aucune règle sur une chaîne vide.
 */
final class NotEmptyString implements ValidationRule
{
    public bool $implicit = true;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && trim($value) === '') {
            $fail('validation.required')->translate();
        }
    }
}
