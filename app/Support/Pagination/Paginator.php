<?php

namespace App\Support\Pagination;

use Closure;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Réponse paginée commune : { items, page, pageSize, totalCount }.
 * Deux requêtes SQL : le total, puis la page. La requête doit être triée (avec un départage par Id)
 * pour que les pages soient stables.
 */
final class Paginator
{
    /**
     * @param  Builder  $query  requête Eloquent ou Query Builder, déjà triée
     * @param  (Closure(mixed): mixed)|null  $map  transformation de chaque élément (Resource, valeur…)
     * @return array{items: list<mixed>, page: int, pageSize: int, totalCount: int}
     */
    public static function paginate(Builder $query, PageRequest $request, ?Closure $map = null): array
    {
        /** @var \Illuminate\Database\Query\Builder|\Illuminate\Database\Eloquent\Builder<Model> $query */
        $totalCount = (clone $query)->count();
        $items = $query->forPage($request->page, $request->pageSize)->get();

        return [
            'items' => array_values(($map === null ? $items : $items->map($map))->all()),
            'page' => $request->page,
            'pageSize' => $request->pageSize,
            'totalCount' => $totalCount,
        ];
    }
}
