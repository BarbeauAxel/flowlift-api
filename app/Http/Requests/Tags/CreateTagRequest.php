<?php

namespace App\Http\Requests\Tags;

use App\Enums\TagType;
use App\Http\Requests\ApiRequest;
use App\Support\JsonEnum;
use App\Support\Text;

/**
 * POST /tags : { label (non vide sans les blancs, 64 caractères au plus, enregistré sans eux), type (Muscle,
 * Equipment, Other), isGlobal? }.
 */
final class CreateTagRequest extends ApiRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'label' => [TagRules::label(required: true)],
            'type' => ['required', TagRules::type()],
            'isGlobal' => ['sometimes', 'boolean:strict'],
        ];
    }

    public function label(): string
    {
        return Text::trim($this->string('label')->toString());
    }

    public function type(): TagType
    {
        return JsonEnum::parse(TagType::class, $this->input('type')) ?? throw new \LogicException('Type validé absent.');
    }

    public function isGlobal(): bool
    {
        return $this->input('isGlobal') === true;
    }
}
