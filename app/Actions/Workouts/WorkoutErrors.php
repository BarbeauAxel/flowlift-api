<?php

namespace App\Actions\Workouts;

use App\Exceptions\BadRequestException;
use App\Exceptions\ConflictException;
use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;

/** Erreurs métier des programmes (docs/spec/05-workouts.md), messages de la version C#. */
final class WorkoutErrors
{
    public static function notFound(): NotFoundException
    {
        return new NotFoundException('Programme introuvable.', 'workout_not_found');
    }

    public static function forbidden(): ForbiddenException
    {
        return new ForbiddenException('Vous ne pouvez pas modifier ce programme.', 'workout_forbidden');
    }

    public static function globalForbidden(): ForbiddenException
    {
        return new ForbiddenException('Seul un administrateur peut ajouter un programme au catalogue officiel.', 'global_forbidden');
    }

    public static function globalMustBePublic(): BadRequestException
    {
        return new BadRequestException('Un programme du catalogue officiel reste public.', 'global_must_be_public');
    }

    public static function invalidLine(string $lineId): BadRequestException
    {
        return new BadRequestException("La ligne {$lineId} n'appartient pas à ce programme.", 'invalid_workout_line');
    }

    /** @param  list<string>  $exerciseIds */
    public static function invalidExercises(array $exerciseIds): BadRequestException
    {
        return (new BadRequestException('Exercice introuvable, supprimé ou inaccessible.', 'invalid_exercises'))
            ->with('exerciseIds', $exerciseIds);
    }

    /** @param  list<array{id: string, label: string}>  $exercises */
    public static function privateExercises(array $exercises): ConflictException
    {
        return (new ConflictException('Un programme public ne peut contenir que des exercices publics ou officiels.', 'workout_has_private_exercises'))
            ->with('exercises', $exercises);
    }

    /** @param  list<array{id: string, label: string}>  $exercises */
    public static function nonGlobalExercises(array $exercises): ConflictException
    {
        return (new ConflictException('Un programme officiel ne contient que des exercices du catalogue officiel.', 'workout_has_non_global_exercises'))
            ->with('exercises', $exercises);
    }

    public static function withoutExercises(): ConflictException
    {
        return new ConflictException('Tous les exercices de ce programme ont été supprimés : rien à copier.', 'workout_without_exercises');
    }
}
