<?php

namespace App\Actions\Exercises;

use App\Models\Exercise;
use Illuminate\Support\Facades\DB;

/**
 * Likes d'un exercice, idempotents et exacts sous concurrence : jamais de lecture suivie d'une écriture du
 * compteur. Like : INSERT … ON CONFLICT DO NOTHING, puis likes_count + 1 seulement si une ligne a été insérée.
 * Unlike : DELETE, puis likes_count - 1 seulement si une ligne a été supprimée et si le compteur est positif.
 * Chaque fois dans une seule transaction.
 */
final class LikeExercise
{
    /** PUT /exercises/{id}/like : exercice invisible (ou supprimé) → 404. */
    public function like(string $userId, string $id): void
    {
        if (! Exercise::query()->visibleTo($userId)->whereKey($id)->exists()) {
            throw ExerciseErrors::notFound();
        }

        DB::transaction(function () use ($userId, $id): void {
            $inserted = DB::affectingStatement(
                'insert into exercise_likes (user_id, exercise_id, liked_at) values (?, ?, ?) on conflict do nothing',
                [$userId, $id, now()->utc()],
            );
            if ($inserted === 1) {
                DB::update('update exercises set likes_count = likes_count + 1 where id = ?', [$id]);
            }
        });
    }

    /**
     * DELETE /exercises/{id}/like : retirer son like reste possible sur un exercice devenu invisible (repassé en
     * privé, ou supprimé) ; sans like, un exercice invisible répond 404.
     */
    public function unlike(string $userId, string $id): void
    {
        $deleted = DB::transaction(function () use ($userId, $id): int {
            $deleted = DB::table('exercise_likes')->where('user_id', $userId)->where('exercise_id', $id)->delete();
            if ($deleted === 1) {
                DB::update('update exercises set likes_count = likes_count - 1 where id = ? and likes_count > 0', [$id]);
            }

            return $deleted;
        });

        if ($deleted === 0 && ! Exercise::query()->visibleTo($userId)->whereKey($id)->exists()) {
            throw ExerciseErrors::notFound();
        }
    }
}
