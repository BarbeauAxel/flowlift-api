<?php

namespace App\Http\Requests\Tags;

use App\Enums\TagType;
use App\Http\Requests\ApiRequest;
use App\Support\JsonEnum;
use App\Support\Text;

/**
 * PATCH /tags/{id} : { label?, type? } ; un champ absent ou null ne change rien, un label fourni est non vide et
 * de 64 caractères au plus.
 */
final class UpdateTagRequest extends ApiRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'label' => [TagRules::label(required: false)],
            'type' => ['nullable', TagRules::type()],
        ];
    }

    public function label(): ?string
    {
        $label = $this->input('label');

        return is_string($label) ? Text::trim($label) : null;
    }

    public function type(): ?TagType
    {
        return JsonEnum::parse(TagType::class, $this->input('type'));
    }
}
