<?php

namespace App\Actions\Workouts;

use App\Models\Workout;
use Illuminate\Support\Collection;
use stdClass;

/**
 * GET /workouts/{id} : détail d'un programme visible en trois requêtes SQL quel que soit le nombre d'exercices
 * (programme, lignes, dernière séance) ; invisible → 404 workout_not_found.
 */
final class GetWorkout
{
    /** @return array{row: object, lines: Collection<int, stdClass>, lastSession: ?object} */
    public function handle(string $readerId, string $id): array
    {
        $row = WorkoutProjection::apply(Workout::query()->visibleTo($readerId)->whereKey($id), $readerId)->first()
            ?? throw WorkoutErrors::notFound();

        return [
            'row' => $row,
            'lines' => WorkoutProjection::lines($id, $readerId),
            'lastSession' => WorkoutProjection::lastSession($id, $readerId),
        ];
    }

    /** Ligne de liste d'un programme (WorkoutResponse), pour /workouts/next. */
    public function row(string $readerId, string $id): object
    {
        return WorkoutProjection::apply(Workout::query()->visibleTo($readerId)->whereKey($id), $readerId)->first()
            ?? throw WorkoutErrors::notFound();
    }
}
