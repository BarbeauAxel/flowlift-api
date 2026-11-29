<?php

use App\Actions\Auth\PurgeRefreshTokens;
use Illuminate\Support\Facades\Artisan;

/*
| Commandes Artisan de Flowlift. Les tâches planifiées sont dans bootstrap/app.php (withSchedule).
*/

Artisan::command('auth:purge-refresh-tokens', function (PurgeRefreshTokens $purge): void {
    $this->info("{$purge->handle()} refresh token(s) supprimé(s).");
})->purpose('Supprime les refresh tokens expirés ou révoqués depuis plus de 7 jours (aussi planifié à 3 h UTC)');
