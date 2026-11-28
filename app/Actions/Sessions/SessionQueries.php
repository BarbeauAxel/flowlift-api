<?php

namespace App\Actions\Sessions;

use App\Enums\SessionStatus;
use App\Http\Resources\SessionResource;
use App\Models\User;
use App\Services\Time\UserClock;
use App\Services\TrainingVolume;
use App\Support\Pagination\PageRequest;
use App\Support\Pagination\Paginator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Lectures de MES séances (SessionService en C#) : une séance n'est jamais visible que par son propriétaire. Les
 * exercices et programmes supprimés depuis restent chargés : c'est l'historique.
 */
final class SessionQueries
{
    public function __construct(private readonly UserClock $clock) {}

    /**
     * GET /sessions : startedAt décroissant puis Id décroissant, en deux requêtes SQL (total + page).
     *
     * @return array{items: list<mixed>, page: int, pageSize: int, totalCount: int} lignes de SessionProjection::list
     */
    public function list(User $user, SessionStatus $status, ?CarbonImmutable $from, ?CarbonImmutable $to, ?string $workoutId, PageRequest $page): array
    {
        $sessions = SessionProjection::mine($user->id);
        match ($status) {
            SessionStatus::Ended => $sessions->whereNotNull('ws.ended_at'),
            SessionStatus::InProgress => $sessions->whereNull('ws.ended_at'),
            SessionStatus::All => null,
        };
        if ($from !== null) {
            $sessions->where('ws.started_at', '>=', $from->utc());
        }
        if ($to !== null) {
            $sessions->where('ws.started_at', '<=', $to->utc());
        }
        if ($workoutId !== null) {
            $sessions->where('ws.workout_id', $workoutId);
        }

        $sessions->orderByDesc('ws.started_at')->orderByDesc('ws.id');

        return Paginator::paginate(SessionProjection::list($sessions, $user->id), $page);
    }

    /**
     * GET /sessions/{id} : la séance complète en deux requêtes SQL ; séance d'un autre ou inexistante → 404.
     *
     * @return array{row: stdClass, lines: Collection<int, stdClass>}
     */
    public function get(User $user, string $id): array
    {
        $row = SessionProjection::detail($user->id, $id) ?? throw SessionErrors::notFound();

        return ['row' => $row, 'lines' => SessionProjection::lines($id, $user->id)];
    }

    /**
     * GET /sessions/calendar : jours du mois (dans MON fuseau) qui ont au moins une séance terminée, une séance étant
     * rattachée au jour local de son début ; séances du jour par startedAt.
     *
     * @return list<array{date: string, sessions: list<array{id: string, name: string}>}>
     */
    public function calendar(User $user, int $year, int $month): array
    {
        $calendar = $this->clock->calendar($user);
        $first = CarbonImmutable::create($year, $month, 1, 0, 0, 0, $calendar->timeZone) ?? throw new \LogicException('Mois validé invalide.');
        [$start, $end] = $calendar->range($first, $first->endOfMonth());

        $days = [];
        foreach (SessionProjection::mine($user->id)
            ->whereNotNull('ws.ended_at')
            ->where('ws.started_at', '>=', $start)
            ->where('ws.started_at', '<', $end)
            ->orderBy('ws.started_at')
            ->orderBy('ws.id')
            ->get(['ws.id', 'ws.name', 'ws.started_at']) as $session) {
            $date = $calendar->toLocalDate(CarbonImmutable::parse(is_string($session->started_at) ? $session->started_at : 'now'))->format('Y-m-d');
            $days[$date][] = ['id' => is_string($session->id) ? $session->id : '', 'name' => is_string($session->name) ? $session->name : ''];
        }

        return array_map(fn (string $date, array $sessions): array => ['date' => $date, 'sessions' => $sessions], array_keys($days), array_values($days));
    }

    /**
     * GET /sessions/week-summary : semaine en cours (lundi-dimanche, MON fuseau, autour d'aujourd'hui) et semaine
     * précédente : séances terminées dont le début tombe dans la semaine, durée et volume. Une requête SQL.
     *
     * @return array<string, mixed>
     */
    public function weekSummary(User $user): array
    {
        $calendar = $this->clock->calendar($user);
        $monday = $calendar->weekStart($calendar->today());
        $current = $calendar->weekRange($monday);
        $previous = $calendar->weekRange($monday->subDays(7));

        $totals = DB::query()->selectRaw('1');
        foreach (['current' => $current, 'previous' => $previous] as $name => [$start, $end]) {
            $sessions = fn () => DB::table('workout_sessions as ws')->where('ws.user_id', $user->id)->whereNotNull('ws.ended_at')
                ->where('ws.started_at', '>=', $start)->where('ws.started_at', '<', $end);
            $volume = app(TrainingVolume::class)->countedValues()
                ->join('session_exercises as vse', 'vse.id', '=', 'sets.session_exercise_id')
                ->join('workout_sessions as vws', 'vws.id', '=', 'vse.workout_session_id')
                ->where('vws.user_id', $user->id)->whereNotNull('vws.ended_at')
                ->where('vws.started_at', '>=', $start)->where('vws.started_at', '<', $end)
                ->selectRaw(TrainingVolume::SUM_SQL);
            $totals->selectSub($sessions()->selectRaw('count(*)'), "{$name}_count")
                ->selectSub($sessions()->selectRaw('coalesce(sum(extract(epoch from ws.ended_at - ws.started_at)), 0)'), "{$name}_seconds")
                ->selectSub($volume, "{$name}_volume");
        }

        /** @var stdClass $row */
        $row = $totals->first();
        $week = fn (string $name): array => [
            'sessionsCount' => is_numeric($row->{"{$name}_count"}) ? (int) $row->{"{$name}_count"} : 0,
            'volumeKg' => SessionResource::number($row->{"{$name}_volume"}),
            'durationSeconds' => SessionResource::seconds($row->{"{$name}_seconds"}) ?? 0,
        ];
        $now = $week('current');

        return [
            'weekStart' => $monday->format('Y-m-d'),
            'sessionsCount' => $now['sessionsCount'],
            'weeklyGoal' => $user->weekly_goal,
            'volumeKg' => $now['volumeKg'],
            'durationSeconds' => $now['durationSeconds'],
            'previousWeek' => $week('previous'),
        ];
    }

    /**
     * GET /exercises/{id}/last-performance : ma dernière séance TERMINÉE (startedAt puis Id) qui contient
     * l'exercice, avec les lignes de cet exercice (par ordre) et leurs séries. Pas de contrôle de visibilité : c'est
     * mon historique. Null si je ne l'ai jamais fait.
     *
     * @return array{session: stdClass, lines: Collection<int, stdClass>}|null
     */
    public function lastPerformance(User $user, string $exerciseId): ?array
    {
        /** @var stdClass|null $session */
        $session = SessionProjection::mine($user->id)
            ->whereNotNull('ws.ended_at')
            ->whereExists(fn ($query) => $query->selectRaw('1')->from('session_exercises as se')
                ->whereColumn('se.workout_session_id', 'ws.id')->where('se.exercise_id', $exerciseId))
            ->orderByDesc('ws.started_at')
            ->orderByDesc('ws.id')
            ->first(['ws.id', 'ws.started_at']);
        if ($session === null) {
            return null;
        }

        $lines = DB::table('session_exercises as se')
            ->where('se.workout_session_id', $session->id)
            ->where('se.exercise_id', $exerciseId)
            ->orderBy('se.order')
            ->orderBy('se.id')
            ->selectRaw(SessionProjection::SETS_SQL)
            ->get();

        return ['session' => $session, 'lines' => $lines];
    }
}
