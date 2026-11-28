<?php

namespace App\Actions\Exercises;

use App\Exceptions\BadRequestException;
use App\Exceptions\ConflictException;
use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;

/** Erreurs métier des exercices (docs/spec/03-exercises.md), messages de la version C#. */
final class ExerciseErrors
{
    public static function notFound(): NotFoundException
    {
        return new NotFoundException('Exercice introuvable.', 'exercise_not_found');
    }

    public static function forbidden(): ForbiddenException
    {
        return new ForbiddenException('Vous ne pouvez pas modifier cet exercice.', 'exercise_forbidden');
    }

    public static function globalForbidden(): ForbiddenException
    {
        return new ForbiddenException('Seul un administrateur peut ajouter un exercice au catalogue officiel.', 'global_forbidden');
    }

    public static function globalMustBePublic(): BadRequestException
    {
        return new BadRequestException('Un exercice du catalogue officiel reste public.', 'global_must_be_public');
    }

    public static function usedByOthers(): ConflictException
    {
        return new ConflictException(
            'Cet exercice est utilisé dans les programmes ou les séances d\'autres utilisateurs : il ne peut plus redevenir privé (sa suppression reste possible).',
            'exercise_used_by_others',
        );
    }

    public static function invalidMetrics(): BadRequestException
    {
        return new BadRequestException('Métrique inconnue.', 'invalid_metrics');
    }

    public static function metricInUse(): ConflictException
    {
        return new ConflictException('Cette métrique est déjà renseignée dans des séries : elle ne peut pas être retirée.', 'metric_in_use');
    }
}
