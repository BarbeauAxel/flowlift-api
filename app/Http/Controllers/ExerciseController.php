<?php

namespace App\Http\Controllers;

use App\Actions\Exercises\CreateExercise;
use App\Actions\Exercises\DeleteExercise;
use App\Actions\Exercises\ExerciseImage;
use App\Actions\Exercises\GetExercise;
use App\Actions\Exercises\LikeExercise;
use App\Actions\Exercises\ListExercises;
use App\Actions\Exercises\UpdateExercise;
use App\Http\Requests\Exercises\CreateExerciseRequest;
use App\Http\Requests\Exercises\ListExercisesRequest;
use App\Http\Requests\Exercises\UpdateExerciseRequest;
use App\Http\Requests\ImageUploadRequest;
use App\Http\Resources\ExerciseResource;
use App\Models\User;
use App\OpenApi\ApiOperation;
use App\OpenApi\Query;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Bibliothèque d'exercices (groupe /exercises, tag « Exercises »), docs/spec/03-exercises.md. Un exercice
 * invisible répond toujours 404 exercise_not_found, jamais 403.
 */
final class ExerciseController extends Controller
{
    public function __construct(private readonly GetExercise $get) {}

    /**
     * Exercices visibles : recherche sans accents, filtre par libellés (tous), scope, tri, pagination.
     */
    #[ApiOperation(id: 'ListExercises', tag: 'Exercises', summary: 'Exercices visibles : recherche sans accents, filtre par libellés (tous), scope, tri, pagination.', query: Query::EXERCISE_LIST, responses: [200 => 'PagedResponseOfExerciseResponse'])]
    public function index(ListExercisesRequest $request, ListExercises $action): JsonResponse
    {
        $reader = self::user($request)->id;
        $page = $action->handle($reader, $request->search(), $request->tagIds(), $request->scope(), $request->sort(), $request->page());
        $page['items'] = array_map(fn (mixed $row): array => ExerciseResource::item((object) $row, $reader), $page['items']);

        return response()->json($page);
    }

    /**
     * Détail d'un exercice visible (404 sinon).
     */
    #[ApiOperation(id: 'GetExercise', tag: 'Exercises', summary: 'Détail d\'un exercice visible.', responses: [200 => 'ExerciseDetailResponse'], errors: [404 => ['exercise_not_found']])]
    public function show(Request $request, string $id): JsonResponse
    {
        return $this->detail(self::user($request), $id);
    }

    /**
     * Crée un exercice (isGlobal : permission exercises.manage_global).
     */
    #[ApiOperation(id: 'CreateExercise', tag: 'Exercises', summary: 'Crée un exercice (isGlobal : permission exercises.manage_global).', body: 'CreateExerciseRequest', responses: [201 => 'ExerciseDetailResponse'], errors: [400 => ['invalid_metrics', 'invalid_tags'], 403 => ['global_forbidden']], headers: [201 => ['Location' => 'URL de la ressource créée.']])]
    public function store(CreateExerciseRequest $request, CreateExercise $action): JsonResponse
    {
        $user = self::user($request);
        $exercise = $action->handle(
            $user,
            $request->label(),
            $request->difficulty(),
            $request->tagIds(),
            $request->metricIds(),
            $request->isPublic(),
            $request->isGlobal(),
        );

        return $this->detail($user, $exercise->id, 201)->header('Location', "/exercises/{$exercise->id}");
    }

    /**
     * Modifie un exercice (le mien, ou global avec la permission).
     */
    #[ApiOperation(id: 'UpdateExercise', tag: 'Exercises', summary: 'Modifie un exercice (le mien, ou global avec la permission).', body: 'UpdateExerciseRequest', responses: [200 => 'ExerciseDetailResponse'], errors: [400 => ['global_must_be_public', 'invalid_metrics', 'invalid_tags'], 403 => ['exercise_forbidden'], 404 => ['exercise_not_found'], 409 => ['exercise_used_by_others', 'metric_in_use']])]
    public function update(UpdateExerciseRequest $request, UpdateExercise $action, string $id): JsonResponse
    {
        $user = self::user($request);
        $action->handle($user, $id, $request->label(), $request->difficulty(), $request->tagIds(), $request->metricIds(), $request->isPublic());

        return $this->detail($user, $id);
    }

    /**
     * Suppression logique : l'historique le charge toujours, il ne s'ajoute plus à un programme.
     */
    #[ApiOperation(id: 'DeleteExercise', tag: 'Exercises', summary: 'Suppression logique : l\'historique le charge toujours, il ne s\'ajoute plus à un programme.', responses: [204 => null], errors: [403 => ['exercise_forbidden'], 404 => ['exercise_not_found']])]
    public function destroy(Request $request, DeleteExercise $action, string $id): Response
    {
        $action->handle(self::user($request), $id);

        return response()->noContent();
    }

    /**
     * Like (idempotent).
     */
    #[ApiOperation(id: 'LikeExercise', tag: 'Exercises', summary: 'Like (idempotent).', responses: [204 => null], errors: [404 => ['exercise_not_found']])]
    public function like(Request $request, LikeExercise $action, string $id): Response
    {
        $action->like(self::user($request)->id, $id);

        return response()->noContent();
    }

    /**
     * Retire le like (idempotent).
     */
    #[ApiOperation(id: 'UnlikeExercise', tag: 'Exercises', summary: 'Retire le like (idempotent).', responses: [204 => null], errors: [404 => ['exercise_not_found']])]
    public function unlike(Request $request, LikeExercise $action, string $id): Response
    {
        $action->unlike(self::user($request)->id, $id);

        return response()->noContent();
    }

    /**
     * Remplace l'image principale (multipart, champ « file », JPEG/PNG/WebP, 5 Mo ; stockée en WebP 1024 px sans
     * métadonnées).
     */
    #[ApiOperation(id: 'SetExerciseImage', tag: 'Exercises', summary: 'Remplace l\'image principale (multipart, champ « file », JPEG/PNG/WebP, 5 Mo ; stockée en WebP 1024 px sans métadonnées).', body: 'ImageUploadRequest', bodyType: ApiOperation::MULTIPART, responses: [200 => 'ExerciseImageResponse'], errors: [400 => ['unsupported_image_type'], 403 => ['exercise_forbidden'], 404 => ['exercise_not_found'], 413 => ['file_too_large']])]
    public function setImage(ImageUploadRequest $request, ExerciseImage $action, string $id): JsonResponse
    {
        return response()->json(['imageUrl' => $action->set(self::user($request), $id, $request->upload())]);
    }

    /**
     * Supprime l'image principale.
     */
    #[ApiOperation(id: 'DeleteExerciseImage', tag: 'Exercises', summary: 'Supprime l\'image principale (204 aussi sans image).', responses: [204 => null], errors: [403 => ['exercise_forbidden'], 404 => ['exercise_not_found']])]
    public function deleteImage(Request $request, ExerciseImage $action, string $id): Response
    {
        $action->delete(self::user($request), $id);

        return response()->noContent();
    }

    private function detail(User $user, string $id, int $status = 200): JsonResponse
    {
        return response()->json(ExerciseResource::detail($this->get->handle($user->id, $id), $user->id), $status);
    }

    private static function user(Request $request): User
    {
        $user = $request->user();

        return $user instanceof User ? $user : throw new \LogicException('Route authentifiée sans utilisateur.');
    }
}
