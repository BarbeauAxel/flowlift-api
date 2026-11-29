<?php

namespace App\Http\Resources;

use App\Auth\AuthResult;
use App\Support\Json;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Réponse « jetons » (AuthResponse en C#), dans cet ordre (vérifié par un test) :
 * { accessToken, accessTokenExpiresAt, refreshToken, refreshTokenExpiresAt, user: { id, username, email } }.
 *
 * @property-read AuthResult $resource
 */
final class AuthResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $result = $this->resource;

        return [
            'accessToken' => $result->accessToken,
            'accessTokenExpiresAt' => Json::date($result->accessTokenExpiresAt),
            'refreshToken' => $result->refreshToken,
            'refreshTokenExpiresAt' => Json::date($result->refreshTokenExpiresAt),
            'user' => [
                'id' => $result->user->id,
                'username' => $result->user->username,
                'email' => $result->user->email,
            ],
        ];
    }
}
