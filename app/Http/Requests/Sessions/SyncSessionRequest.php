<?php

namespace App\Http\Requests\Sessions;

use App\Actions\Sessions\SessionRules;
use App\Actions\Sessions\SyncSession;
use App\Enums\SetType;
use App\Http\Requests\ApiRequest;
use App\Models\SessionExercise;
use App\Models\WorkoutSession;
use App\Rules\IsoDateTimeRule;
use App\Support\IsoDateTime;
use App\Support\JsonEnum;
use Carbon\CarbonImmutable;
use Closure;

/**
 * PUT /sessions/{id} : la séance complète saisie hors ligne (SyncSessionRequest en C#). L'ordre des exercices et
 * des séries est leur position dans les tableaux ; « score » et tout champ inconnu sont ignorés.
 * - startedAt obligatoire, pas dans le futur (5 min de tolérance) ; endedAt facultatif, pas dans le futur,
 *   ≥ startedAt, 24 h au plus ;
 * - name 128 caractères au plus, feedback 1000 (séance et lignes), tagIds 20 au plus (séance et lignes) ;
 * - 0 à 50 exercices, 50 séries par exercice, 10 valeurs par série, une valeur par métrique, reps de 0 à 1000,
 *   valeur de 3 décimales au plus (numeric(10,3)) ; tous les Id de lignes et de séries distincts.
 *
 * @phpstan-import-type SyncData from SyncSession
 */
final class SyncSessionRequest extends ApiRequest
{
    private const NIL_UUID = '00000000-0000-0000-0000-000000000000';

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $tags = fn (): array => ['nullable', 'array', 'list', 'max:'.SessionRules::MAX_TAGS];
        $id = ['required', 'uuid', 'not_in:'.self::NIL_UUID];

