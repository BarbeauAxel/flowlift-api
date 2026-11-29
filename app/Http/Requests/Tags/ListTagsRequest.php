<?php

namespace App\Http\Requests\Tags;

use App\Enums\TagType;
use App\Http\Requests\ApiRequest;
use Closure;

/**
 * GET /tags?type= : type facultatif, lié à l'énumération comme en C# : nom exact (« Equipment ») ou entier
 * (0 = Muscle, 1 = Equipment, 2 = Other). Une valeur inconnue donne 400.
 */
final class ListTagsRequest extends ApiRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'type' => ['nullable', function (string $attribute, mixed $value, Closure $fail): void {
                if (self::parseType($value) === null) {
                    $fail('Le champ :attribute doit valoir Muscle, Equipment ou Other.');
                }
            }],
        ];
    }

    public function type(): ?TagType
    {
        return self::parseType($this->query('type'));
    }

    private static function parseType(mixed $value): ?TagType
    {
        if (is_string($value) && ctype_digit($value)) {
            return TagType::cases()[(int) $value] ?? null;
        }

        return is_string($value) ? TagType::tryFrom($value) : null;
    }
}
