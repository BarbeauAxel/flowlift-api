<?php

use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\LimitRequestBodySize;
use App\Http\Middleware\NormalizeJsonResponse;
use App\Http\Middleware\RejectMalformedJson;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Problems\ProblemRenderer;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Http\Request;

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
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Toutes les erreurs sortent en ProblemDetails (RFC 9457), quelle que soit la requête.
        $exceptions->shouldRenderJsonWhen(fn () => true);
        $exceptions->render(fn (Throwable $exception, Request $request) => (new ProblemRenderer)($exception, $request));
    })->create();
