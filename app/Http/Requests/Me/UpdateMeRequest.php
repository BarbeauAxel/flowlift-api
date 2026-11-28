<?php

namespace App\Http\Requests\Me;

use App\Auth\AuthRules;
use App\Http\Requests\ApiRequest;
use Closure;

/**
 * PATCH /me : { username?, birthDate? (AAAA-MM-JJ ou null), weeklyGoal?, timeZone? }. Seuls les champs présents
 * sont validés et modifiés ; « null » n'est permis que pour birthDate (efface la date). timeZone est contrôlé par
 * l'Action (400 invalid_time_zone, et non une erreur de validation).
 */
final class UpdateMeRequest extends ApiRequest
{
    public const FIELDS = ['username', 'birthDate', 'weeklyGoal', 'timeZone'];

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'username' => ['sometimes', 'required', ...AuthRules::username()],
            'weeklyGoal' => ['sometimes', 'required', 'integer:strict', 'between:1,7'],
            'birthDate' => ['sometimes', 'nullable', 'string', 'date_format:Y-m-d', function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value)) {
                    return;
                }
                if ($value < '1900-01-01') {
                    $fail('La date de naissance doit être postérieure au 1er janvier 1900.');
                } elseif ($value > now()->utc()->format('Y-m-d')) {
                    $fail('La date de naissance ne peut pas être dans le futur.');
                }
            }],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return AuthRules::messages();
    }

    /**
     * Champs présents dans le corps (null compris), avec leur valeur.
     *
     * @return array<string, mixed>
     */
    public function changes(): array
    {
        /** @var array<string, mixed> $body */
        $body = $this->json()->all();

        return array_intersect_key($body, array_flip(self::FIELDS));
    }
}
