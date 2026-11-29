<?php

namespace App\Http\Controllers;

use App\Actions\Tags\Tags;
use App\Http\Requests\Tags\CreateTagRequest;
use App\Http\Requests\Tags\ListTagsRequest;
use App\Http\Requests\Tags\UpdateTagRequest;
use App\Http\Resources\TagResource;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Libellés (groupe /tags, tag « Tags »), docs/spec/04-tags-metrics.md.
 */
final class TagController extends Controller
{
    public function __construct(private readonly Tags $tags) {}

    /**
     * Libellés globaux et les miens, par type (Muscle, Equipment, Other) puis libellé.
     */
    public function index(ListTagsRequest $request): JsonResponse
    {
        $tags = $this->tags->list(self::user($request), $request->type());

        return response()->json($tags->map(fn (Tag $tag): array => TagResource::shape($tag))->values()->all());
    }

    /**
     * Crée un libellé personnel (ou global avec la permission tags.manage_global).
     */
    public function store(CreateTagRequest $request): JsonResponse
    {
        $tag = $this->tags->create(self::user($request), $request->label(), $request->type(), $request->isGlobal());

        return response()->json(TagResource::shape($tag), 201, ['Location' => "/tags/{$tag->id}"]);
    }

    /**
     * Renomme ou change le type d'un de mes libellés (global : permission).
     */
    public function update(UpdateTagRequest $request, string $id): TagResource
    {
        return new TagResource($this->tags->update(self::user($request), $id, $request->label(), $request->type()));
    }

    /**
     * Supprime un libellé (409 tag_required_by_exercise s'il est le seul d'un exercice).
     */
    public function destroy(Request $request, string $id): Response
    {
        $this->tags->delete(self::user($request), $id);

        return response()->noContent();
    }

    private static function user(Request $request): User
    {
        $user = $request->user();

        return $user instanceof User ? $user : throw new \LogicException('Route authentifiée sans utilisateur.');
    }
}
