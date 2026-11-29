<?php

namespace App\Http\Requests\Exercises;

use App\Http\Requests\ApiRequest;
use App\Support\Text;

/**
 * PATCH /exercises/{id} : { label?, difficulty?, tagIds?, metricIds?, isPublic? }. Un champ absent ou null ne
 * change rien ; un champ fourni suit les règles de la création (tagIds : 1 à 20 Id).
 */
final class UpdateExerciseRequest extends ApiRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'label' => [ExerciseRules::label(required: false)],
            'difficulty' => ['nullable', 'integer:strict', 'between:1,5'],
            'tagIds' => ['nullable', 'array', 'list', 'min:1', 'max:'.ExerciseRules::MAX_TAGS],
            'tagIds.*' => ['required', 'uuid'],
            'metricIds' => ['nullable', 'array', 'list', 'max:'.ExerciseRules::MAX_METRICS],
            'metricIds.*' => ['required', 'uuid'],
            'isPublic' => ['nullable', 'boolean:strict'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'tagIds.min' => 'Entre 1 et '.ExerciseRules::MAX_TAGS.' libellés.',
            'tagIds.max' => 'Entre 1 et '.ExerciseRules::MAX_TAGS.' libellés.',
            'metricIds.max' => ExerciseRules::MAX_METRICS.' métriques au maximum.',
        ];
    }

    public function label(): ?string
    {
        $label = $this->input('label');

        return is_string($label) ? Text::trim($label) : null;
    }

    public function difficulty(): ?int
    {
        $difficulty = $this->input('difficulty');

        return is_int($difficulty) ? $difficulty : null;
    }

    /** @return list<string>|null */
    public function tagIds(): ?array
    {
        /** @var list<string>|null */
        return $this->input('tagIds');
    }

    /** @return list<string>|null */
    public function metricIds(): ?array
    {
        /** @var list<string>|null */
        return $this->input('metricIds');
    }

    public function isPublic(): ?bool
    {
        $isPublic = $this->input('isPublic');

        return is_bool($isPublic) ? $isPublic : null;
    }
}
