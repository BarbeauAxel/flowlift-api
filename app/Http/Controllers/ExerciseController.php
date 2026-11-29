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
    public function show(Request $request, string $id): JsonResponse
    {
        return $this->detail(self::user($request), $id);
    }

    /**
     * Crée un exercice (isGlobal : permission exercises.manage_global).
     */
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
    public function update(UpdateExerciseRequest $request, UpdateExercise $action, string $id): JsonResponse
    {
        $user = self::user($request);
        $action->handle($user, $id, $request->label(), $request->difficulty(), $request->tagIds(), $request->metricIds(), $request->isPublic());

        return $this->detail($user, $id);
    }

    /**
     * Suppression logique : l'historique le charge toujours, il ne s'ajoute plus à un programme.
     */
    public function destroy(Request $request, DeleteExercise $action, string $id): Response
    {
        $action->handle(self::user($request), $id);

        return response()->noContent();
    }

    /**
     * Like (idempotent).
     */
    public function like(Request $request, LikeExercise $action, string $id): Response
    {
        $action->like(self::user($request)->id, $id);

        return response()->noContent();
    }

    /**
     * Retire le like (idempotent).
     */
    public function unlike(Request $request, LikeExercise $action, string $id): Response
    {
        $action->unlike(self::user($request)->id, $id);

        return response()->noContent();
    }

    /**
     * Remplace l'image principale (multipart, champ « file », JPEG/PNG/WebP, 5 Mo ; stockée en WebP 1024 px sans
     * métadonnées).
     */
    public function setImage(ImageUploadRequest $request, ExerciseImage $action, string $id): JsonResponse
    {
        return response()->json(['imageUrl' => $action->set(self::user($request), $id, $request->upload())]);
    }

    /**
     * Supprime l'image principale.
     */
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
