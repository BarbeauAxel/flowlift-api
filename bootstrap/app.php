<?php

use App\Actions\Auth\PurgeRefreshTokens;
use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\LimitRequestBodySize;
use App\Http\Middleware\NormalizeJsonResponse;
use App\Http\Middleware\RateLimitPerIp;
use App\Http\Middleware\RejectMalformedJson;
use App\Http\Middleware\RequirePermission;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Problems\ProblemRenderer;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        apiPrefix: '', // routes à la racine, comme la version C# (/health, /auth, /me…)
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // En premier : l'identifiant de requête existe pour tout le reste, erreurs comprises.
        $middleware->prepend(AssignRequestId::class);
        $middleware->append([SecurityHeaders::class, NormalizeJsonResponse::class]);

        // Les valeurs reçues ne sont jamais modifiées implicitement (un mot de passe peut finir par une espace) :
        // chaque Form Request normalise explicitement ce qui doit l'être, comme la version C#.
        $middleware->remove([TrimStrings::class, ConvertEmptyStringsToNull::class]);

        $middleware->api(prepend: [LimitRequestBodySize::class, RejectMalformedJson::class]);

        // API sans pages web : jamais de redirection vers une page de connexion (401 ProblemDetails à la place).
        $middleware->redirectGuestsTo(fn (Request $request) => null);

        // Proxys de confiance : config/trustedproxy.php (TRUSTED_PROXIES, aucun par défaut). Seuls
        // X-Forwarded-For (vraie IP, pour le rate limiting) et X-Forwarded-Proto (HTTPS) sont crus.
        $middleware->trustProxies(headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);

        $middleware->alias([
            'rate.limit' => RateLimitPerIp::class,
            'permission' => RequirePermission::class,
        ]);
    })
    ->withSchedule(function (Schedule $schedule): void {
        // Purge des refresh tokens chaque nuit à 3 h UTC (exécutée par « php artisan schedule:work » ou un cron
        // « schedule:run » chaque minute). Échec journalisé ; nouvel essai la nuit suivante.
        $schedule->call(fn () => app(PurgeRefreshTokens::class)->handle())
            ->name(PurgeRefreshTokens::class)
            ->dailyAt('03:00')
            ->timezone('UTC')
            ->when(fn (): bool => (bool) config('flowlift.refresh_token_purge.enabled'))
            ->onFailure(fn () => Log::error('Échec de la purge des refresh tokens'));

        // Jetons d'accès Sanctum expirés depuis plus de 24 h : supprimés chaque jour à 3 h 30 UTC.
        $schedule->command('sanctum:prune-expired --hours=24')
            ->dailyAt('03:30')
            ->timezone('UTC')
            ->onFailure(fn () => Log::error('Échec de la purge des jetons d\'accès expirés'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Toutes les erreurs sortent en ProblemDetails (RFC 9457), quelle que soit la requête.
        $exceptions->shouldRenderJsonWhen(fn () => true);
        $exceptions->render(fn (Throwable $exception, Request $request) => (new ProblemRenderer)($exception, $request));
    })->create();
