<?php

namespace App\Http\Requests\Tags;

use App\Enums\TagType;
use App\Models\Tag;
use App\Rules\LabelRule;
use App\Support\JsonEnum;
use Closure;

/** Règles communes à la création et à la modification d'un libellé. */
final class TagRules
{
    public static function label(bool $required): LabelRule
    {
        return new LabelRule(
            Tag::LABEL_MAX_LENGTH,
            $required ? 'Le libellé est obligatoire.' : 'Le libellé ne peut pas être vide.',
            'Le libellé ne doit pas dépasser '.Tag::LABEL_MAX_LENGTH.' caractères.',
            $required,
        );
    }

    /** Type d'un corps JSON : nom sans tenir compte de la casse ou entier (Muscle, Equipment, Other). */
    public static function type(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (JsonEnum::parse(TagType::class, $value) === null) {
                $fail('Le champ :attribute doit valoir Muscle, Equipment ou Other.');
            }
        };
    }
}
