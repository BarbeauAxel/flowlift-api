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
use App\OpenApi\ApiOperation;
use App\OpenApi\Query;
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
    #[ApiOperation(id: 'Register', tag: 'Auth', summary: 'Crée un compte (e-mail, pseudo, mot de passe) et renvoie les jetons.', body: 'RegisterRequest', responses: [201 => 'AuthResponse'], errors: [409 => ['email_taken', 'username_taken']], headers: [201 => ['Location' => '/me']])]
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
    #[ApiOperation(id: 'IsUsernameAvailable', tag: 'Auth', summary: 'Indique si un pseudo est libre (vérification pendant la saisie).', query: Query::USERNAME, responses: [200 => 'UsernameAvailabilityResponse'])]
    public function usernameAvailable(UsernameAvailabilityRequest $request, CheckUsernameAvailability $action): JsonResponse
    {
        return response()->json(['available' => $action->handle($request->string('username')->toString())]);
    }

    /**
     * Connexion par e-mail et mot de passe.
     */
    #[ApiOperation(id: 'Login', tag: 'Auth', summary: 'Connexion par e-mail et mot de passe.', body: 'LoginRequest', responses: [200 => 'AuthResponse'], errors: [401 => ['invalid_credentials']])]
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
    #[ApiOperation(id: 'Refresh', tag: 'Auth', summary: 'Échange un refresh token contre de nouveaux jetons (rotation).', body: 'RefreshRequest', responses: [200 => 'AuthResponse'], errors: [401 => ['invalid_refresh_token', 'token_reused'], 409 => ['refresh_in_progress']])]
    public function refresh(RefreshTokenRequest $request, RefreshSession $action): AuthResource
    {
        return new AuthResource($action->handle($request->string('refreshToken')->toString()));
    }

    /**
     * Révoque le refresh token, et le jeton d'accès de la requête s'il est valide.
     */
    #[ApiOperation(id: 'Logout', tag: 'Auth', summary: 'Révoque le refresh token (et le jeton d\'accès de la requête s\'il est valide). Toujours 204.', body: 'RefreshRequest', responses: [204 => null])]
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
    #[ApiOperation(id: 'GoogleLogin', tag: 'Auth', summary: 'Connexion ou inscription avec un idToken Google (200 dans les deux cas).', body: 'GoogleLoginRequest', responses: [200 => 'AuthResponse'], errors: [400 => ['username_required'], 401 => ['invalid_google_token'], 409 => ['email_taken', 'username_taken']])]
    public function google(GoogleLoginRequest $request, GoogleLogin $action): AuthResource
    {
        $username = $request->input('username');

        return new AuthResource($action->handle(
            $request->string('idToken')->toString(),
            is_string($username) ? $username : null,
        ));
    }
}
