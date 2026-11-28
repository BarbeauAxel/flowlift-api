<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\FileController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\MeasurementController;
use App\Http\Controllers\MeController;
use App\Http\Controllers\PingController;
use App\Http\Middleware\LimitRequestBodySize;
use App\Http\Middleware\ParseMultipartBody;
use App\Services\Images\ImageUploads;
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

// Fichiers envoyés (images WebP), servis sans authentification comme le service statique de la version C#.
Route::get('/files/{key}', FileController::class)->where('key', '.+')->name('files.show');

// ----- Authentifiées -----
Route::middleware('auth:sanctum')->group(function (): void {
    // Profil (docs/spec/02-me.md).
    Route::prefix('me')->name('me.')->group(function (): void {
        Route::controller(MeController::class)->group(function (): void {
            Route::get('/', 'show')->name('show');
            Route::patch('/', 'update')->name('update');
            Route::delete('/', 'destroy')->name('destroy');
            Route::put('/password', 'password')->name('password');
            Route::get('/stats', 'stats')->name('stats');
            // Envoi d'image : corps jusqu'à 5 Mo + 64 Ko, multipart lu aussi en PUT.
            Route::put('/avatar', 'setAvatar')->name('avatar.update')
                ->withoutMiddleware(LimitRequestBodySize::class)
                ->middleware([LimitRequestBodySize::class.':'.ImageUploads::MAX_REQUEST_BYTES, ParseMultipartBody::class]);
            Route::delete('/avatar', 'deleteAvatar')->name('avatar.destroy');
        });

        Route::controller(MeasurementController::class)->prefix('measurements')->name('measurements.')->group(function (): void {
            Route::post('/', 'store')->name('store');
            Route::get('/', 'index')->name('index');
            Route::delete('/{id}', 'destroy')->whereUuid('id')->name('destroy');
        });
    });
});
