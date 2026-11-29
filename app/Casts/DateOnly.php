<?php

namespace App\Casts;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Colonne « date » sans heure ni fuseau (DateOnly en C#, ex. users.birth_date) : la date est écrite telle
 * quelle (Y-m-d), sans la conversion en UTC des horodatages, et relue à minuit UTC.
 *
 * @implements CastsAttributes<CarbonImmutable, DateTimeInterface|string>
 */
final class DateOnly implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?CarbonImmutable
    {
        return is_string($value) ? CarbonImmutable::createFromFormat('!Y-m-d', substr($value, 0, 10), 'UTC') ?: null : null;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
            return $value;
        }

        throw new InvalidArgumentException("Date invalide pour {$key} (attendu : AAAA-MM-JJ).");
    }
}
