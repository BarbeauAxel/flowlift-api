<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Taille maximale explicite des corps de requête : config('flowlift.limits.max_request_body_bytes') (1 Mo),
 * 413 ProblemDetails au-delà. Une route d'envoi de fichier la relève :
 *   ->withoutMiddleware(LimitRequestBodySize::class)->middleware(LimitRequestBodySize::class.':5308416')
 */
final class LimitRequestBodySize
{
    public function handle(Request $request, Closure $next, ?string $maxBytes = null): Response
    {
        $configured = config('flowlift.limits.max_request_body_bytes');
        $limit = $maxBytes !== null ? (int) $maxBytes : (is_numeric($configured) ? (int) $configured : 1024 * 1024);
        $declared = $request->headers->get('Content-Length');
        $size = $declared !== null && ctype_digit($declared) ? (int) $declared : strlen($request->getContent());

        if ($size > $limit) {
            throw new HttpException(413);
        }

        return $next($request);
    }
}
