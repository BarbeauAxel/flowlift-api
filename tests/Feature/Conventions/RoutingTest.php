<?php

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route as RouteFacade;

/*
| Règles d'organisation transversales (sans équivalent direct dans la version C#, où la FallbackPolicy les
| garantissait).
*/

it('protège par défaut toute route qui n\'est pas explicitement anonyme', function (): void {
    $anonymous = ['health', 'ping', 'ping/echo'];

    $unprotected = collect(RouteFacade::getRoutes()->getRoutes())
        ->reject(fn (Route $route): bool => in_array($route->uri(), $anonymous, true))
        ->reject(fn (Route $route): bool => in_array('auth:sanctum', $route->gatherMiddleware(), true))
        ->map(fn (Route $route): string => implode('|', $route->methods()).' '.$route->uri())
        ->values()
        ->all();

    expect($unprotected)->toBe([]);
});

it('fournit un client authentifié de test', function (): void {
    RouteFacade::middleware('auth:sanctum')->get('/_test/me', fn () => response()->json(['id' => auth()->id()]));

    expect(actingAsUser()->getJson('/_test/me')->assertOk()->json('id'))->toBeString()->not->toBeEmpty();
});

it('compte les requêtes SQL d\'un bloc', function (): void {
    $count = countQueries(function (): void {
        DB::select('select 1');
        DB::select('select 2');
    });

    expect($count)->toBe(2);
});

arch('l\'horloge ne passe que par now() et Date')
    ->expect('App')
    ->not->toUse(['time', 'date', 'microtime', 'strtotime', 'mktime', 'DateTime', 'DateTimeImmutable']);

arch('les contrôleurs sont fins et finaux')
    ->expect('App\Http\Controllers')
    ->classes()->toBeFinal()->ignoring('App\Http\Controllers\Controller');
