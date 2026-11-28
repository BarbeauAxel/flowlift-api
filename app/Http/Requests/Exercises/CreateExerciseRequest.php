<?php

namespace App\Http\Requests\Exercises;

use App\Http\Requests\ApiRequest;
use App\Support\Text;

/**
 * POST /exercises : { label (non vide sans les blancs, 128 caractères au plus), difficulty (1 à 5), tagIds (1 à 20
 * Id), metricIds? (0 à 10 Id), isPublic, isGlobal? }. isPublic et isGlobal valent false s'ils sont absents.
 */
final class CreateExerciseRequest extends ApiRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'label' => [ExerciseRules::label(required: true)],
            'difficulty' => ['required', 'integer:strict', 'between:1,5'],
            'tagIds' => ['required', 'array', 'list', 'max:'.ExerciseRules::MAX_TAGS],
            'tagIds.*' => ['required', 'uuid'],
            'metricIds' => ['nullable', 'array', 'list', 'max:'.ExerciseRules::MAX_METRICS],
            'metricIds.*' => ['required', 'uuid'],
            'isPublic' => ['sometimes', 'boolean:strict'],
            'isGlobal' => ['sometimes', 'boolean:strict'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'tagIds.required' => 'Au moins un libellé est obligatoire.',
            'tagIds.max' => ExerciseRules::MAX_TAGS.' libellés au maximum.',
            'metricIds.max' => ExerciseRules::MAX_METRICS.' métriques au maximum.',
        ];
    }

    public function label(): string
    {
        return Text::trim($this->string('label')->toString());
    }

    public function difficulty(): int
    {
        return $this->integer('difficulty');
    }

    /** @return list<string> */
    public function tagIds(): array
    {
        /** @var list<string> */
        return $this->input('tagIds', []);
    }

    /** @return list<string> */
    public function metricIds(): array
    {
        /** @var list<string> */
        return $this->input('metricIds') ?? [];
    }

    public function isPublic(): bool
    {
        return $this->input('isPublic') === true;
    }

    public function isGlobal(): bool
    {
        return $this->input('isGlobal') === true;
    }
}
