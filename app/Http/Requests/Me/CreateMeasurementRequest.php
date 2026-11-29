<?php

namespace App\Http\Requests\Me;

use App\Actions\Me\Measurements;
use App\Enums\MeasurementType;
use App\Http\Requests\ApiRequest;
use App\Rules\IsoDateTimeRule;
use App\Support\IsoDateTime;
use Carbon\CarbonImmutable;
use Closure;

/**
 * POST /me/measurements : { type ("Weight" | "Height", ou 0 | 1), value (nombre, 2 décimales au plus, poids 20 à
 * 400 kg et taille 50 à 260 cm, bornes incluses), measuredAt? (ISO 8601, pas dans le futur à 5 min près) }.
 */
final class CreateMeasurementRequest extends ApiRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'type' => ['required', function (string $attribute, mixed $value, Closure $fail): void {
                if (self::parseType($value) === null) {
                    $fail('Le champ :attribute doit valoir Weight ou Height.');
                }
            }],
            'value' => ['required', function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_int($value) && ! is_float($value)) {
                    $fail('Le champ :attribute doit être un nombre.');

                    return;
                }
                if (preg_match('/^-?\d+(\.\d{1,2})?$/', (string) $value) !== 1) {
                    $fail('La valeur doit avoir au plus 2 décimales.');

                    return;
                }
                $type = self::parseType($this->input('type'));
                if ($type !== null) {
                    [$min, $max, $unit] = Measurements::BOUNDS[$type->value];
                    if ($value < $min || $value > $max) {
                        $fail("La valeur doit être comprise entre {$min} et {$max} {$unit}.");
                    }
                }
            }],
            'measuredAt' => ['nullable', new IsoDateTimeRule, function (string $attribute, mixed $value, Closure $fail): void {
                $date = IsoDateTime::parse($value);
                if ($date !== null && $date->gt(now()->addMinutes(Measurements::FUTURE_TOLERANCE_MINUTES))) {
                    $fail('La date de mesure ne peut pas être dans le futur.');
                }
            }],
        ];
    }

    public function type(): MeasurementType
    {
        return self::parseType($this->input('type')) ?? throw new \LogicException('Type validé absent.');
    }

    public function value(): int|float
    {
        $value = $this->input('value');

        return is_int($value) || is_float($value) ? $value : throw new \LogicException('Valeur validée absente.');
    }

    public function measuredAt(): ?CarbonImmutable
    {
        return IsoDateTime::parse($this->input('measuredAt'));
    }

    /** Nom exact de l'énumération (« Weight ») ou entier (0 = Weight, 1 = Height), comme en C#. */
    public static function parseType(mixed $value): ?MeasurementType
    {
        $cases = MeasurementType::cases();
        if (is_int($value) || (is_string($value) && ctype_digit($value))) {
            return $cases[(int) $value] ?? null;
        }

        return is_string($value) ? MeasurementType::tryFrom($value) : null;
    }
}
