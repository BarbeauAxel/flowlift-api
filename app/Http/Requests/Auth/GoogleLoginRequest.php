<?php

namespace App\Http\Requests\Auth;

use App\Auth\AuthRules;
use App\Http\Requests\ApiRequest;
use App\Rules\NotEmptyString;

/**
 * POST /auth/google : { idToken (non vide, 4096 caractères au plus), username (null, ou au format du pseudo) }.
 */
final class GoogleLoginRequest extends ApiRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'idToken' => ['required', 'string', 'max:4096'],
            // null ou absent : pas de pseudo. Une chaîne vide n'équivaut pas à un pseudo absent (refusée, comme en C#).
            'username' => ['nullable', new NotEmptyString, ...AuthRules::username()],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return AuthRules::messages();
    }
}
