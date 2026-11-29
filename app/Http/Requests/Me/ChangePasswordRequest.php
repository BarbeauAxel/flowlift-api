<?php

namespace App\Http\Requests\Me;

use App\Auth\AuthRules;
use App\Http\Requests\ApiRequest;

/**
 * PUT /me/password : { currentPassword (null, ou 128 caractères au plus), newPassword (règles du mot de passe) }.
 */
final class ChangePasswordRequest extends ApiRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'currentPassword' => ['nullable', 'string', 'max:'.AuthRules::PASSWORD_MAX_LENGTH],
            'newPassword' => ['required', ...AuthRules::password()],
        ];
    }

    public function currentPassword(): ?string
    {
        $value = $this->input('currentPassword');

        return is_string($value) ? $value : null;
    }
}
