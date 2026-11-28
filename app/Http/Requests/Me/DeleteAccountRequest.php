<?php

namespace App\Http\Requests\Me;

use App\Http\Requests\ApiRequest;

/**
 * DELETE /me : corps facultatif { password: string | null }, ou pas de corps du tout.
 */
final class DeleteAccountRequest extends ApiRequest
{
    protected bool $requiresBody = false;

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'password' => ['nullable', 'string'],
        ];
    }

    public function password(): ?string
    {
        $value = $this->input('password');

        return is_string($value) ? $value : null;
    }
}
