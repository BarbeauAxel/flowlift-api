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
    public function show(Request $request, string $id): JsonResponse
    {
        return $this->detail(self::user($request), $id);
    }

    /**
     * Crée un programme (isGlobal : permission workouts.manage_global).
     */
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
    public function update(SaveWorkoutRequest $request, SaveWorkout $action, string $id): JsonResponse
    {
        $user = self::user($request);
        $action->replace($user, $id, $request->name(), $request->scheduledDay(), $request->tagIds(), $request->isPublic(), $request->lines(withIds: true));

        return $this->detail($user, $id);
    }

    /**
     * Suppression logique : les séances passées le référencent toujours.
     */
    public function destroy(Request $request, string $id): Response
    {
        $this->actions->delete(self::user($request), $id);

        return response()->noContent();
    }

    /**
     * Copie privée d'un programme visible (sans les exercices supprimés ni le jour prévu).
     */
    public function fork(Request $request, string $id): JsonResponse
    {
        $user = self::user($request);
        $copy = $this->actions->fork($user, $id);

        return $this->detail($user, $copy->id, 201)->header('Location', "/workouts/{$copy->id}");
    }

    /**
     * Like (idempotent).
     */
    public function like(Request $request, string $id): Response
    {
        $this->actions->like(self::user($request)->id, $id);

        return response()->noContent();
    }

    /**
     * Retire le like (idempotent).
     */
    public function unlike(Request $request, string $id): Response
    {
        $this->actions->unlike(self::user($request)->id, $id);

        return response()->noContent();
    }

    /**
     * Mon prochain programme prévu, à partir d'aujourd'hui dans mon fuseau (204 si aucun).
     */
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
