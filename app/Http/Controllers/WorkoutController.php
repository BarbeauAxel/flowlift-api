<?php

namespace App\Http\Controllers;

use App\Actions\Workouts\GetWorkout;
use App\Actions\Workouts\ListWorkouts;
use App\Actions\Workouts\NextWorkout;
use App\Actions\Workouts\SaveWorkout;
use App\Actions\Workouts\WorkoutActions;
use App\Http\Requests\Workouts\ListWorkoutsRequest;
use App\Http\Requests\Workouts\SaveWorkoutRequest;
use App\Http\Resources\WorkoutResource;
use App\Models\User;
use App\OpenApi\ApiOperation;
use App\OpenApi\Query;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Programmes (groupe /workouts, tag « Workouts »), docs/spec/05-workouts.md. Un programme invisible répond toujours
 * 404 workout_not_found, jamais 403.
 */
final class WorkoutController extends Controller
{
    public function __construct(
        private readonly GetWorkout $get,
        private readonly WorkoutActions $actions,
    ) {}

    /**
     * Programmes : les miens (défaut), officiels ou publics ; recherche sans accents, libellés (tous), tri.
     */
    #[ApiOperation(id: 'ListWorkouts', tag: 'Workouts', summary: 'Programmes : scope (mine par défaut, global, public), recherche sans accents, libellés, tri, pagination.', query: Query::WORKOUT_LIST, responses: [200 => 'PagedResponseOfWorkoutResponse'])]
    public function index(ListWorkoutsRequest $request, ListWorkouts $action): JsonResponse
    {
        $reader = self::user($request)->id;
        $page = $action->handle($reader, $request->search(), $request->tagIds(), $request->scope(), $request->sort(), $request->page());
        $page['items'] = array_map(fn (mixed $row): array => WorkoutResource::item((object) $row, $reader), $page['items']);

        return response()->json($page);
    }

    /**
     * Détail d'un programme visible (404 sinon) : lignes, durée estimée, ma dernière séance.
     */
    #[ApiOperation(id: 'GetWorkout', tag: 'Workouts', summary: 'Détail : exercices (y compris supprimés, isDeleted) et ma dernière séance terminée.', responses: [200 => 'WorkoutDetailResponse'], errors: [404 => ['workout_not_found']])]
    public function show(Request $request, string $id): JsonResponse
    {
        return $this->detail(self::user($request), $id);
    }

    /**
     * Crée un programme (isGlobal : permission workouts.manage_global).
     */
    #[ApiOperation(id: 'CreateWorkout', tag: 'Workouts', summary: 'Crée un programme (1 à 30 exercices ; isGlobal : permission workouts.manage_global).', body: 'SaveWorkoutRequest', responses: [201 => 'WorkoutDetailResponse'], errors: [400 => ['invalid_exercises', 'invalid_tags'], 403 => ['global_forbidden'], 409 => ['workout_has_non_global_exercises', 'workout_has_private_exercises']], headers: [201 => ['Location' => 'URL de la ressource créée.']])]
    public function store(SaveWorkoutRequest $request, SaveWorkout $action): JsonResponse
    {
        $user = self::user($request);
        $workout = $action->create(
            $user,
            $request->name(),
            $request->scheduledDay(),
            $request->tagIds(),
            $request->isPublic(),
            $request->isGlobal(),
            $request->lines(withIds: false),
        );

        return $this->detail($user, $workout->id, 201)->header('Location', "/workouts/{$workout->id}");
    }

    /**
     * Remplacement complet : lignes conservées par leur Id, absentes supprimées, nouvelles créées. isGlobal ignoré.
     */
    #[ApiOperation(id: 'ReplaceWorkout', tag: 'Workouts', summary: 'Remplacement complet. Une ligne qui porte son id est conservée ; les absentes sont supprimées.', body: 'SaveWorkoutRequest', responses: [200 => 'WorkoutDetailResponse'], errors: [400 => ['global_must_be_public', 'invalid_exercises', 'invalid_tags', 'invalid_workout_line'], 403 => ['workout_forbidden'], 404 => ['workout_not_found'], 409 => ['workout_has_non_global_exercises', 'workout_has_private_exercises']])]
    public function update(SaveWorkoutRequest $request, SaveWorkout $action, string $id): JsonResponse
    {
        $user = self::user($request);
        $action->replace($user, $id, $request->name(), $request->scheduledDay(), $request->tagIds(), $request->isPublic(), $request->lines(withIds: true));

        return $this->detail($user, $id);
    }

    /**
     * Suppression logique : les séances passées le référencent toujours.
     */
    #[ApiOperation(id: 'DeleteWorkout', tag: 'Workouts', summary: 'Suppression logique.', responses: [204 => null], errors: [403 => ['workout_forbidden'], 404 => ['workout_not_found']])]
    public function destroy(Request $request, string $id): Response
    {
        $this->actions->delete(self::user($request), $id);

        return response()->noContent();
    }

    /**
     * Copie privée d'un programme visible (sans les exercices supprimés ni le jour prévu).
     */
    #[ApiOperation(id: 'ForkWorkout', tag: 'Workouts', summary: 'Copie privée d\'un programme visible (sans les exercices supprimés ni les libellés que je ne vois pas).', responses: [201 => 'WorkoutDetailResponse'], errors: [404 => ['workout_not_found'], 409 => ['workout_without_exercises']], headers: [201 => ['Location' => 'URL de la ressource créée.']])]
    public function fork(Request $request, string $id): JsonResponse
    {
        $user = self::user($request);
        $copy = $this->actions->fork($user, $id);

        return $this->detail($user, $copy->id, 201)->header('Location', "/workouts/{$copy->id}");
    }

    /**
     * Like (idempotent).
     */
    #[ApiOperation(id: 'LikeWorkout', tag: 'Workouts', summary: 'Like (idempotent).', responses: [204 => null], errors: [404 => ['workout_not_found']])]
    public function like(Request $request, string $id): Response
    {
        $this->actions->like(self::user($request)->id, $id);

        return response()->noContent();
    }

    /**
     * Retire le like (idempotent).
     */
    #[ApiOperation(id: 'UnlikeWorkout', tag: 'Workouts', summary: 'Retire le like (idempotent).', responses: [204 => null], errors: [404 => ['workout_not_found']])]
    public function unlike(Request $request, string $id): Response
    {
        $this->actions->unlike(self::user($request)->id, $id);

        return response()->noContent();
    }

    /**
     * Mon prochain programme prévu, à partir d'aujourd'hui dans mon fuseau (204 si aucun).
     */
    #[ApiOperation(id: 'GetNextWorkout', tag: 'Workouts', summary: 'Mon prochain programme prévu à partir d\'aujourd\'hui (dans mon fuseau), sur 7 jours ; 204 si aucun.', responses: [200 => 'WorkoutResponse', 204 => null])]
    public function next(Request $request, NextWorkout $action): JsonResponse|Response
    {
        $user = self::user($request);
        $id = $action->handle($user);

        return $id === null
            ? response()->noContent()
            : response()->json(WorkoutResource::item($this->get->row($user->id, $id), $user->id));
    }

    private function detail(User $user, string $id, int $status = 200): JsonResponse
    {
        $detail = $this->get->handle($user->id, $id);

        return response()->json(WorkoutResource::detail($detail['row'], $detail['lines'], $detail['lastSession'], $user->id), $status);
    }

    private static function user(Request $request): User
    {
        $user = $request->user();

        return $user instanceof User ? $user : throw new \LogicException('Route authentifiée sans utilisateur.');
    }
}
