<?php

namespace App\Http\Resources;

use App\Services\Storage\FileStorage;
use App\Support\Json;
use Carbon\CarbonImmutable;

/**
 * Forme JSON d'un programme (WorkoutResponse et WorkoutDetailResponse en C#), à partir des lignes de
 * WorkoutProjection : id, name, scheduledDay, tags, exercisesCount, estimatedDurationSeconds, estimationSource,
 * likesCount, likedByMe, isGlobal, isPublic, isMine, createdBy, forkedFrom ; le détail ajoute exercises et
 * lastSession.
 */
final class WorkoutResource
{
    public const HISTORY = 'history';

    public const TARGETS = 'targets';

    /** @return array<string, mixed> */
    public static function item(object $row, string $readerId): array
    {
        $history = $row->history_average_seconds ?? null;
        [$seconds, $source] = is_numeric($history)
            ? [(float) $history, self::HISTORY]
            : [(float) self::int($row, 'targets_seconds'), self::TARGETS];
        $creatorId = self::string($row, 'created_by_user_id');
        $creatorName = self::string($row, 'created_by_username');
        $origin = self::json($row, 'forked_from');

        return [
            'id' => self::string($row, 'id'),
            'name' => self::string($row, 'name'),
            'scheduledDay' => self::string($row, 'scheduled_day'),
            'tags' => self::json($row, 'tags') ?? [],
            'exercisesCount' => self::int($row, 'exercises_count'),
            'estimatedDurationSeconds' => self::roundToMinute($seconds),
            'estimationSource' => $source,
            'likesCount' => self::int($row, 'likes_count'),
            'likedByMe' => (bool) ($row->liked_by_me ?? false),
            'isGlobal' => (bool) ($row->is_global ?? false),
            'isPublic' => (bool) ($row->is_public ?? false),
            'isMine' => $creatorId === $readerId,
            // Null pour un programme global, ou si le créateur a supprimé son compte.
            'createdBy' => $creatorId === null || $creatorName === null ? null : ['id' => $creatorId, 'username' => $creatorName],
            // L'origine, seulement si elle est encore visible par le lecteur.
            'forkedFrom' => $origin === null ? null : ['id' => $origin['id'] ?? null, 'name' => $origin['name'] ?? null],
        ];
    }

    /**
     * @param  iterable<object>  $lines
     * @return array<string, mixed>
     */
    public static function detail(object $row, iterable $lines, ?object $lastSession, string $readerId): array
    {
        $storage = app(FileStorage::class);
        $exercises = [];
        foreach ($lines as $line) {
            $imagePath = self::string($line, 'image_path');
            $exercises[] = [
                'id' => self::string($line, 'id'),
                'order' => self::int($line, 'order'),
                'exercise' => [
                    'id' => self::string($line, 'exercise_id'),
                    'label' => self::string($line, 'label'),
                    'imageUrl' => $imagePath === null ? null : $storage->publicUrl($imagePath),
                    'tags' => self::json($line, 'tags') ?? [],
                    'metrics' => self::json($line, 'metrics') ?? [],
                    'isDeleted' => (bool) ($line->is_deleted ?? false),
                ],
                'targetSets' => self::nullableInt($line, 'target_sets'),
                'targetReps' => self::nullableInt($line, 'target_reps'),
                'restTimeSeconds' => self::nullableInt($line, 'rest_time_seconds'),
            ];
        }

        $startedAt = $lastSession === null ? null : self::string($lastSession, 'started_at');

        return self::item($row, $readerId) + [
            'exercises' => $exercises,
            'lastSession' => $lastSession === null || $startedAt === null ? null : [
                'id' => self::string($lastSession, 'id'),
                'startedAt' => Json::date(CarbonImmutable::parse($startedAt)),
                // Arrondie à la seconde (Math.Round en C# : au pair le plus proche pour une demi-seconde).
                'durationSeconds' => (int) round((float) self::string($lastSession, 'duration_seconds'), 0, PHP_ROUND_HALF_EVEN),
                'volumeKg' => Json::number(self::string($lastSession, 'volume_kg') ?? '0'),
            ],
        ];
    }

    /** Arrondi à la minute la plus proche, une demi-minute vers le haut, en secondes. */
    public static function roundToMinute(float $seconds): int
    {
        return (int) round($seconds / 60, 0, PHP_ROUND_HALF_UP) * 60;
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

    private static function nullableInt(object $row, string $column): ?int
    {
        $value = $row->{$column} ?? null;

        return is_numeric($value) ? (int) $value : null;
    }

    /** @return array<array-key, mixed>|null */
    private static function json(object $row, string $column): ?array
    {
        $value = $row->{$column} ?? null;
        if (! is_string($value)) {
            return null;
        }

        $decoded = json_decode($value, true, flags: JSON_THROW_ON_ERROR);

        return is_array($decoded) ? $decoded : null;
    }
}
