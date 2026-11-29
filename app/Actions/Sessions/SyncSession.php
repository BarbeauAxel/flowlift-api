<?php

namespace App\Actions\Sessions;

use App\Enums\SetType;
use App\Models\Exercise;
use App\Models\User;
use App\Models\Workout;
use App\Support\Visibility\TagVisibility;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * PUT /sessions/{id} : crée ou remplace ENTIÈREMENT une séance saisie hors ligne (l'appli génère tous les Id), dans
 * une seule transaction (SessionSyncService en C#).
 *
 * Idempotence stricte : l'état demandé est comparé à l'état enregistré et seules les différences sont écrites ;
 * renvoyer le même corps n'écrit rien (aucun INSERT, UPDATE ni DELETE, updated_at inchangé partout). Les lignes et
 * séries gardent leur Id ; les absentes sont supprimées, les nouvelles créées ; une série peut changer d'exercice.
 *
 * Concurrence : un verrou consultatif PostgreSQL par Id de séance sérialise deux envois simultanés de la même
 * séance (le téléphone qui renvoie sa file d'attente) : le premier crée, le second voit la séance créée et obtient
 * le même résultat (200), sans doublon ni 500.
 *
 * @phpstan-type SyncValue array{metricId: string, value: string}
 * @phpstan-type SyncSet array{id: string, type: SetType, reps: int|null, values: list<SyncValue>}
 * @phpstan-type SyncLine array{id: string, exerciseId: string, feedback: string|null, tagIds: list<string>, sets: list<SyncSet>}
 * @phpstan-type SyncData array{workoutId: string|null, name: string|null, startedAt: CarbonImmutable, endedAt: CarbonImmutable|null, feedback: string|null, tagIds: list<string>, exercises: list<SyncLine>}
 */
final class SyncSession
{
    /**
     * @param  SyncData  $data  corps validé, Id en minuscules, textes non normalisés
     * @return bool vrai si la séance a été créée (201), faux si elle a été remplacée (200)
     */
    public function handle(User $user, string $id, array $data): bool
    {
        try {
            return DB::transaction(fn (): bool => $this->sync($user, $id, $data));
        } catch (UniqueConstraintViolationException) {
            throw SessionErrors::idConflict(); // Id de ligne ou de série pris en même temps par une autre séance
        }
    }

    /** @param  SyncData  $data */
    private function sync(User $user, string $id, array $data): bool
    {
        DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', [$id]);

        $session = DB::table('workout_sessions')->where('id', $id)->first();
        if ($session !== null && $session->user_id !== $user->id) {
            throw SessionErrors::notFound(); // la séance d'un autre n'existe pas pour moi
        }

        $lines = $data['exercises'];
        $existing = $session === null ? null : SessionState::load($id);
        $this->ensureIdsAreFree($id, $lines);
        $workoutName = $this->resolveWorkout($user, $session === null ? null : self::nullableString($session->workout_id), $data['workoutId']);
        $metrics = $this->resolveExercises($user, $existing, $lines);
        self::validateValues($lines, $metrics);
        TagVisibility::resolve($user->id, [...$data['tagIds'], ...array_merge([], ...array_column($lines, 'tagIds'))], globalOnly: false);

        $now = now()->utc();
        $name = SessionRules::text($data['name']) ?? $workoutName ?? SessionRules::FREE_SESSION_NAME;
        $row = [
            'workout_id' => $data['workoutId'],
            'name' => $name,
            'started_at' => $data['startedAt']->utc(),
            'ended_at' => $data['endedAt']?->utc(),
            'feedback' => SessionRules::text($data['feedback']),
            'score' => null, // formule à venir : jamais fournie par l'appli
        ];

        $writer = new SessionWriter($now);
        if ($session === null) {
            DB::table('workout_sessions')->insert(['id' => $id, 'user_id' => $user->id, ...$row, 'created_at' => $now, 'updated_at' => $now]);
            $existing = SessionState::empty();
        } elseif (! SessionState::sameSessionRow($session, $row)) {
            DB::table('workout_sessions')->where('id', $id)->update([...$row, 'updated_at' => $now]);
            $writer->touchedSession = true;
        }

        $writer->apply($id, $existing ?? SessionState::empty(), $data['tagIds'], $lines);

        if ($session !== null && $writer->changed && ! $writer->touchedSession) {
            // Les seules lignes enfants ne le changeraient pas : la séance est bien modifiée.
            DB::table('workout_sessions')->where('id', $id)->update(['updated_at' => $now]);
        }

        return $session === null;
    }

    /**
     * Un Id d'exercice de séance ou de série déjà utilisé par une AUTRE séance (de n'importe qui) → 409.
     *
     * @param  list<SyncLine>  $lines
     */
    private function ensureIdsAreFree(string $sessionId, array $lines): void
    {
        if ($lines === []) {
            return;
        }

        $lineIds = array_column($lines, 'id');
        $setIds = array_column(array_merge([], ...array_column($lines, 'sets')), 'id');
        $taken = DB::table('session_exercises')->whereIn('id', $lineIds)->where('workout_session_id', '<>', $sessionId)->exists()
            || ($setIds !== [] && DB::table('sets')
                ->join('session_exercises', 'session_exercises.id', '=', 'sets.session_exercise_id')
                ->whereIn('sets.id', $setIds)
                ->where('session_exercises.workout_session_id', '<>', $sessionId)
                ->exists());

        if ($taken) {
            throw SessionErrors::idConflict();
        }
    }

    /** Nom du programme : visible par moi et non supprimé, sauf s'il était déjà celui de la séance (même supprimé). */
    private function resolveWorkout(User $user, ?string $currentWorkoutId, ?string $workoutId): ?string
    {
        if ($workoutId === null) {
            return null;
        }

        $workout = $currentWorkoutId !== null && strtolower($currentWorkoutId) === $workoutId
            ? Workout::withTrashed()->find($workoutId, ['id', 'name'])
            : Workout::query()->visibleTo($user->id)->find($workoutId, ['id', 'name']);

        if (! $workout instanceof Workout) {
            throw SessionErrors::invalidWorkout();
        }

        return $workout->name;
    }

    /**
     * Exercices NOUVEAUX dans la séance : visibles et non supprimés ; ceux qui y étaient déjà restent acceptés, même
     * supprimés ou devenus invisibles (corriger une vieille séance). Renvoie les métriques (Id → clé) de chacun.
     *
     * @param  list<SyncLine>  $lines
     * @return array<string, array<string, string>>
     */
    private function resolveExercises(User $user, ?SessionState $existing, array $lines): array
    {
        $all = array_values(array_unique(array_column($lines, 'exerciseId')));
        if ($all === []) {
            return [];
        }

        $already = $existing?->exerciseIds() ?? [];
        $added = array_values(array_diff($all, $already));
        if ($added !== []) {
            $addable = Exercise::query()->visibleTo($user->id)->whereIn('id', $added)->pluck('id')->map(fn (mixed $id): string => strtolower((string) (is_scalar($id) ? $id : '')))->all();
            $missing = array_values(array_diff($added, $addable));
            if ($missing !== []) {
                throw SessionErrors::invalidExercises($missing);
            }
        }

        $metrics = array_fill_keys($all, []);
        foreach (DB::table('exercise_metrics')->join('metrics', 'metrics.id', '=', 'exercise_metrics.metric_id')
            ->whereIn('exercise_metrics.exercise_id', $all)->get(['exercise_metrics.exercise_id', 'metrics.id', 'metrics.key']) as $metric) {
            $metrics[self::string($metric->exercise_id)][self::string($metric->id)] = is_scalar($metric->key) ? (string) $metric->key : '';
        }

        return $metrics;
    }

    /**
     * Chaque valeur porte une métrique de l'exercice de sa ligne (400 invalid_metric), dans ses bornes
     * (400 value_out_of_range).
     *
     * @param  list<SyncLine>  $lines
     * @param  array<string, array<string, string>>  $metrics
     */
    private static function validateValues(array $lines, array $metrics): void
    {
        foreach ($lines as $line) {
            foreach ($line['sets'] as $set) {
                foreach ($set['values'] as $value) {
                    $key = $metrics[$line['exerciseId']][$value['metricId']] ?? null;
                    if ($key === null) {
                        throw SessionErrors::invalidMetric($line['id'], $value['metricId']);
                    }

                    [$min, $max] = SessionRules::bounds($key);
                    if ((float) $value['value'] < $min || (float) $value['value'] > $max) {
                        throw SessionErrors::valueOutOfRange($key, $min, $max, $line['id'], $value['metricId']);
                    }
                }
            }
        }
    }

    private static function string(mixed $value): string
    {
        return is_scalar($value) ? strtolower((string) $value) : '';
    }

    private static function nullableString(mixed $value): ?string
    {
        return is_scalar($value) ? (string) $value : null;
    }
}
