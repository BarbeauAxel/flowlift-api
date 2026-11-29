<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Limite de débit par IP, fenêtre fixe d'une minute (AuthRateLimiting en C#) : « rate.limit:auth » lit
 * flowlift.rate_limiting.auth. Chaque politique a son propre compteur par IP. Les compteurs sont dans le store
 * cache.limiter (la base), partagés entre instances. L'IP est celle du client, derrière un proxy de confiance
 * (config/trustedproxy.php).
 *
 * Contrairement à ThrottleRequests de Laravel, aucun en-tête X-RateLimit-* n'est ajouté (comme la version C#) ;
 * le refus donne 429 rate_limited avec Retry-After (ProblemRenderer).
 */
final class RateLimitPerIp
{
    private const WINDOW_SECONDS = 60;

    public function __construct(private readonly RateLimiter $limiter) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string $policy): Response
    {
        $key = "rate-limit:{$policy}:".($request->ip() ?? 'unknown');
        $maxAttempts = config()->integer("flowlift.rate_limiting.{$policy}");

        if ($this->limiter->tooManyAttempts($key, $maxAttempts)) {
            throw new ThrottleRequestsException(
                'Trop de requêtes : réessayez dans une minute.',
                headers: ['Retry-After' => (string) max(1, $this->limiter->availableIn($key))],
            );
        }

        $this->limiter->hit($key, self::WINDOW_SECONDS);

        return $next($request);
    }
}
