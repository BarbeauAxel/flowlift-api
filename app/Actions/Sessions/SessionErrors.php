<?php

namespace App\Actions\Sessions;

use App\Exceptions\BadRequestException;
use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;

/** Erreurs métier des séances (docs/spec/06-sessions.md), messages de la version C#. */
final class SessionErrors
{
    public static function notFound(): NotFoundException
    {
        return new NotFoundException('Séance introuvable.', 'session_not_found');
    }

    public static function idConflict(): ConflictException
    {
        return new ConflictException("Un identifiant d'exercice de séance ou de série est déjà utilisé ailleurs.", 'id_conflict');
    }

    public static function invalidWorkout(): BadRequestException
    {
        return new BadRequestException('Programme introuvable ou inaccessible.', 'invalid_workout');
    }

    /** @param  list<string>  $exerciseIds */
    public static function invalidExercises(array $exerciseIds): BadRequestException
    {
        return (new BadRequestException('Exercice introuvable, supprimé ou inaccessible.', 'invalid_exercises'))
            ->with('exerciseIds', $exerciseIds);
    }

    public static function invalidMetric(string $sessionExerciseId, string $metricId): BadRequestException
    {
        return (new BadRequestException('Cette métrique n\'est pas mesurée par cet exercice.', 'invalid_metric'))
            ->with('sessionExerciseId', $sessionExerciseId)
            ->with('metricId', $metricId);
    }

    public static function valueOutOfRange(string $key, int $min, int $max, string $sessionExerciseId, string $metricId): BadRequestException
    {
        return (new BadRequestException("Valeur hors bornes pour « {$key} » : de {$min} à {$max}.", 'value_out_of_range'))
            ->with('sessionExerciseId', $sessionExerciseId)
            ->with('metricId', $metricId);
    }
}
