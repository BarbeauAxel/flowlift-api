<?php

namespace App\Rules;

use App\Support\Text;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Nom saisi (exercice, libellé) : non vide une fois les blancs retirés, $max caractères au plus après ce retrait
 * (il est enregistré sans eux). Implicite : la règle voit aussi un champ absent, une chaîne vide ou null.
 * Facultatif ($required = false) : absent ou null ne change rien (PATCH).
 */
final class LabelRule implements ValidationRule
{
    public bool $implicit = true;

    public function __construct(
        private readonly int $max,
        private readonly string $emptyMessage,
        private readonly string $tooLongMessage,
        private readonly bool $required = true,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null) {
            if ($this->required) {
                $fail($this->emptyMessage);
            }

            return;
        }

        if (! is_string($value)) {
            $fail('validation.string')->translate();

            return;
        }

        $trimmed = Text::trim($value);
        if ($trimmed === '') {
            $fail($this->emptyMessage);
        } elseif (mb_strlen($trimmed) > $this->max) {
            $fail($this->tooLongMessage);
        }
    }
}
