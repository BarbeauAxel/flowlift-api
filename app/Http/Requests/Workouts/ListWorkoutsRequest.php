<?php

namespace App\Http\Requests\Workouts;

use App\Enums\WorkoutScope;
use App\Enums\WorkoutSort;
use App\Http\Requests\ApiRequest;
use App\Http\Requests\Exercises\ListExercisesRequest;
use App\Rules\QueryEnumRule;
use App\Support\Pagination\PageRequest;
use App\Support\QueryString;

/**
 * GET /workouts?scope=&search=&tagIds=&sort=&page=&pageSize= : scope (mine, global, public ; « all » refusé) et
 * sort (recent, popular, alpha) en texte sans tenir compte de la casse, search (100 caractères au plus), tagIds
 * répétable (10 au plus).
 */
final class ListWorkoutsRequest extends ApiRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:'.ListExercisesRequest::MAX_SEARCH_LENGTH],
            'tagIds' => ['array', 'max:'.ListExercisesRequest::MAX_TAG_FILTERS],
            'tagIds.*' => ['uuid'],
            'scope' => ['nullable', new QueryEnumRule(WorkoutScope::class)],
            'sort' => ['nullable', new QueryEnumRule(WorkoutSort::class)],
            ...PageRequest::rules(),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['tagIds.max' => ListExercisesRequest::MAX_TAG_FILTERS.' libellés au maximum.'];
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

    public function scope(): WorkoutScope
    {
        return QueryEnumRule::parse(WorkoutScope::class, $this->query('scope')) ?? WorkoutScope::Mine;
    }

    public function sort(): WorkoutSort
    {
        return QueryEnumRule::parse(WorkoutSort::class, $this->query('sort')) ?? WorkoutSort::Recent;
    }

    public function page(): PageRequest
    {
        return PageRequest::fromValidated($this->query());
    }
}
