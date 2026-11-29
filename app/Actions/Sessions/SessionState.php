<?php

namespace App\Actions\Sessions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * État enregistré d'une séance (libellés, lignes, séries, valeurs), relu avant une synchronisation pour n'écrire
 * que les différences. Tous les Id sont en minuscules.
 */
final class SessionState
{
    /**
     * @param  list<string>  $tagIds
     * @param  array<string, array{exerciseId: string, order: int, feedback: string|null, score: string|null, tagIds: list<string>}>  $lines
     * @param  array<string, array{lineId: string, order: int, type: string, reps: int|null, values: array<string, string>}>  $sets
     */
    private function __construct(
        public readonly array $tagIds,
        public readonly array $lines,
        public readonly array $sets,
    ) {}

    public static function empty(): self
    {
        return new self([], [], []);
    }

    /** Lecture en quatre requêtes (libellés, lignes et leurs libellés, séries, valeurs), quelle que soit la taille. */
    public static function load(string $sessionId): self
    {
        $tagIds = DB::table('workout_session_tags')->where('workout_session_id', $sessionId)->pluck('tag_id')->map(self::id(...))->all();

        $lines = [];
        $rows = DB::table('session_exercises as se')
            ->where('se.workout_session_id', $sessionId)
            ->select(['se.id', 'se.exercise_id', 'se.order', 'se.feedback', 'se.score'])
            ->selectRaw("(select coalesce(json_agg(t.tag_id), '[]'::json) from session_exercise_tags t where t.session_exercise_id = se.id) as tag_ids")
            ->get();
        foreach ($rows as $row) {
            $decoded = json_decode(is_string($row->tag_ids) ? $row->tag_ids : '[]', true);
            $lines[self::id($row->id)] = [
                'exerciseId' => self::id($row->exercise_id),
                'order' => is_numeric($row->order) ? (int) $row->order : 0,
                'feedback' => is_string($row->feedback) ? $row->feedback : null,
                'score' => is_scalar($row->score) ? (string) $row->score : null,
                'tagIds' => array_values(array_map(self::id(...), is_array($decoded) ? $decoded : [])),
            ];
        }

        $rows = $lines === [] ? collect() : DB::table('sets')->whereIn('session_exercise_id', array_keys($lines))->get(['id', 'session_exercise_id', 'order', 'type', 'reps']);
        /** @var array<string, array<string, string>> $values */
        $values = [];
        if ($rows->isNotEmpty()) {
            foreach (DB::table('set_values')->whereIn('set_id', $rows->pluck('id')->all())->get(['set_id', 'metric_id', 'value']) as $value) {
                $values[self::id($value->set_id)][self::id($value->metric_id)] = SessionRules::decimal((float) (is_numeric($value->value) ? $value->value : 0));
            }
        }

        $sets = [];
        foreach ($rows as $set) {
            $setId = self::id($set->id);
            $sets[$setId] = [
                'lineId' => self::id($set->session_exercise_id),
                'order' => is_numeric($set->order) ? (int) $set->order : 0,
                'type' => is_string($set->type) ? $set->type : 'Normal',
                'reps' => is_numeric($set->reps) ? (int) $set->reps : null,
                'values' => $values[$setId] ?? [],
            ];
        }

        return new self(array_values($tagIds), $lines, $sets);
    }

    /** @return list<string> exercices déjà présents dans la séance */
    public function exerciseIds(): array
    {
        return array_values(array_unique(array_column($this->lines, 'exerciseId')));
    }

    /**
     * La ligne workout_sessions enregistrée est-elle déjà celle demandée ? Dates comparées à l'instant près (un autre
     * décalage horaire n'est pas une différence).
     *
     * @param  array{workout_id: string|null, name: string, started_at: CarbonImmutable, ended_at: CarbonImmutable|null, feedback: string|null, score: null}  $wanted
     */
    public static function sameSessionRow(stdClass $stored, array $wanted): bool
    {
        $storedEnded = is_string($stored->ended_at) ? CarbonImmutable::parse($stored->ended_at) : null;

        return self::nullableId($stored->workout_id) === $wanted['workout_id']
            && $stored->name === $wanted['name']
            && is_string($stored->started_at) && CarbonImmutable::parse($stored->started_at)->equalTo($wanted['started_at'])
            && ($storedEnded === null ? $wanted['ended_at'] === null : $wanted['ended_at'] !== null && $storedEnded->equalTo($wanted['ended_at']))
            && $stored->feedback === $wanted['feedback']
            && $stored->score === null;
    }

    public static function id(mixed $value): string
    {
        return is_scalar($value) ? strtolower((string) $value) : '';
    }

    private static function nullableId(mixed $value): ?string
    {
        return $value === null ? null : self::id($value);
    }
}
