<?php

namespace App\Http\Controllers;

use App\Actions\Tags\Tags;
use App\Http\Requests\Tags\CreateTagRequest;
use App\Http\Requests\Tags\ListTagsRequest;
use App\Http\Requests\Tags\UpdateTagRequest;
use App\Http\Resources\TagResource;
use App\Models\Tag;
use App\Models\User;
use App\OpenApi\ApiOperation;
use App\OpenApi\Query;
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
    #[ApiOperation(id: 'ListTags', tag: 'Tags', summary: 'Libellés globaux et les miens, par type (Muscle, Equipment, Other) puis libellé.', query: Query::TAG_LIST, responses: [200 => 'TagResponse'], arrayOf: true)]
    public function index(ListTagsRequest $request): JsonResponse
    {
        $tags = $this->tags->list(self::user($request), $request->type());

        return response()->json($tags->map(fn (Tag $tag): array => TagResource::shape($tag))->values()->all());
    }

    /**
     * Crée un libellé personnel (ou global avec la permission tags.manage_global).
     */
    #[ApiOperation(id: 'CreateTag', tag: 'Tags', summary: 'Crée un libellé personnel (ou global avec la permission tags.manage_global).', body: 'CreateTagRequest', responses: [201 => 'TagResponse'], errors: [403 => ['global_forbidden'], 409 => ['tag_exists']], headers: [201 => ['Location' => 'URL de la ressource créée.']])]
    public function store(CreateTagRequest $request): JsonResponse
    {
        $tag = $this->tags->create(self::user($request), $request->label(), $request->type(), $request->isGlobal());

        return response()->json(TagResource::shape($tag), 201, ['Location' => "/tags/{$tag->id}"]);
    }

    /**
     * Renomme ou change le type d'un de mes libellés (global : permission).
     */
    #[ApiOperation(id: 'UpdateTag', tag: 'Tags', summary: 'Renomme ou change le type d\'un de mes libellés (global : permission).', body: 'UpdateTagRequest', responses: [200 => 'TagResponse'], errors: [403 => ['global_forbidden'], 404 => ['tag_not_found'], 409 => ['tag_exists']])]
    public function update(UpdateTagRequest $request, string $id): TagResource
    {
        return new TagResource($this->tags->update(self::user($request), $id, $request->label(), $request->type()));
    }

    /**
     * Supprime un libellé (409 tag_required_by_exercise s'il est le seul d'un exercice).
     */
    #[ApiOperation(id: 'DeleteTag', tag: 'Tags', summary: 'Supprime un libellé (409 tag_required_by_exercise s\'il est le seul d\'un exercice).', responses: [204 => null], errors: [403 => ['global_forbidden'], 404 => ['tag_not_found'], 409 => ['tag_required_by_exercise']])]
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
