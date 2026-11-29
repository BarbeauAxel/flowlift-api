<?php

namespace App\Http\Requests\Exercises;

use App\Models\Exercise;
use App\Rules\LabelRule;

/** Règles communes à la création et à la modification d'un exercice (ExerciseRules en C#). */
final class ExerciseRules
{
    public const MAX_TAGS = 20;

    public const MAX_METRICS = 10;

    public static function label(bool $required): LabelRule
    {
        return new LabelRule(
            Exercise::LABEL_MAX_LENGTH,
            "Le nom de l'exercice est obligatoire.",
            "Le nom de l'exercice ne doit pas dépasser ".Exercise::LABEL_MAX_LENGTH.' caractères.',
            $required,
        );
    }
}
