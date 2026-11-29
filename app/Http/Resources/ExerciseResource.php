<?php

namespace App\Http\Resources;

use App\Services\Storage\FileStorage;

/**
 * Forme JSON d'un exercice (ExerciseResponse et ExerciseDetailResponse en C#), à partir d'une ligne de
 * ExerciseProjection : id, label, difficulty, tags, metrics, imageUrl, likesCount, likedByMe, isGlobal, isPublic,
 * isMine ; le détail ajoute pictures et createdBy.
 */
final class ExerciseResource
{
    /** @return array<string, mixed> */
    public static function item(object $row, string $readerId): array
    {
        $storage = app(FileStorage::class);
        $imagePath = self::string($row, 'image_path');

        return [
            'id' => self::string($row, 'id'),
            'label' => self::string($row, 'label'),
            'difficulty' => self::int($row, 'difficulty'),
            'tags' => self::json($row, 'tags'),
            'metrics' => self::json($row, 'metrics'),
            'imageUrl' => $imagePath === null ? null : $storage->publicUrl($imagePath),
            'likesCount' => self::int($row, 'likes_count'),
            'likedByMe' => (bool) ($row->liked_by_me ?? false),
            'isGlobal' => (bool) ($row->is_global ?? false),
            'isPublic' => (bool) ($row->is_public ?? false),
            'isMine' => self::string($row, 'created_by_user_id') === $readerId,
        ];
    }

    /** @return array<string, mixed> */
    public static function detail(object $row, string $readerId): array
    {
        $storage = app(FileStorage::class);
        $creatorId = self::string($row, 'created_by_user_id');
        $creatorName = self::string($row, 'created_by_username');

        return self::item($row, $readerId) + [
            'pictures' => array_map(
                fn (array $picture): array => ['id' => $picture['id'], 'url' => $storage->publicUrl(is_string($picture['path'] ?? null) ? $picture['path'] : '')],
                self::json($row, 'pictures'),
            ),
            // Null pour un exercice global, ou si le créateur a supprimé son compte.
            'createdBy' => ($row->is_global ?? false) || $creatorId === null || $creatorName === null
                ? null
                : ['id' => $creatorId, 'username' => $creatorName],
        ];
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
        $value = $row->{$column} ?? '[]';
        $decoded = json_decode(is_string($value) ? $value : '[]', true, flags: JSON_THROW_ON_ERROR);

        /** @var list<array<string, mixed>> */
        return is_array($decoded) ? array_values($decoded) : [];
    }
}
