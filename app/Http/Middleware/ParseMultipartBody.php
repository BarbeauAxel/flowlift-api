<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * PHP ne lit les corps multipart/form-data que pour POST : pour PUT /me/avatar (et les autres envois d'image en
 * PUT), le corps est lu avec request_parse_body() (PHP 8.4), en respectant upload_max_filesize et
 * post_max_size. Sans effet si les fichiers sont déjà là (POST, tests).
 */
final class ParseMultipartBody
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (in_array($request->getMethod(), ['PUT', 'PATCH'], true)
            && str_starts_with(strtolower((string) $request->headers->get('Content-Type')), 'multipart/form-data')
            && $request->files->count() === 0
            && function_exists('request_parse_body')) {
            try {
                [$fields, $files] = request_parse_body();
                $request->request->replace($fields);
                $request->files->replace($files);
            } catch (Throwable) {
                // Corps illisible : la validation répondra 400 (champ « file » absent).
            }
        }

        return $next($request);
    }
}
