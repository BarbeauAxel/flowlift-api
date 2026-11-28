<?php

namespace App\Actions\Exercises;

use App\Enums\ExerciseScope;
use App\Enums\ExerciseSort;
use App\Models\Exercise;
use App\Support\Pagination\PageRequest;
use App\Support\Pagination\Paginator;
use App\Support\Text;
use App\Support\Visibility\TagVisibility;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * GET /exercises : exercices visibles, en deux requêtes SQL (total + page) quelle que soit la taille de la page.
 * - search : f_unaccent(lower(label)) contient f_unaccent(lower(search)), littéralement (pas de joker) ;
 * - tagIds : TOUS ces libellés, parmi ceux que je vois (un libellé caché ne filtre rien) ;
 * - scope : all, mine, global, public (publics non globaux) ;
 * - sort : popular (likes ↓, libellé, Id), alpha (libellé, Id), recent (création ↓, Id ↓).
 */
final class ListExercises
{
    /**
     * @param  list<string>  $tagIds
     * @return array{items: list<mixed>, page: int, pageSize: int, totalCount: int} lignes de ExerciseProjection
     */
    public function handle(string $readerId, ?string $search, array $tagIds, ExerciseScope $scope, ExerciseSort $sort, PageRequest $page): array
    {
        $exercises = Exercise::query()->visibleTo($readerId);

        match ($scope) {
            ExerciseScope::Mine => $exercises->where('exercises.created_by_user_id', $readerId),
            ExerciseScope::Global => $exercises->where('exercises.is_global', true),
            ExerciseScope::Public => $exercises->where('exercises.is_public', true)->where('exercises.is_global', false),
            ExerciseScope::All => null,
        };

        $search = $search === null ? '' : Text::trim($search);
        if ($search !== '') {
            $exercises->whereRaw('strpos(f_unaccent(lower(exercises.label)), f_unaccent(lower(?))) > 0', [$search]);
        }

        $tagIds = array_values(array_unique(array_map('strtolower', $tagIds)));
        if ($tagIds !== []) {
            // Chacun des libellés demandés, parmi ceux que je vois (10 au plus).
            foreach ($tagIds as $tagId) {
                $exercises->whereExists(fn (QueryBuilder $tagged) => $tagged->selectRaw('1')
                    ->from('exercise_tags as et')
                    ->join('tags as t', 't.id', '=', 'et.tag_id')
                    ->whereColumn('et.exercise_id', 'exercises.id')
                    ->where('t.id', $tagId)
                    ->whereRaw(TagVisibility::sql('t'), [$readerId]));
            }
        }

        match ($sort) {
            ExerciseSort::Alpha => $exercises->orderBy('exercises.label')->orderBy('exercises.id'),
            ExerciseSort::Recent => $exercises->orderByDesc('exercises.created_at')->orderByDesc('exercises.id'),
            ExerciseSort::Popular => $exercises->orderByDesc('exercises.likes_count')->orderBy('exercises.label')->orderBy('exercises.id'),
        };

        return Paginator::paginate(ExerciseProjection::apply($exercises, $readerId), $page);
    }
}
