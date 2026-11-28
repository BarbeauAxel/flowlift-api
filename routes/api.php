<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\PingController;
use Illuminate\Support\Facades\Route;

/*
| Routes de l'API, à la racine (pas de préfixe /api), comme la version C#.
|
| RÈGLE : toute route exige un utilisateur authentifié (auth:sanctum), SAUF celles déclarées dans le bloc
| « anonymes » ci-dessous. Une route inconnue répond 401 sans jeton, 404 avec (voir ProblemRenderer).
| Le test « routes protégées par défaut » échoue si une route publique est ajoutée hors de ce bloc.
*/

// ----- Anonymes -----
Route::get('/health', HealthController::class)->name('health');

Route::prefix('ping')->name('ping.')->group(function (): void {
    Route::get('/', [PingController::class, 'show'])->name('show');
    Route::post('/echo', [PingController::class, 'echo'])->name('echo');
});

// Authentification : 10 requêtes par minute et par IP ; /auth/username-available a son propre compteur (60).
Route::prefix('auth')->name('auth.')->controller(AuthController::class)->group(function (): void {
    Route::get('/username-available', 'usernameAvailable')->name('username-available')
        ->middleware('rate.limit:username_availability');

    Route::middleware('rate.limit:auth')->group(function (): void {
        Route::post('/register', 'register')->name('register');
        Route::post('/login', 'login')->name('login');
        Route::post('/refresh', 'refresh')->name('refresh');
        Route::post('/logout', 'logout')->name('logout');
        Route::post('/google', 'google')->name('google');
    });
});

// ----- Authentifiées (les fonctionnalités arrivent à partir de la phase L4) -----
Route::middleware('auth:sanctum')->group(function (): void {
    //
});
