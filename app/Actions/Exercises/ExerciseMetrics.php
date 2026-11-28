<?php

namespace App\Actions\Exercises;

use App\Models\Metric;
use Illuminate\Support\Facades\DB;

/** Métriques d'un exercice : existence (400 invalid_metrics) et usage dans des séries (409 metric_in_use). */
final class ExerciseMetrics
{
    /**
     * @param  list<string>  $ids
     * @return list<string> Id distincts
     */
    public static function resolve(array $ids): array
    {
        $distinct = array_values(array_unique(array_map('strtolower', $ids)));
        if ($distinct !== [] && Metric::query()->whereIn('id', $distinct)->count() !== count($distinct)) {
            throw ExerciseErrors::invalidMetrics();
        }

        return $distinct;
    }

    /**
     * Une de ces métriques est-elle renseignée (SetValue) dans une série de cet exercice, quelle que soit la séance ?
     *
     * @param  list<string>  $metricIds
     */
    public static function usedInSets(string $exerciseId, array $metricIds): bool
    {
        return $metricIds !== [] && DB::table('set_values as v')
            ->join('sets as s', 's.id', '=', 'v.set_id')
            ->join('session_exercises as se', 'se.id', '=', 's.session_exercise_id')
            ->where('se.exercise_id', $exerciseId)
            ->whereIn('v.metric_id', $metricIds)
            ->exists();
    }
}
