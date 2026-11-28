<?php

namespace App\Http\Requests\Auth;

use App\Auth\AuthRules;
use App\Http\Requests\ApiRequest;
use App\Models\User;

/**
 * POST /auth/login : { email, password }, non vides ; e-mail de 256 caractères au plus, mot de passe de 128.
 */
final class LoginRequest extends ApiRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'max:'.User::EMAIL_MAX_LENGTH],
            'password' => ['required', 'string', 'max:'.AuthRules::PASSWORD_MAX_LENGTH],
        ];
    }
}
