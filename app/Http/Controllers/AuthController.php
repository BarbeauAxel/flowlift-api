<?php

namespace App\Http\Controllers;

use App\Actions\Auth\CheckUsernameAvailability;
use App\Actions\Auth\GoogleLogin;
use App\Actions\Auth\LoginUser;
use App\Actions\Auth\LogoutSession;
use App\Actions\Auth\RefreshSession;
use App\Actions\Auth\RegisterUser;
use App\Http\Requests\Auth\GoogleLoginRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RefreshTokenRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Requests\Auth\UsernameAvailabilityRequest;
use App\Http\Resources\AuthResource;
use App\Models\PersonalAccessToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

/**
 * Authentification (groupe /auth, tag « Auth ») : toutes les routes sont anonymes et limitées en débit par IP
 * (docs/spec/01-auth.md).
 */
final class AuthController extends Controller
{
    /**
     * Crée un compte (e-mail, pseudo, mot de passe) et renvoie les jetons.
     */
    public function register(RegisterRequest $request, RegisterUser $action): JsonResponse
    {
        $result = $action->handle(
            $request->string('email')->toString(),
            $request->string('username')->toString(),
            $request->string('password')->toString(),
        );

        return (new AuthResource($result))->response()->setStatusCode(201)->header('Location', '/me');
    }

    /**
     * Indique si un pseudo est libre (vérification pendant la saisie).
     */
    public function usernameAvailable(UsernameAvailabilityRequest $request, CheckUsernameAvailability $action): JsonResponse
    {
        return response()->json(['available' => $action->handle($request->string('username')->toString())]);
    }

    /**
     * Connexion par e-mail et mot de passe.
     */
    public function login(LoginRequest $request, LoginUser $action): AuthResource
    {
        return new AuthResource($action->handle(
            $request->string('email')->toString(),
            $request->string('password')->toString(),
        ));
    }

    /**
     * Échange un refresh token contre de nouveaux jetons (rotation).
     */
    public function refresh(RefreshTokenRequest $request, RefreshSession $action): AuthResource
    {
        return new AuthResource($action->handle($request->string('refreshToken')->toString()));
    }

    /**
     * Révoque le refresh token, et le jeton d'accès de la requête s'il est valide.
     */
    public function logout(RefreshTokenRequest $request, LogoutSession $action): Response
    {
        $user = Auth::guard('sanctum')->user();
        $accessToken = $user !== null && method_exists($user, 'currentAccessToken') ? $user->currentAccessToken() : null;

        $action->handle(
            $request->string('refreshToken')->toString(),
            $accessToken instanceof PersonalAccessToken ? $accessToken : null,
        );

        return response()->noContent();
    }

    /**
     * Connexion ou inscription avec un idToken Google.
     */
    public function google(GoogleLoginRequest $request, GoogleLogin $action): AuthResource
    {
        $username = $request->input('username');

        return new AuthResource($action->handle(
            $request->string('idToken')->toString(),
            is_string($username) ? $username : null,
        ));
    }
}
