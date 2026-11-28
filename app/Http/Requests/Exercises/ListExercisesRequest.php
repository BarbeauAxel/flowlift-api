<?php

namespace App\Http\Requests\Exercises;

use App\Enums\ExerciseScope;
use App\Enums\ExerciseSort;
use App\Http\Requests\ApiRequest;
use App\Rules\QueryEnumRule;
use App\Support\Pagination\PageRequest;
use App\Support\QueryString;

/**
 * GET /exercises?search=&tagIds=&scope=&sort=&page=&pageSize= : search (100 caractères au plus), tagIds répétable
 * (« tagIds=a&tagIds=b », 10 au plus), scope (all, mine, global, public) et sort (popular, alpha, recent) en texte
 * sans tenir compte de la casse ; une valeur inconnue ou numérique donne 400.
 */
final class ListExercisesRequest extends ApiRequest
{
    public const MAX_SEARCH_LENGTH = 100;

    public const MAX_TAG_FILTERS = 10;

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:'.self::MAX_SEARCH_LENGTH],
            'tagIds' => ['array', 'max:'.self::MAX_TAG_FILTERS],
            'tagIds.*' => ['uuid'],
            'scope' => ['nullable', new QueryEnumRule(ExerciseScope::class)],
            'sort' => ['nullable', new QueryEnumRule(ExerciseSort::class)],
            ...PageRequest::rules(),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['tagIds.max' => self::MAX_TAG_FILTERS.' libellés au maximum.'];
    }

    /** @return array<string, mixed> */
    public function validationData(): array
    {
        return ['tagIds' => QueryString::values($this, 'tagIds')] + $this->query();
    }

    public function search(): ?string
    {
        $search = $this->query('search');

        return is_string($search) ? $search : null;
    }

    /** @return list<string> */
    public function tagIds(): array
    {
        return QueryString::values($this, 'tagIds');
    }

    public function scope(): ExerciseScope
    {
        return QueryEnumRule::parse(ExerciseScope::class, $this->query('scope')) ?? ExerciseScope::All;
    }

    public function sort(): ExerciseSort
    {
        return QueryEnumRule::parse(ExerciseSort::class, $this->query('sort')) ?? ExerciseSort::Popular;
    }

    public function page(): PageRequest
    {
        return PageRequest::fromValidated($this->query());
    }
}
