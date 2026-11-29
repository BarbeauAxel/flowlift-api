<?php

namespace App\Actions\Me;

use App\Models\User;
use App\Services\TrainingVolume;
use Illuminate\Support\Facades\DB;

/**
 * GET /me/stats : totaux sur mes séances TERMINÉES (ended_at non nul), en UNE seule requête SQL agrégée
 * (sous-requêtes), sans rien charger en mémoire. Volume : TrainingVolume.
 */
final class GetStats
{
    public function __construct(private readonly TrainingVolume $volume) {}

    /** @return array{sessionsCount: int, totalDurationSeconds: int, totalVolumeKg: string} */
    public function handle(User $user): array
    {
        $finished = fn () => DB::table('workout_sessions')->where('user_id', $user->id)->whereNotNull('ended_at');

        $volume = $this->volume->countedValues()
            ->join('session_exercises', 'session_exercises.id', '=', 'sets.session_exercise_id')
            ->join('workout_sessions', 'workout_sessions.id', '=', 'session_exercises.workout_session_id')
            ->where('workout_sessions.user_id', $user->id)
            ->whereNotNull('workout_sessions.ended_at')
            ->selectRaw(TrainingVolume::SUM_SQL);

        $row = DB::table('users')
            ->where('id', $user->id)
            ->selectSub($finished()->selectRaw('count(*)'), 'sessions_count')
            ->selectSub($finished()->selectRaw('coalesce(round(sum(extract(epoch from ended_at - started_at))), 0)'), 'total_duration_seconds')
            ->selectSub($volume, 'total_volume_kg')
            ->first() ?? throw CurrentAccount::notFound();

        return [
            'sessionsCount' => (int) $row->sessions_count,
            'totalDurationSeconds' => (int) $row->total_duration_seconds,
            'totalVolumeKg' => (string) $row->total_volume_kg,
        ];
    }
}
