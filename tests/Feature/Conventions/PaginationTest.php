<?php

use App\Support\Pagination\PageRequest;
use App\Support\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/*
| Portage de PaginationTests (C#).
*/

// ToPagedResponseAsync_returns_requested_page_and_total (3 cas)
it('renvoie la page demandée et le total', function (int $page, int $pageSize, int $firstItem, int $itemCount): void {
    // 45 lignes générées par PostgreSQL : une vraie requête, sans table.
    $query = DB::query()->fromRaw('generate_series(1, 45) as value')->select('value')->orderBy('value');

    $result = Paginator::paginate($query, new PageRequest($page, $pageSize), fn (object $row): int => (int) $row->value);

    expect($result['totalCount'])->toBe(45)
        ->and($result['page'])->toBe($page)
        ->and($result['pageSize'])->toBe($pageSize)
        ->and($result['items'])->toHaveCount($itemCount);
    if ($itemCount > 0) {
        expect($result['items'][0])->toBe($firstItem);
    }
})->with([
    [1, 20, 1, 20],
    [3, 20, 41, 5],
    [4, 20, 0, 0],
]);

// PagedRequestValidator_enforces_bounds (5 cas)
it('valide les bornes de la pagination', function (int $page, int $pageSize, bool $expectedValid): void {
    $validator = Validator::make(['page' => $page, 'pageSize' => $pageSize], PageRequest::rules());

    expect($validator->passes())->toBe($expectedValid);
})->with([
    [1, 20, true],
    [1, 100, true],
    [0, 20, false],
    [1, 0, false],
    [1, 101, false],
]);

// PagedRequest_defaults_to_first_page_of_20
it('commence par défaut à la première page de 20', function (): void {
    $request = PageRequest::fromValidated([]);

    expect($request->page)->toBe(1)->and($request->pageSize)->toBe(20);
});

// ----- Règles du socle sans test dans la version C# -----

it('paginate en deux requêtes SQL (total puis page)', function (): void {
    $query = DB::query()->fromRaw('generate_series(1, 45) as value')->select('value')->orderBy('value');

    expect(countQueries(fn () => Paginator::paginate($query, new PageRequest(2, 10))))->toBe(2);
});

it('refuse une pagination hors bornes qui n\'aurait pas été validée', function (): void {
    new PageRequest(0, 20);
})->throws(InvalidArgumentException::class);
