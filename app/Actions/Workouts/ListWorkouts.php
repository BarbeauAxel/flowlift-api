<?php

namespace App\Actions\Workouts;

use App\Enums\WorkoutScope;
use App\Enums\WorkoutSort;
use App\Models\Workout;
use App\Support\Pagination\PageRequest;
use App\Support\Pagination\Paginator;
use App\Support\Text;
use App\Support\Visibility\TagVisibility;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * GET /workouts : programmes visibles, en deux requêtes SQL (total + page).
 * - scope : mine (défaut), global, public (publics non globaux) ;
 * - search : f_unaccent(lower(name)) contient f_unaccent(lower(search)), littéralement ;
 * - tagIds : TOUS ces libellés, parmi ceux que je vois ;
 * - sort : recent (création ↓, Id ↓), popular (likes ↓, nom, Id), alpha (nom, Id).
 */
final class ListWorkouts
{
    /**
     * @param  list<string>  $tagIds
     * @return array{items: list<mixed>, page: int, pageSize: int, totalCount: int} lignes de WorkoutProjection
     */
    public function handle(string $readerId, ?string $search, array $tagIds, WorkoutScope $scope, WorkoutSort $sort, PageRequest $page): array
    {
        $workouts = Workout::query()->visibleTo($readerId);

        match ($scope) {
            WorkoutScope::Mine => $workouts->where('workouts.created_by_user_id', $readerId),
            WorkoutScope::Global => $workouts->where('workouts.is_global', true),
            WorkoutScope::Public => $workouts->where('workouts.is_public', true)->where('workouts.is_global', false),
        };

        $search = $search === null ? '' : Text::trim($search);
        if ($search !== '') {
            $workouts->whereRaw('strpos(f_unaccent(lower(workouts.name)), f_unaccent(lower(?))) > 0', [$search]);
        }

        foreach (array_unique(array_map('strtolower', $tagIds)) as $tagId) {
            $workouts->whereExists(fn (QueryBuilder $tagged) => $tagged->selectRaw('1')
                ->from('workout_tags as wt')
                ->join('tags as t', 't.id', '=', 'wt.tag_id')
                ->whereColumn('wt.workout_id', 'workouts.id')
                ->where('t.id', $tagId)
                ->whereRaw(TagVisibility::sql('t'), [$readerId]));
        }

        match ($sort) {
            WorkoutSort::Popular => $workouts->orderByDesc('workouts.likes_count')->orderBy('workouts.name')->orderBy('workouts.id'),
            WorkoutSort::Alpha => $workouts->orderBy('workouts.name')->orderBy('workouts.id'),
            WorkoutSort::Recent => $workouts->orderByDesc('workouts.created_at')->orderByDesc('workouts.id'),
        };

        return Paginator::paginate(WorkoutProjection::apply($workouts, $readerId), $page);
    }
}
