<?php

namespace App\Http\Requests\Auth;

use App\Auth\AuthRules;
use App\Http\Requests\ApiRequest;

/**
 * GET /auth/username-available?username=… : obligatoire et au format du pseudo.
 */
final class UsernameAvailabilityRequest extends ApiRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'username' => ['required', ...AuthRules::username()],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return AuthRules::messages();
    }
}
