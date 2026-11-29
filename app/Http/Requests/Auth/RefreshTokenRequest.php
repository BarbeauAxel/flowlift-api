<?php

namespace App\Http\Requests\Auth;

use App\Http\Requests\ApiRequest;

/**
 * POST /auth/refresh et POST /auth/logout : { refreshToken }, non vide, 256 caractères au plus.
 */
final class RefreshTokenRequest extends ApiRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'refreshToken' => ['required', 'string', 'max:256'],
        ];
    }
}
