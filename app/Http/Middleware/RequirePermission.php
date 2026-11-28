<?php

namespace App\Http\Middleware;

use App\Auth\PermissionResolver;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Réserve une route aux utilisateurs dont un rôle accorde la permission (RequirePermission en C#) :
 * Route::get(...)->middleware('permission:exercises.manage_global'), après auth:sanctum.
 * Sans jeton : 401 ; permission absente : 403 ProblemDetails sans « code » (comme la version C#).
 */
final class RequirePermission
{
    public function __construct(private readonly PermissionResolver $permissions) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string $slug): Response
    {
        $user = $request->user();
        if ($user === null) {
            throw new AuthenticationException;
        }

        if (! $this->permissions->allows($user, $slug)) {
            throw new AuthorizationException;
        }

        return $next($request);
    }
}
