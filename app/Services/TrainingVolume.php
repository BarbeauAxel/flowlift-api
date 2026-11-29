<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * LE calcul du volume soulevé (TrainingVolume en C#, docs/spec/06-sessions.md, Volume) :
 * Σ reps × valeur des séries qui ont une valeur pour la métrique « weight » ; séries d'échauffement (Warmup) et
 * séries sans répétitions exclues, séries Drop et Failure comptées.
 * Utilisé par /me/stats, puis par les programmes et les séances : toujours DANS la requête SQL (rien en mémoire).
 *
 *   $volume->countedValues()->join(...)->where(...)->selectRaw(TrainingVolume::SUM_SQL)
 */
final class TrainingVolume
{
    /** Clé de la métrique de poids (seed), en kg. */
    public const WEIGHT_METRIC_KEY = 'weight';

    /** Contribution d'une valeur comptée : reps × kg. */
    public const KILOGRAMS_SQL = 'sets.reps * set_values.value';

    /**
     * Valeurs de série qui comptent dans le volume (set_values joint à sets et metrics), à compléter par le
     * périmètre (séances, utilisateur…) puis à agréger avec SUM_SQL.
     */
    public function countedValues(): Builder
    {
        return DB::table('set_values')
            ->join('sets', 'sets.id', '=', 'set_values.set_id')
            ->join('metrics', 'metrics.id', '=', 'set_values.metric_id')
            ->where('metrics.key', self::WEIGHT_METRIC_KEY)
            ->where('sets.type', '<>', 'Warmup')
            ->whereNotNull('sets.reps');
    }

    /** Somme des volumes (Σ KILOGRAMS_SQL), 0 sur un ensemble vide. */
    public const SUM_SQL = 'coalesce(sum(sets.reps * set_values.value), 0)';
}
