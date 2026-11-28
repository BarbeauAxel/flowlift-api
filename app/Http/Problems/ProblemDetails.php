<?php

namespace App\Http\Problems;

use App\Http\Middleware\AssignRequestId;
use App\Support\Json;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;

/**
 * Réponse d'erreur RFC 9457 (application/problem+json), identique à celle de la version C# :
 * type, title, status, detail, instance, puis les extensions (code, errors…), requestId et traceId.
 * Les champs nuls sont omis (comme ASP.NET Core).
 */
final class ProblemDetails
{
    public const CONTENT_TYPE = 'application/problem+json';

    /**
     * « type » et « title » par statut : valeurs par défaut d'ASP.NET Core 10 (relevées sur la version C#).
     * 429 n'a pas de « type ».
     *
     * @var array<int, array{0: ?string, 1: string}>
     */
    private const DEFAULTS = [
        400 => ['https://tools.ietf.org/html/rfc9110#section-15.5.1', 'Bad Request'],
        401 => ['https://tools.ietf.org/html/rfc9110#section-15.5.2', 'Unauthorized'],
        403 => ['https://tools.ietf.org/html/rfc9110#section-15.5.4', 'Forbidden'],
        404 => ['https://tools.ietf.org/html/rfc9110#section-15.5.5', 'Not Found'],
        405 => ['https://tools.ietf.org/html/rfc9110#section-15.5.6', 'Method Not Allowed'],
        406 => ['https://tools.ietf.org/html/rfc9110#section-15.5.7', 'Not Acceptable'],
        408 => ['https://tools.ietf.org/html/rfc9110#section-15.5.9', 'Request Timeout'],
        409 => ['https://tools.ietf.org/html/rfc9110#section-15.5.10', 'Conflict'],
        412 => ['https://tools.ietf.org/html/rfc9110#section-15.5.13', 'Precondition Failed'],
        413 => ['https://tools.ietf.org/html/rfc9110#section-15.5.14', 'Content Too Large'],
        415 => ['https://tools.ietf.org/html/rfc9110#section-15.5.16', 'Unsupported Media Type'],
        422 => ['https://tools.ietf.org/html/rfc4918#section-11.2', 'Unprocessable Entity'],
        426 => ['https://tools.ietf.org/html/rfc9110#section-15.5.22', 'Upgrade Required'],
        429 => [null, 'Too Many Requests'],
        500 => ['https://tools.ietf.org/html/rfc9110#section-15.6.1', 'An error occurred while processing your request.'],
        502 => ['https://tools.ietf.org/html/rfc9110#section-15.6.3', 'Bad Gateway'],
        503 => ['https://tools.ietf.org/html/rfc9110#section-15.6.4', 'Service Unavailable'],
        504 => ['https://tools.ietf.org/html/rfc9110#section-15.6.5', 'Gateway Timeout'],
    ];

    /**
     * @param  array<string, mixed>  $extensions  ajoutées après « instance » (code, errors, données métier)
     * @param  array<string, string>  $headers
     */
    public static function response(
        Request $request,
        int $status,
        ?string $detail = null,
        array $extensions = [],
        array $headers = [],
        ?string $title = null,
    ): JsonResponse {
        [$type, $defaultTitle] = self::DEFAULTS[$status] ?? [null, null];

        $body = array_filter([
            'type' => $type,
            'title' => $title ?? $defaultTitle,
            'status' => $status,
            'detail' => $detail,
            'instance' => $request->getMethod().' '.$request->getPathInfo(),
        ], fn (mixed $value): bool => $value !== null);

        foreach ($extensions as $key => $value) {
            $body[$key] = $value;
        }

        $body['requestId'] = Context::get(AssignRequestId::CONTEXT_REQUEST_ID);
        $body['traceId'] = Context::get(AssignRequestId::CONTEXT_TRACE_ID);

        return new JsonResponse(
            $body,
            $status,
            ['Content-Type' => self::CONTENT_TYPE] + $headers,
            Json::ENCODING_OPTIONS,
        );
    }
}
