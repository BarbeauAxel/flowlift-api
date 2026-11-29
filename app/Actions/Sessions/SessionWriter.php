<?php

namespace App\Actions\Sessions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Écrit les DIFFÉRENCES entre l'état enregistré d'une séance et l'état demandé : libellés, lignes (mises à jour en
 * place, créées, supprimées), séries (y compris déplacées vers une autre ligne de la séance) et valeurs (par
 * métrique). Rien n'est écrit pour ce qui est déjà à jour ; $changed dit si quelque chose l'a été.
 *
 * @phpstan-import-type SyncLine from SyncSession
 */
final class SessionWriter
{
    public bool $changed = false;

    public bool $touchedSession = false;

    public function __construct(private readonly CarbonImmutable $now) {}

    /**
     * @param  list<string>  $tagIds
     * @param  list<SyncLine>  $lines
     */
    public function apply(string $sessionId, SessionState $state, array $tagIds, array $lines): void
    {
        $this->syncTags('workout_session_tags', 'workout_session_id', $sessionId, $state->tagIds, $tagIds);

        foreach ($lines as $index => $line) {
            $wanted = [
                'exercise_id' => $line['exerciseId'],
                'order' => $index + 1,
                'feedback' => SessionRules::text($line['feedback']),
                'score' => null,
            ];
            $stored = $state->lines[$line['id']] ?? null;
            if ($stored === null) {
                DB::table('session_exercises')->insert(['id' => $line['id'], 'workout_session_id' => $sessionId, ...$wanted, 'created_at' => $this->now, 'updated_at' => $this->now]);
                $this->changed = true;
            } elseif ($stored['exerciseId'] !== $wanted['exercise_id'] || $stored['order'] !== $wanted['order']
                || $stored['feedback'] !== $wanted['feedback'] || $stored['score'] !== null) {
                DB::table('session_exercises')->where('id', $line['id'])->update([...$wanted, 'updated_at' => $this->now]);
                $this->changed = true;
            }

            $this->syncTags('session_exercise_tags', 'session_exercise_id', $line['id'], $stored['tagIds'] ?? [], $line['tagIds']);

            foreach ($line['sets'] as $setIndex => $set) {
                $wantedSet = ['session_exercise_id' => $line['id'], 'order' => $setIndex + 1, 'type' => $set['type']->value, 'reps' => $set['reps']];
                $storedSet = $state->sets[$set['id']] ?? null;
                if ($storedSet === null) {
                    DB::table('sets')->insert(['id' => $set['id'], ...$wantedSet, 'created_at' => $this->now, 'updated_at' => $this->now]);
                    $this->changed = true;
                } elseif ($storedSet['lineId'] !== $line['id'] || $storedSet['order'] !== $wantedSet['order']
                    || $storedSet['type'] !== $wantedSet['type'] || $storedSet['reps'] !== $wantedSet['reps']) {
                    // Mise à jour en place, y compris une série déplacée vers une autre ligne de la séance.
                    DB::table('sets')->where('id', $set['id'])->update([...$wantedSet, 'updated_at' => $this->now]);
                    $this->changed = true;
                }

                $this->syncValues($set['id'], $storedSet['values'] ?? [], $set['values']);
            }
        }

        // Suppressions, une fois tous les déplacements faits : séries absentes, puis lignes absentes.
        $keptSets = array_column(array_merge([], ...array_column($lines, 'sets')), 'id');
        $removedSets = array_values(array_diff(array_keys($state->sets), $keptSets));
        if ($removedSets !== []) {
            DB::table('sets')->whereIn('id', $removedSets)->delete();
            $this->changed = true;
        }

        $removedLines = array_values(array_diff(array_keys($state->lines), array_column($lines, 'id')));
        if ($removedLines !== []) {
            DB::table('session_exercises')->whereIn('id', $removedLines)->delete();
            $this->changed = true;
        }
    }

    /**
     * Valeurs d'une série, par métrique : ajout, modification (80.000 et 80 sont égaux), suppression.
     *
     * @param  array<string, string>  $stored
     * @param  list<array{metricId: string, value: string}>  $wanted
     */
    private function syncValues(string $setId, array $stored, array $wanted): void
    {
        $byMetric = array_column($wanted, 'value', 'metricId');
        $removed = array_values(array_diff(array_keys($stored), array_keys($byMetric)));
        if ($removed !== []) {
            DB::table('set_values')->where('set_id', $setId)->whereIn('metric_id', $removed)->delete();
            $this->changed = true;
        }

        foreach ($byMetric as $metricId => $value) {
            $metricId = (string) $metricId;
            if (! array_key_exists($metricId, $stored)) {
                DB::table('set_values')->insert(['set_id' => $setId, 'metric_id' => $metricId, 'value' => $value]);
                $this->changed = true;
            } elseif ($stored[$metricId] !== $value) {
                DB::table('set_values')->where('set_id', $setId)->where('metric_id', $metricId)->update(['value' => $value]);
                $this->changed = true;
            }
        }
    }

    /**
     * @param  list<string>  $stored
     * @param  list<string>  $wanted
     */
    private function syncTags(string $table, string $key, string $ownerId, array $stored, array $wanted): void
    {
        $wanted = array_values(array_unique($wanted));
        $removed = array_values(array_diff($stored, $wanted));
        $added = array_values(array_diff($wanted, $stored));
        if ($removed !== []) {
            DB::table($table)->where($key, $ownerId)->whereIn('tag_id', $removed)->delete();
            $this->changed = true;
        }

        if ($added !== []) {
            DB::table($table)->insert(array_map(fn (string $tagId): array => [$key => $ownerId, 'tag_id' => $tagId], $added));
            $this->changed = true;
        }
    }
}
