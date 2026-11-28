<?php

namespace App\Actions\Workouts;

use App\Models\Workout;
use App\Services\TrainingVolume;
use App\Support\Visibility\TagVisibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Projections SQL d'un programme pour un lecteur, mises en forme par WorkoutResource :
 * - apply() : une ligne par programme, en UNE requête quel que soit le nombre de lignes (libellés visibles,
 *   nombre d'exercices, moyenne de mes 3 dernières séances terminées, durée selon les objectifs, like, créateur,
 *   origine encore visible) ;
 * - lines() : les lignes du détail, en une requête (exercices supprimés compris) ;
 * - lastSession() : ma dernière séance terminée et son volume, en une requête.
 * Le détail coûte donc trois requêtes, comme en C#.
 */
final class WorkoutProjection
{
    /** Estimation sans historique : séries × (reps × 4 s + repos), avec ces valeurs pour un objectif vide. */
    public const DEFAULT_TARGET_SETS = 3;

    public const DEFAULT_TARGET_REPS = 10;

    public const DEFAULT_REST_SECONDS = 90;

    public const SECONDS_PER_REP = 4;

    /** Séances terminées prises en compte pour l'estimation par l'historique. */
    public const HISTORY_SESSIONS = 3;

    /**
     * @param  Builder<Workout>  $workouts  programmes déjà filtrés (et triés)
     */
    public static function apply(Builder $workouts, string $readerId): QueryBuilder
    {
        $visibleTag = TagVisibility::sql('t');

        return $workouts->toBase()
            ->select([
                'workouts.id', 'workouts.name', 'workouts.scheduled_day', 'workouts.likes_count', 'workouts.is_global',
                'workouts.is_public', 'workouts.created_by_user_id',
            ])
            ->selectRaw(<<<SQL
                (select coalesce(json_agg(json_build_object('id', t.id, 'label', t.label, 'type', t.type) order by t.label, t.id), '[]'::json)
                   from workout_tags wt join tags t on t.id = wt.tag_id
                  where wt.workout_id = workouts.id and {$visibleTag}) as tags
                SQL, [$readerId])
            ->selectRaw('(select count(*) from workout_exercises we where we.workout_id = workouts.id) as exercises_count')
            ->selectRaw(<<<'SQL'
                (select avg(extract(epoch from h.ended_at - h.started_at))
                   from (select s.started_at, s.ended_at from workout_sessions s
                          where s.workout_id = workouts.id and s.user_id = ? and s.ended_at is not null
                          order by s.started_at desc limit 3) h) as history_average_seconds
                SQL, [$readerId])
            ->selectRaw(<<<'SQL'
                (select coalesce(sum(coalesce(we.target_sets, 3) * (coalesce(we.target_reps, 10) * 4 + coalesce(we.rest_time_seconds, 90))), 0)
                   from workout_exercises we where we.workout_id = workouts.id) as targets_seconds
                SQL)
            ->selectRaw('exists(select 1 from workout_likes l where l.workout_id = workouts.id and l.user_id = ?) as liked_by_me', [$readerId])
            ->selectRaw('(select u.username from users u where u.id = workouts.created_by_user_id) as created_by_username')
            ->selectRaw(<<<'SQL'
                (select json_build_object('id', o.id, 'name', o.name) from workouts o
                  where o.id = workouts.forked_from_workout_id and o.deleted_at is null
                    and (o.is_global or o.is_public or o.created_by_user_id = ?)) as forked_from
                SQL, [$readerId]);
    }

    /**
     * Lignes d'un programme, par ordre puis Id : exercices supprimés (isDeleted) ou devenus privés compris.
     *
     * @return Collection<int, stdClass>
     */
    public static function lines(string $workoutId, string $readerId): Collection
    {
        $visibleTag = TagVisibility::sql('t');

        return DB::table('workout_exercises as we')
            ->join('exercises as e', 'e.id', '=', 'we.exercise_id')
            ->where('we.workout_id', $workoutId)
            ->orderBy('we.order')
            ->orderBy('we.id')
            ->select([
                'we.id', 'we.order', 'we.exercise_id', 'e.label', 'we.target_sets', 'we.target_reps', 'we.rest_time_seconds',
            ])
            ->selectRaw('e.deleted_at is not null as is_deleted')
            ->selectRaw('(select p.path from pictures p where p.id = e.image_picture_id) as image_path')
            ->selectRaw(<<<SQL
                (select coalesce(json_agg(json_build_object('id', t.id, 'label', t.label, 'type', t.type) order by t.label, t.id), '[]'::json)
                   from exercise_tags et join tags t on t.id = et.tag_id
                  where et.exercise_id = e.id and {$visibleTag}) as tags
                SQL, [$readerId])
            ->selectRaw(<<<'SQL'
                (select coalesce(json_agg(json_build_object('id', m.id, 'key', m.key, 'label', m.label, 'unit', m.unit) order by m.key, m.id), '[]'::json)
                   from exercise_metrics em join metrics m on m.id = em.metric_id
                  where em.exercise_id = e.id) as metrics
                SQL)
            ->get();
    }

    /** Ma dernière séance terminée de ce programme (par startedAt), avec sa durée et son volume, ou null. */
    public static function lastSession(string $workoutId, string $readerId): ?object
    {
        $volume = app(TrainingVolume::class)->countedValues()
            ->join('session_exercises', 'session_exercises.id', '=', 'sets.session_exercise_id')
            ->whereColumn('session_exercises.workout_session_id', 'workout_sessions.id')
            ->selectRaw(TrainingVolume::SUM_SQL);

        return DB::table('workout_sessions')
            ->where('workout_id', $workoutId)
            ->where('user_id', $readerId)
            ->whereNotNull('ended_at')
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->select(['id', 'started_at'])
            ->selectRaw('extract(epoch from ended_at - started_at) as duration_seconds')
            ->selectSub($volume, 'volume_kg')
            ->first();
    }
}
