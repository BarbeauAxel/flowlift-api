<?php

namespace App\Http\Resources;

use App\Services\Storage\FileStorage;
use App\Support\Json;
use Carbon\CarbonImmutable;

/**
 * Forme JSON d'une séance (SessionListItem, SessionDetailResponse, LastPerformanceResponse en C#), à partir des
 * lignes de SessionProjection. Dates en ISO 8601 UTC, décimaux en nombres JSON, durées arrondies à la seconde
 * (au pair le plus proche pour une demi-seconde, comme Math.Round en C#).
 */
final class SessionResource
{
    /** @return array<string, mixed> */
    public static function item(object $row): array
    {
        return [
            'id' => self::string($row, 'id'),
            'name' => self::string($row, 'name'),
            'workoutId' => self::string($row, 'workout_id'),
            'startedAt' => self::date($row, 'started_at'),
            'endedAt' => self::date($row, 'ended_at'),
            'durationSeconds' => self::seconds($row->duration_seconds ?? null),
            'exercisesCount' => self::int($row, 'exercises_count'),
            'setsCount' => self::int($row, 'sets_count'),
            'volumeKg' => self::number($row->volume_kg ?? null),
            'tags' => self::json($row, 'tags'),
            'photoUrl' => self::url($row, 'photo_path'),
        ];
    }

    /**
     * @param  iterable<object>  $lines
     * @return array<string, mixed>
     */
    public static function detail(object $row, iterable $lines): array
    {
        $exercises = [];
        foreach ($lines as $line) {
            $exercises[] = [
                'id' => self::string($line, 'id'),
                'order' => self::int($line, 'order'),
                'exercise' => [
                    'id' => self::string($line, 'exercise_id'),
                    'label' => self::string($line, 'label'),
                    'imageUrl' => self::url($line, 'image_path'),
                    'metrics' => self::json($line, 'metrics'),
                    'isDeleted' => (bool) ($line->is_deleted ?? false),
                ],
                'feedback' => self::string($line, 'feedback'),
                'tags' => self::json($line, 'tags'),
                'volumeKg' => self::number($line->volume_kg ?? null),
                'sets' => array_map(fn (array $set): array => [
                    'id' => $set['id'] ?? null,
                    'order' => $set['order'] ?? null,
                    'type' => $set['type'] ?? null,
                    'reps' => $set['reps'] ?? null,
                    'values' => self::values($set['values'] ?? []),
                ], self::json($line, 'sets')),
            ];
        }

        return [
            'id' => self::string($row, 'id'),
            'name' => self::string($row, 'name'),
            'workoutId' => self::string($row, 'workout_id'),
            'startedAt' => self::date($row, 'started_at'),
            'endedAt' => self::date($row, 'ended_at'),
            'durationSeconds' => self::seconds($row->duration_seconds ?? null),
            'feedback' => self::string($row, 'feedback'),
            'score' => is_numeric($row->score ?? null) ? Json::number((string) $row->score) : null,
            'tags' => self::json($row, 'tags'),
            'photoUrl' => self::url($row, 'photo_path'),
            'volumeKg' => self::number($row->volume_kg ?? null), // = Σ des volumes des exercices (même règle)
            'exercises' => $exercises,
        ];
    }

    /**
     * last-performance : séries de toutes les occurrences de l'exercice, renumérotées à partir de 1.
     *
     * @param  iterable<object>  $lines  lignes de l'exercice dans la séance, avec leurs séries (SETS_SQL)
     * @return array<string, mixed>
     */
    public static function lastPerformance(object $session, iterable $lines): array
    {
        $sets = [];
        foreach ($lines as $line) {
            foreach (self::json($line, 'sets') as $set) {
                $sets[] = [
                    'order' => count($sets) + 1,
                    'type' => $set['type'] ?? null,
                    'reps' => $set['reps'] ?? null,
                    'values' => self::values($set['values'] ?? []),
                ];
            }
        }

        return ['sessionId' => self::string($session, 'id'), 'startedAt' => self::date($session, 'started_at'), 'sets' => $sets];
    }

    /** Somme de secondes (epoch) arrondie à la seconde, null sans valeur. */
    public static function seconds(mixed $value): ?int
    {
        return is_numeric($value) ? (int) round((float) $value, 0, PHP_ROUND_HALF_EVEN) : null;
    }

    public static function number(mixed $value): int|float
    {
        return Json::number(is_numeric($value) ? (string) $value : '0');
    }

    /**
     * @param  mixed  $values  [{ metricId, value (texte exact) }]
     * @return list<array{metricId: mixed, value: int|float}>
     */
    private static function values(mixed $values): array
    {
        return array_values(array_map(fn (mixed $value): array => [
            'metricId' => is_array($value) ? ($value['metricId'] ?? null) : null,
            'value' => self::number(is_array($value) ? ($value['value'] ?? null) : null),
        ], is_array($values) ? $values : []));
    }

    private static function date(object $row, string $column): ?string
    {
        $value = $row->{$column} ?? null;

        return is_string($value) ? Json::date(CarbonImmutable::parse($value)) : null;
    }

    private static function url(object $row, string $column): ?string
    {
        $path = self::string($row, $column);

        return $path === null ? null : app(FileStorage::class)->publicUrl($path);
    }

    private static function string(object $row, string $column): ?string
    {
        $value = $row->{$column} ?? null;

        return is_scalar($value) ? (string) $value : null;
    }

    private static function int(object $row, string $column): int
    {
        $value = $row->{$column} ?? 0;

        return is_numeric($value) ? (int) $value : 0;
    }

    /** @return list<array<string, mixed>> */
    private static function json(object $row, string $column): array
    {
        $value = $row->{$column} ?? null;
        $decoded = is_string($value) ? json_decode($value, true, flags: JSON_THROW_ON_ERROR) : [];

        /** @var list<array<string, mixed>> */
        return is_array($decoded) ? array_values($decoded) : [];
    }
}