        return [
            'workoutId' => ['nullable', 'uuid'],
            'name' => ['nullable', 'string', 'max:'.WorkoutSession::NAME_MAX_LENGTH],
            'startedAt' => ['required', new IsoDateTimeRule, function (string $attribute, mixed $value, Closure $fail): void {
                if (self::inFuture(IsoDateTime::parse($value))) {
                    $fail('Le début de la séance ne peut pas être dans le futur.');
                }
            }],
            'endedAt' => ['nullable', new IsoDateTimeRule, function (string $attribute, mixed $value, Closure $fail): void {
                $ended = IsoDateTime::parse($value);
                $started = IsoDateTime::parse($this->input('startedAt'));
                if ($ended === null || $started === null) {
                    return;
                }
                if (self::inFuture($ended)) {
                    $fail('La fin de la séance ne peut pas être dans le futur.');
                } elseif ($ended->lt($started)) {
                    $fail('La fin de la séance doit être postérieure à son début.');
                } elseif ($ended->gt($started->addHours(SessionRules::MAX_DURATION_HOURS))) {
                    $fail('Une séance dure au plus 24 heures.');
                }
            }],
            'feedback' => ['nullable', 'string', 'max:'.WorkoutSession::FEEDBACK_MAX_LENGTH],
            'tagIds' => $tags(),
            'tagIds.*' => ['required', 'uuid'],
            'exercises' => ['nullable', 'array', 'list', 'max:'.SessionRules::MAX_EXERCISES, function (string $attribute, mixed $value, Closure $fail): void {
                $ids = self::lineAndSetIds($value);
                if (count($ids) !== count(array_unique($ids))) {
                    $fail('Chaque exercice de séance et chaque série doit avoir un id distinct.');
                }
            }],
            'exercises.*' => ['required', 'array'],
            'exercises.*.id' => $id,
            'exercises.*.exerciseId' => $id,
            'exercises.*.feedback' => ['nullable', 'string', 'max:'.SessionExercise::FEEDBACK_MAX_LENGTH],
            'exercises.*.tagIds' => $tags(),
            'exercises.*.tagIds.*' => ['required', 'uuid'],
            'exercises.*.sets' => ['nullable', 'array', 'list', 'max:'.SessionRules::MAX_SETS_PER_EXERCISE],
            'exercises.*.sets.*' => ['required', 'array'],
            'exercises.*.sets.*.id' => $id,
            'exercises.*.sets.*.type' => ['nullable', function (string $attribute, mixed $value, Closure $fail): void {
                if (JsonEnum::parse(SetType::class, $value) === null) {
                    $fail('Le champ :attribute doit valoir Normal, Warmup, Drop ou Failure.');
                }
            }],
            'exercises.*.sets.*.reps' => ['nullable', 'integer:strict', 'between:0,'.SessionRules::MAX_REPS],
            'exercises.*.sets.*.values' => ['nullable', 'array', 'list', 'max:'.SessionRules::MAX_VALUES_PER_SET, function (string $attribute, mixed $value, Closure $fail): void {
                $metrics = array_map(fn (mixed $item): mixed => is_array($item) && is_string($item['metricId'] ?? null) ? strtolower($item['metricId']) : null, is_array($value) ? $value : []);
                if (count($metrics) !== count(array_unique($metrics, SORT_REGULAR))) {
                    $fail('Une seule valeur par métrique et par série.');
                }
            }],
            'exercises.*.sets.*.values.*' => ['required', 'array'],
            'exercises.*.sets.*.values.*.metricId' => $id,
            // Obligatoire, écart volontaire (la version C# prenait 0 pour une valeur absente) : un nombre JSON d'au plus
            // 3 décimales et 7 chiffres entiers.
            'exercises.*.sets.*.values.*.value' => ['required', function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_int($value) && ! is_float($value)) {
                    $fail('Le champ :attribute doit être un nombre.');
                } elseif (abs($value) >= 10_000_000 || round($value, 3) != $value) {
                    $fail("'Value' ne doit pas dépasser 10 chiffres au total, dont 3 décimales.");
                }
            }],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'tagIds.max' => SessionRules::MAX_TAGS.' libellés au maximum.',
            'exercises.*.tagIds.max' => SessionRules::MAX_TAGS.' libellés au maximum.',
            'exercises.max' => SessionRules::MAX_EXERCISES.' exercices au maximum.',
            'exercises.*.sets.max' => SessionRules::MAX_SETS_PER_EXERCISE.' séries au maximum par exercice.',
            'exercises.*.sets.*.values.max' => SessionRules::MAX_VALUES_PER_SET.' valeurs au maximum par série.',
        ];
    }

    /**
     * Corps validé, Id en minuscules.
     *
     * @return SyncData
     */
    public function syncData(): array
    {
        $lower = fn (mixed $value): string => is_string($value) ? strtolower($value) : '';
        $text = fn (mixed $value): ?string => is_string($value) ? $value : null;
        $ids = fn (mixed $values): array => array_values(array_map($lower, is_array($values) ? $values : []));
        /** @var list<array<string, mixed>> $lines */
        $lines = $this->input('exercises') ?? [];
        $startedAt = IsoDateTime::parse($this->input('startedAt')) ?? throw new \LogicException('startedAt validé absent.');

        return [
            'workoutId' => is_string($this->input('workoutId')) ? strtolower($this->input('workoutId')) : null,
            'name' => $text($this->input('name')),
            'startedAt' => $startedAt,
            'endedAt' => IsoDateTime::parse($this->input('endedAt')),
            'feedback' => $text($this->input('feedback')),
            'tagIds' => $ids($this->input('tagIds')),
            'exercises' => array_map(fn (array $line): array => [
                'id' => $lower($line['id'] ?? null),
                'exerciseId' => $lower($line['exerciseId'] ?? null),
                'feedback' => $text($line['feedback'] ?? null),
                'tagIds' => $ids($line['tagIds'] ?? null),
                'sets' => array_values(array_map(fn (mixed $set): array => is_array($set) ? [
                    'id' => $lower($set['id'] ?? null),
                    'type' => JsonEnum::parse(SetType::class, $set['type'] ?? null) ?? SetType::Normal,
                    'reps' => is_int($set['reps'] ?? null) ? $set['reps'] : null,
                    'values' => array_values(array_map(fn (mixed $value): array => is_array($value) ? [
                        'metricId' => $lower($value['metricId'] ?? null),
                        'value' => SessionRules::decimal(is_int($value['value'] ?? null) || is_float($value['value'] ?? null) ? $value['value'] : 0),
                    ] : ['metricId' => '', 'value' => '0.000'], is_array($set['values'] ?? null) ? $set['values'] : [])),
                ] : ['id' => '', 'type' => SetType::Normal, 'reps' => null, 'values' => []], is_array($line['sets'] ?? null) ? $line['sets'] : [])),
            ], $lines),
        ];
    }

    private static function inFuture(?CarbonImmutable $date): bool
    {
        return $date !== null && $date->gt(now()->addMinutes(SessionRules::FUTURE_TOLERANCE_MINUTES));
    }

    /** @return list<string> Id des lignes puis des séries, en minuscules */
    private static function lineAndSetIds(mixed $lines): array
    {
        $ids = [];
        foreach (is_array($lines) ? $lines : [] as $line) {
            if (! is_array($line)) {
                continue;
            }
            if (is_string($line['id'] ?? null)) {
                $ids[] = strtolower($line['id']);
            }
            foreach (is_array($line['sets'] ?? null) ? $line['sets'] : [] as $set) {
                if (is_array($set) && is_string($set['id'] ?? null)) {
                    $ids[] = strtolower($set['id']);
                }
            }
        }

        return $ids;
    }
}
