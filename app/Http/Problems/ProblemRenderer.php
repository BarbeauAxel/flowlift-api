<?php

namespace App\Http\Problems;

use App\Actions\Me\CurrentAccount;
use App\Exceptions\AppException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Toutes les erreurs sortent en ProblemDetails (RFC 9457), comme dans la version C# (docs/spec/00-conventions.md) :
 * - AppException → son statut, « detail » = message, « code » et extensions ;
 * - validation → 400 (et non 422) avec « errors » aux chemins camelCase (« exercises[0].sets[1].reps ») ;
 * - route inconnue ou mauvaise méthode → 401 sans jeton valide (toute route est protégée par défaut),
 *   sinon 404 / 405 ;
 * - 401 de l'authentification avec « WWW-Authenticate: Bearer » ;
 * - 429 avec « code: rate_limited » et Retry-After ;
 * - toute autre exception → 500, avec le détail uniquement en local.
 */
final class ProblemRenderer
{
    public const VALIDATION_TITLE = 'One or more validation errors occurred.';

    public function __invoke(Throwable $exception, Request $request): JsonResponse
    {
        return match (true) {
            $exception instanceof AppException => ProblemDetails::response(
                $request,
                $exception->status(),
                $exception->getMessage(),
                array_filter(['code' => $exception->errorCode()], fn (?string $code): bool => $code !== null)
                    + $exception->extensions(),
            ),
            $exception instanceof ValidationException => self::validation($request, $exception->errors()),
            $exception instanceof AuthenticationException => self::unauthorized($request),
            $exception instanceof AuthorizationException => ProblemDetails::response($request, 403),
            $exception instanceof NotFoundHttpException => self::isAuthenticated() // route inconnue
                ? ProblemDetails::response($request, 404)
                : self::unauthorized($request),
            $exception instanceof MethodNotAllowedHttpException => self::isAuthenticated()
                ? ProblemDetails::response($request, 405, headers: self::stringHeaders($exception->getHeaders()))
                : self::unauthorized($request),
            $exception instanceof ThrottleRequestsException => ProblemDetails::response(
                $request,
                429,
                'Trop de requêtes : réessayez dans une minute.',
                ['code' => 'rate_limited'],
                self::stringHeaders($exception->getHeaders()),
            ),
            $exception instanceof PostTooLargeException => ProblemDetails::response($request, 413),
            $exception instanceof HttpExceptionInterface => ProblemDetails::response(
                $request,
                $exception->getStatusCode(),
                // JSON illisible, paramètre impossible à lier… : le détail n'est donné qu'en local.
                self::debug() && $exception->getMessage() !== '' ? $exception->getMessage() : null,
                headers: self::stringHeaders($exception->getHeaders()),
            ),
            default => ProblemDetails::response($request, 500, self::debug() ? (string) $exception : null),
        };
    }

    /**
     * @param  array<string, array<int, string>>  $errors  clés Laravel (« exercises.0.sets.1.reps »)
     */
    public static function validation(Request $request, array $errors): JsonResponse
    {
        $converted = [];
        foreach ($errors as $key => $messages) {
            $path = self::toCamelCasePath($key);
            $converted[$path] = array_values(array_unique(array_merge($converted[$path] ?? [], $messages)));
        }

        return ProblemDetails::response(
            $request,
            400,
            extensions: ['errors' => (object) $converted],
            title: self::VALIDATION_TITLE,
        );
    }

    /**
     * « exercises.0.sets.1.repCount » → « exercises[0].sets[1].repCount », chaque segment en camelCase.
     */
    public static function toCamelCasePath(string $key): string
    {
        $path = '';
        foreach (explode('.', $key) as $segment) {
            if ($segment !== '' && ctype_digit($segment)) {
                $path .= '['.$segment.']';

                continue;
            }

            $path .= ($path === '' ? '' : '.').lcfirst($segment);
        }

        return $path;
    }

    private static function unauthorized(Request $request): JsonResponse
    {
        $error = $request->bearerToken() !== null ? 'Bearer error="invalid_token"' : 'Bearer';

        // Jeton valide d'un compte supprimé (voir AppServiceProvider) : l'appli doit déconnecter.
        if ($request->attributes->get(CurrentAccount::ACCOUNT_NOT_FOUND) === true) {
            return ProblemDetails::response(
                $request,
                401,
                CurrentAccount::ACCOUNT_NOT_FOUND_DETAIL,
                ['code' => CurrentAccount::ACCOUNT_NOT_FOUND],
                ['WWW-Authenticate' => $error],
            );
        }

        return ProblemDetails::response($request, 401, headers: ['WWW-Authenticate' => $error]);
    }

    private static function isAuthenticated(): bool
    {
        try {
            return Auth::guard('sanctum')->check();
        } catch (Throwable) {
            return false; // base indisponible pendant le rendu d'une erreur : traité comme anonyme
        }
    }

    private static function debug(): bool
    {
        return app()->environment('local') && (bool) config('app.debug');
    }

    /**
     * @param  array<array-key, mixed>  $headers
     * @return array<string, string>
     */
    private static function stringHeaders(array $headers): array
    {
        $result = [];
        foreach ($headers as $name => $value) {
            $values = is_array($value) ? $value : [$value];
            $result[(string) $name] = implode(', ', array_map(
                fn (mixed $item): string => is_scalar($item) ? (string) $item : '',
                $values,
            ));
        }

        return $result;
    }
}
