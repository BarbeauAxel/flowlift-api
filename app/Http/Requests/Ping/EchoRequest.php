<?php

namespace App\Http\Requests\Ping;

use App\Http\Requests\ApiRequest;

/**
 * POST /ping/echo : { message (non vide, 200 caractères au plus), repeat (1 à 10) }.
 */
final class EchoRequest extends ApiRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'message' => ['required', 'string', 'max:200'],
            'repeat' => ['required', 'integer', 'between:1,10'],
        ];
    }

    public function message(): string
    {
        return $this->string('message')->toString();
    }

    public function repeat(): int
    {
        return $this->integer('repeat');
    }
}
