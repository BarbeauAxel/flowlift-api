<?php

namespace App\Actions\Exercises;

use App\Models\Exercise;
use App\Support\Visibility\TagVisibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Projection SQL d'un exercice pour un lecteur, en UNE requête quel que soit le nombre de lignes : libellés
 * (seulement ceux qu'il voit, par libellé), métriques (par clé), chemin de l'image et « liké par moi » sont des
 * sous-requêtes de la même requête (pas de N+1). Le détail ajoute les photos (par date de création) et le pseudo
 * du créateur. Les lignes sont mises en forme par ExerciseResource.
 */
final class ExerciseProjection
{
    /**
     * @param  Builder<Exercise>  $exercises  exercices déjà filtrés (et triés)
     */
    public static function apply(Builder $exercises, string $readerId, bool $detail = false): QueryBuilder
    {
        $visibleTag = TagVisibility::sql('t');

        $query = $exercises->toBase()
            ->select([
                'exercises.id', 'exercises.label', 'exercises.difficulty', 'exercises.likes_count', 'exercises.is_global',
                'exercises.is_public', 'exercises.created_by_user_id',
            ])
            ->selectRaw(<<<SQL
                (select coalesce(json_agg(json_build_object('id', t.id, 'label', t.label, 'type', t.type) order by t.label, t.id), '[]'::json)
                   from exercise_tags et join tags t on t.id = et.tag_id
                  where et.exercise_id = exercises.id and {$visibleTag}) as tags
                SQL, [$readerId])
            ->selectRaw(<<<'SQL'
                (select coalesce(json_agg(json_build_object('id', m.id, 'key', m.key, 'label', m.label, 'unit', m.unit) order by m.key, m.id), '[]'::json)
                   from exercise_metrics em join metrics m on m.id = em.metric_id
                  where em.exercise_id = exercises.id) as metrics
                SQL)
            ->selectRaw('(select p.path from pictures p where p.id = exercises.image_picture_id) as image_path')
            ->selectRaw('exists(select 1 from exercise_likes l where l.exercise_id = exercises.id and l.user_id = ?) as liked_by_me', [$readerId]);

        if ($detail) {
            $query
                ->selectRaw(<<<'SQL'
                    (select coalesce(json_agg(json_build_object('id', p.id, 'path', p.path) order by p.created_at, p.id), '[]'::json)
                       from pictures p where p.exercise_id = exercises.id) as pictures
                    SQL)
                ->selectRaw('(select u.username from users u where u.id = exercises.created_by_user_id) as created_by_username');
        }

        return $query;
    }
}
