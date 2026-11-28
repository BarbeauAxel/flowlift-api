<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Identifiant de requête, TOUJOURS généré par le serveur (un X-Request-Id envoyé par le client est ignoré) :
 * renvoyé dans l'en-tête X-Request-Id de toute réponse (erreurs comprises), dans « requestId » des
 * ProblemDetails et dans le contexte de chaque ligne de log. Un traceId W3C est généré en même temps.
 */
final class AssignRequestId
{
    public const HEADER = 'X-Request-Id';

    public const CONTEXT_REQUEST_ID = 'requestId';

    public const CONTEXT_TRACE_ID = 'traceId';

    public function handle(Request $request, Closure $next): Response
    {
        $requestId = (string) Str::uuid7();
        Context::add(self::CONTEXT_REQUEST_ID, $requestId);
        Context::add(self::CONTEXT_TRACE_ID, '00-'.bin2hex(random_bytes(16)).'-'.bin2hex(random_bytes(8)).'-00');

        /** @var Response $response */
        $response = $next($request);
        $response->headers->set(self::HEADER, $requestId);

        return $response;
    }
}
