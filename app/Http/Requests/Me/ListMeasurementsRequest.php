<?php

namespace App\Http\Requests\Me;

use App\Enums\MeasurementType;
use App\Http\Requests\ApiRequest;
use App\Rules\IsoDateTimeRule;
use App\Support\IsoDateTime;
use Carbon\CarbonImmutable;
use Closure;

/**
 * GET /me/measurements?type=Weight&from=&to= : type obligatoire (nom exact ou entier) ; from et to facultatifs,
 * inclus, de n'importe quel décalage ; to ≥ from. Encoder « + » en %2B dans from et to.
 */
final class ListMeasurementsRequest extends ApiRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'type' => ['required', function (string $attribute, mixed $value, Closure $fail): void {
                if (CreateMeasurementRequest::parseType($value) === null) {
                    $fail('Le champ :attribute doit valoir Weight ou Height.');
                }
            }],
            'from' => ['nullable', new IsoDateTimeRule],
            'to' => ['nullable', new IsoDateTimeRule, function (string $attribute, mixed $value, Closure $fail): void {
                $from = $this->from();
                $to = IsoDateTime::parse($value);
                if ($from !== null && $to !== null && $to->lt($from)) {
                    $fail('La date de fin doit être postérieure ou égale à la date de début.');
                }
            }],
        ];
    }

    public function type(): MeasurementType
    {
        return CreateMeasurementRequest::parseType($this->query('type')) ?? throw new \LogicException('Type validé absent.');
    }

    public function from(): ?CarbonImmutable
    {
        return IsoDateTime::parse($this->query('from'));
    }

    public function to(): ?CarbonImmutable
    {
        return IsoDateTime::parse($this->query('to'));
    }
}
