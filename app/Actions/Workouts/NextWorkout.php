<?php

namespace App\Actions\Workouts;

use App\Models\User;
use App\Models\Workout;
use App\Models\WorkoutSession;
use App\Services\Time\UserClock;

/**
 * GET /workouts/next : mon prochain programme prévu, « aujourd'hui » étant calculé dans MON fuseau. Pour
 * aujourd'hui + n jours (n de 0 à 7, le même jour de la semaine suivante compris), le premier de mes programmes
 * (non supprimés) dont scheduledDay est ce jour ; à jour égal, le plus ancien (createdAt, puis Id). Un programme
 * dont une de mes séances terminées a fini aujourd'hui (heure locale) est ignoré pour aujourd'hui seulement.
 */
final class NextWorkout
{
    public function __construct(private readonly UserClock $clock) {}

    /** Id du prochain programme, ou null si aucun n'est prévu. */
    public function handle(User $user): ?string
    {
        $scheduled = Workout::query()
            ->where('created_by_user_id', $user->id)
            ->whereNotNull('scheduled_day')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['id', 'scheduled_day']);
        if ($scheduled->isEmpty()) {
            return null;
        }

        $calendar = $this->clock->calendar($user);
        $today = $calendar->today();
        [$dayStart, $dayEnd] = $calendar->range($today, $today);
        /** @var list<string> $doneToday */
        $doneToday = WorkoutSession::query()
            ->where('user_id', $user->id)
            ->whereNotNull('workout_id')
            ->where('ended_at', '>=', $dayStart)
            ->where('ended_at', '<', $dayEnd)
            ->distinct()
            ->pluck('workout_id')
            ->all();

        for ($offset = 0; $offset <= 7; $offset++) {
            $day = $today->addDays($offset)->format('l'); // Monday … Sunday, comme DayOfWeek
            $next = $scheduled->first(fn (Workout $workout): bool => $workout->scheduled_day?->value === $day
                && ! ($offset === 0 && in_array($workout->id, $doneToday, true)));
            if ($next !== null) {
                return $next->id;
            }
        }

        return null;
    }
}
