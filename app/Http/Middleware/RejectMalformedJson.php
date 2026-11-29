<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use JsonException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Un corps annoncé JSON mais illisible donne 400 ProblemDetails (Laravel l'ignorerait silencieusement et
 * validerait un corps vide). Le détail de l'erreur n'est renvoyé qu'en local.
 */
final class RejectMalformedJson
{
    public function handle(Request $request, Closure $next): Response
    {
        $content = $request->getContent();
        if ($request->isJson() && trim($content) !== '') {
            try {
                json_decode($content, flags: JSON_THROW_ON_ERROR);
            } catch (JsonException $exception) {
                throw new BadRequestHttpException('Corps JSON illisible : '.$exception->getMessage(), $exception);
            }
        }

        return $next($request);
    }
}
