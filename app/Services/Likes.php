<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Likes idempotents et exacts sous concurrence (exercices, programmes) : jamais de lecture suivie d'une écriture
 * du compteur.
 * - like : INSERT … ON CONFLICT DO NOTHING, puis likes_count + 1 seulement si une ligne a été insérée ;
 * - unlike : DELETE, puis likes_count - 1 seulement si une ligne a été supprimée et si le compteur est positif.
 * Chaque fois dans une seule transaction. Le compteur ne touche pas updated_at (ExecuteUpdate en C#).
 */
final class Likes
{
    public const EXERCISES = ['likes' => 'exercise_likes', 'key' => 'exercise_id', 'table' => 'exercises'];

    public const WORKOUTS = ['likes' => 'workout_likes', 'key' => 'workout_id', 'table' => 'workouts'];

    /** @param  array{likes: string, key: string, table: string}  $target  EXERCISES ou WORKOUTS */
    public function like(array $target, string $userId, string $id): void
    {
        DB::transaction(function () use ($target, $userId, $id): void {
            $inserted = DB::affectingStatement(
                "insert into {$target['likes']} (user_id, {$target['key']}, liked_at) values (?, ?, ?) on conflict do nothing",
                [$userId, $id, now()->utc()],
            );
            if ($inserted === 1) {
                DB::update("update {$target['table']} set likes_count = likes_count + 1 where id = ?", [$id]);
            }
        });
    }

    /**
     * @param  array{likes: string, key: string, table: string}  $target  EXERCISES ou WORKOUTS
     * @return bool une ligne a-t-elle été supprimée ?
     */
    public function unlike(array $target, string $userId, string $id): bool
    {
        return DB::transaction(function () use ($target, $userId, $id): bool {
            $deleted = DB::table($target['likes'])->where('user_id', $userId)->where($target['key'], $id)->delete();
            if ($deleted === 1) {
                DB::update("update {$target['table']} set likes_count = likes_count - 1 where id = ? and likes_count > 0", [$id]);
            }

            return $deleted === 1;
        });
    }
}
