<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * En-têtes de sécurité sur toutes les réponses (erreurs comprises), comme la version C# ; HSTS en production
 * sur une requête HTTPS (hors localhost). La CSP n'est pas appliquée à l'interface de documentation (/docs).
 */
final class SecurityHeaders
{
    public const HSTS = 'max-age=15552000; includeSubDomains'; // 180 jours

    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);
        $headers = $response->headers;

        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('Referrer-Policy', 'no-referrer');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        if (! $request->is('docs', 'docs/*')) {
            $headers->set('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'");
        }

        // Pas de « X-Powered-By: PHP/… » ni d'en-tête « Server » applicatif.
        $headers->remove('X-Powered-By');
        $headers->remove('Server');
        if (! headers_sent()) {
            header_remove('X-Powered-By');
        }

        if (app()->isProduction() && $request->isSecure() && ! in_array($request->getHost(), ['localhost', '127.0.0.1', '[::1]'], true)) {
            $headers->set('Strict-Transport-Security', self::HSTS);
        }

        return $response;
    }
}
