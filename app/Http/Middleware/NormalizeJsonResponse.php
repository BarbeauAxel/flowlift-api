<?php

namespace App\Http\Middleware;

use App\Support\Json;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Encodage JSON commun à toutes les réponses : « / » et caractères non ASCII non échappés.
 */
final class NormalizeJsonResponse
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);
        if ($response instanceof JsonResponse) {
            $response->setEncodingOptions(Json::ENCODING_OPTIONS);
        }

        return $response;
    }
}
