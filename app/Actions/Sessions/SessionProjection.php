<?php

namespace App\Actions\Sessions;

use App\Services\TrainingVolume;
use App\Support\Visibility\TagVisibility;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Projections SQL des séances, mises en forme par SessionResource. Les exercices sont lus même supprimés
 * (isDeleted) ou devenus invisibles : c'est l'historique de l'utilisateur. Volumes : TrainingVolume, dans la
 * requête. Libellés : seulement ceux que le lecteur voit.
 * - list() : une ligne par séance (liste paginée : total + page, deux requêtes) ;
 * - detail() puis lines() : la séance complète en deux requêtes, quelle que soit sa taille.
 */
final class SessionProjection
{
    /** Mes séances (alias ws). */
    public static function mine(string $userId): Builder
    {
        return DB::table('workout_sessions as ws')->where('ws.user_id', $userId);
    }

    public static function list(Builder $sessions, string $readerId): Builder
    {
        return self::common($sessions, $readerId)
            ->selectRaw('(select count(*) from session_exercises se where se.workout_session_id = ws.id) as exercises_count')
            ->selectRaw('(select count(*) from sets s join session_exercises se on se.id = s.session_exercise_id where se.workout_session_id = ws.id) as sets_count');
    }

    public static function detail(string $userId, string $id): ?stdClass
    {
        /** @var stdClass|null */
        return self::common(self::mine($userId)->where('ws.id', $id), $userId)
            ->addSelect(['ws.feedback', 'ws.score'])
            ->first();
    }

    /**
     * Exercices de la séance, par ordre puis Id, avec leurs séries (par ordre puis Id) et leurs valeurs (par
     * métrique), en une requête.
     *
     * @return Collection<int, stdClass>
     */
    public static function lines(string $sessionId, string $readerId): Collection
    {
        $visibleTag = TagVisibility::sql('t');
        $volume = app(TrainingVolume::class)->countedValues()
            ->whereColumn('sets.session_exercise_id', 'se.id')
            ->selectRaw(TrainingVolume::SUM_SQL);

        return DB::table('session_exercises as se')
            ->join('exercises as e', 'e.id', '=', 'se.exercise_id')
            ->where('se.workout_session_id', $sessionId)
            ->orderBy('se.order')
            ->orderBy('se.id')
            ->select(['se.id', 'se.order', 'se.feedback', 'se.exercise_id', 'e.label'])
            ->selectRaw('e.deleted_at is not null as is_deleted')
            ->selectRaw('(select p.path from pictures p where p.id = e.image_picture_id) as image_path')
            ->selectRaw(<<<'SQL'
                (select coalesce(json_agg(json_build_object('id', m.id, 'key', m.key, 'label', m.label, 'unit', m.unit) order by m.key, m.id), '[]'::json)
                   from exercise_metrics em join metrics m on m.id = em.metric_id where em.exercise_id = e.id) as metrics
                SQL)
            ->selectRaw(<<<SQL
                (select coalesce(json_agg(json_build_object('id', t.id, 'label', t.label, 'type', t.type) order by t.label, t.id), '[]'::json)
                   from session_exercise_tags st join tags t on t.id = st.tag_id
                  where st.session_exercise_id = se.id and {$visibleTag}) as tags
                SQL, [$readerId])
            ->selectSub($volume, 'volume_kg')
            ->selectRaw(self::SETS_SQL)
            ->get();
    }

    /**
     * Séries d'une ligne (alias se) : [{ id, order, type, reps, values: [{ metricId, value }] }], la valeur en texte
     * exact (« 40.000 »), sortie ensuite en nombre JSON.
     */
    public const SETS_SQL = <<<'SQL'
        (select coalesce(json_agg(json_build_object(
                    'id', s.id, 'order', s."order", 'type', s.type, 'reps', s.reps,
                    'values', (select coalesce(json_agg(json_build_object('metricId', v.metric_id, 'value', v.value::text) order by v.metric_id), '[]'::json)
                                 from set_values v where v.set_id = s.id))
                  order by s."order", s.id), '[]'::json)
           from sets s where s.session_exercise_id = se.id) as sets
        SQL;

    /** Colonnes communes à la liste et au détail : durée, volume total, libellés visibles, photo. */
    private static function common(Builder $sessions, string $readerId): Builder
    {
        $visibleTag = TagVisibility::sql('t');
        $volume = app(TrainingVolume::class)->countedValues()
            ->join('session_exercises as vse', 'vse.id', '=', 'sets.session_exercise_id')
            ->whereColumn('vse.workout_session_id', 'ws.id')
            ->selectRaw(TrainingVolume::SUM_SQL);

        return $sessions
            ->select(['ws.id', 'ws.name', 'ws.workout_id', 'ws.started_at', 'ws.ended_at'])
            ->selectRaw('extract(epoch from ws.ended_at - ws.started_at) as duration_seconds')
            ->selectSub($volume, 'volume_kg')
            ->selectRaw(<<<SQL
                (select coalesce(json_agg(json_build_object('id', t.id, 'label', t.label, 'type', t.type) order by t.label, t.id), '[]'::json)
                   from workout_session_tags wst join tags t on t.id = wst.tag_id
                  where wst.workout_session_id = ws.id and {$visibleTag}) as tags
                SQL, [$readerId])
            ->selectRaw('(select p.path from pictures p where p.workout_session_id = ws.id order by p.created_at desc, p.id desc limit 1) as photo_path');
    }
}
