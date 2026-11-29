<?php

namespace App\Http\Requests\Auth;

use App\Auth\AuthRules;
use App\Http\Requests\ApiRequest;

/**
 * POST /auth/register : { email, username, password }. L'e-mail est validé tel que reçu puis normalisé par
 * l'Action ; le mot de passe n'est jamais modifié.
 */
final class RegisterRequest extends ApiRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'email' => ['required', ...AuthRules::email()],
            'username' => ['required', ...AuthRules::username()],
            'password' => ['required', ...AuthRules::password()],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return AuthRules::messages();
    }
}
