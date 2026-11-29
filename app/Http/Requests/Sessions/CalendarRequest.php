<?php

namespace App\Http\Requests\Sessions;

use App\Http\Requests\ApiRequest;

/** GET /sessions/calendar?month=AAAA-MM : mois obligatoire, de 01 à 12. */
final class CalendarRequest extends ApiRequest
{
    private const PATTERN = '/^(\d{4})-(0[1-9]|1[0-2])$/';

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'month' => ['required', 'string', 'regex:'.self::PATTERN],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['month.regex' => 'Mois attendu au format AAAA-MM.', 'month.required' => 'Mois attendu au format AAAA-MM.'];
    }

    /** @return array{0: int, 1: int} année et mois */
    public function month(): array
    {
        preg_match(self::PATTERN, $this->string('month')->toString(), $parts);

        return [(int) ($parts[1] ?? 0), (int) ($parts[2] ?? 0)];
    }
}
