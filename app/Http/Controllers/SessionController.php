<?php

namespace App\Http\Controllers;

use App\Actions\Sessions\SessionFiles;
use App\Actions\Sessions\SessionQueries;
use App\Actions\Sessions\SyncSession;
use App\Http\Requests\ImageUploadRequest;
use App\Http\Requests\Sessions\CalendarRequest;
use App\Http\Requests\Sessions\ListSessionsRequest;
use App\Http\Requests\Sessions\SyncSessionRequest;
use App\Http\Resources\SessionResource;
use App\Models\User;
use App\OpenApi\ApiOperation;
use App\OpenApi\Query;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Séances (groupe /sessions, tag « Sessions »), docs/spec/06-sessions.md. Une séance n'est visible que par son
 * propriétaire : celle d'un autre donne 404 session_not_found, en lecture comme en écriture.
 */
final class SessionController extends Controller
{
    public function __construct(private readonly SessionQueries $queries) {}

    /**
     * Mes séances (terminées par défaut), startedAt décroissant, avec leur volume.
     */
    #[ApiOperation(id: 'ListSessions', tag: 'Sessions', summary: 'Mes séances (status : ended par défaut, inProgress, all), startedAt décroissant.', query: Query::SESSION_LIST, responses: [200 => 'PagedResponseOfSessionListItem'])]
    public function index(ListSessionsRequest $request): JsonResponse
    {
        $page = $this->queries->list(self::user($request), $request->status(), $request->from(), $request->to(), $request->workoutId(), $request->page());
        $page['items'] = array_map(fn (mixed $row): array => SessionResource::item((object) $row), $page['items']);

        return response()->json($page);
    }

    /**
     * Jours du mois (dans mon fuseau) qui ont au moins une séance terminée.
     */
    #[ApiOperation(id: 'GetSessionCalendar', tag: 'Sessions', summary: 'Jours du mois (dates locales, mon fuseau) ayant au moins une séance terminée.', query: Query::CALENDAR, responses: [200 => 'CalendarDay'], arrayOf: true)]
    public function calendar(CalendarRequest $request): JsonResponse
    {
        [$year, $month] = $request->month();

        return response()->json($this->queries->calendar(self::user($request), $year, $month));
    }

    /**
     * Semaine en cours (lundi-dimanche, mon fuseau) et semaine précédente : séances, durée, volume.
     */
    #[ApiOperation(id: 'GetWeekSummary', tag: 'Sessions', summary: 'Semaine en cours (lundi-dimanche, mon fuseau) et semaine précédente.', responses: [200 => 'WeekSummaryResponse'])]
    public function weekSummary(Request $request): JsonResponse
    {
        return response()->json($this->queries->weekSummary(self::user($request)));
    }

    /**
     * Séance complète (exercices, séries, valeurs, volumes).
     */
    #[ApiOperation(id: 'GetSession', tag: 'Sessions', summary: 'Séance complète : exercices, séries, valeurs, libellés, photo, volumes.', responses: [200 => 'SessionDetailResponse'], errors: [404 => ['session_not_found']])]
    public function show(Request $request, string $id): JsonResponse
    {
        return $this->detail(self::user($request), $id);
    }

    /**
     * Synchronise la séance saisie hors ligne : la crée (201) ou la remplace entièrement (200), en n'écrivant que
     * les différences.
     */
    #[ApiOperation(id: 'SyncSession', tag: 'Sessions', summary: 'Crée (201) ou remplace entièrement (200) une séance saisie hors ligne. Idempotent.', body: 'SyncSessionRequest', responses: [200 => 'SessionDetailResponse', 201 => 'SessionDetailResponse'], errors: [400 => ['invalid_exercises', 'invalid_metric', 'invalid_tags', 'invalid_workout', 'value_out_of_range'], 404 => ['session_not_found'], 409 => ['id_conflict']], headers: [201 => ['Location' => 'URL de la ressource créée.']])]
    public function sync(SyncSessionRequest $request, SyncSession $action, string $id): JsonResponse
    {
        $user = self::user($request);
        $id = strtolower($id);
        $created = $action->handle($user, $id, $request->syncData());
        $response = $this->detail($user, $id, $created ? 201 : 200);

        return $created ? $response->header('Location', "/sessions/{$id}") : $response;
    }

    /**
     * Supprime définitivement la séance (exercices, séries, valeurs et photo).
     */
    #[ApiOperation(id: 'DeleteSession', tag: 'Sessions', summary: 'Suppression définitive de la séance et de sa photo.', responses: [204 => null], errors: [404 => ['session_not_found']])]
    public function destroy(Request $request, SessionFiles $files, string $id): Response
    {
        $files->delete(self::user($request), $id);

        return response()->noContent();
    }

    /**
     * Photo de fin de séance (multipart, champ « file », JPEG/PNG/WebP, 5 Mo ; WebP 1024 px sans métadonnées).
     */
    #[ApiOperation(id: 'SetSessionPhoto', tag: 'Sessions', summary: 'Photo de fin de séance (multipart, champ « file », 5 Mo ; WebP 1024 px sans métadonnées). La séance doit être synchronisée avant.', body: 'ImageUploadRequest', bodyType: ApiOperation::MULTIPART, responses: [200 => 'SessionPhotoResponse'], errors: [400 => ['unsupported_image_type'], 404 => ['session_not_found'], 413 => ['file_too_large']])]
    public function setPhoto(ImageUploadRequest $request, SessionFiles $files, string $id): JsonResponse
    {
        return response()->json(['photoUrl' => $files->setPhoto(self::user($request), $id, $request->upload())]);
    }

    /**
     * Supprime la photo de la séance.
     */
    #[ApiOperation(id: 'DeleteSessionPhoto', tag: 'Sessions', summary: 'Supprime la photo de la séance (204 aussi sans photo).', responses: [204 => null], errors: [404 => ['session_not_found']])]
    public function deletePhoto(Request $request, SessionFiles $files, string $id): Response
    {
        $files->deletePhoto(self::user($request), $id);

        return response()->noContent();
    }

    /**
     * Séries de ma dernière séance terminée contenant cet exercice (204 si jamais fait), pour pré-remplir.
     */
    #[ApiOperation(id: 'GetExerciseLastPerformance', tag: 'Exercises', summary: 'Séries de ma dernière séance terminée avec cet exercice (pré-remplissage) ; 204 si jamais fait.', responses: [200 => 'LastPerformanceResponse', 204 => null])]
    public function lastPerformance(Request $request, string $id): JsonResponse|Response
    {
        $last = $this->queries->lastPerformance(self::user($request), strtolower($id));

        return $last === null
            ? response()->noContent()
            : response()->json(SessionResource::lastPerformance($last['session'], $last['lines']));
    }

    private function detail(User $user, string $id, int $status = 200): JsonResponse
    {
        $detail = $this->queries->get($user, $id);

        return response()->json(SessionResource::detail($detail['row'], $detail['lines']), $status);
    }

    private static function user(Request $request): User
    {
        $user = $request->user();

        return $user instanceof User ? $user : throw new \LogicException('Route authentifiée sans utilisateur.');
    }
}
