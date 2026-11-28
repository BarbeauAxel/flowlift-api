<?php

namespace App\Http\Resources;

use App\Models\Tag;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Libellé (TagResponse en C#) : { id, label, type, isGlobal }.
 *
 * @property Tag $resource
 */
final class TagResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return self::shape($this->resource);
    }

    /** @return array{id: string, label: string, type: string, isGlobal: bool} */
    public static function shape(Tag $tag): array
    {
        return [
            'id' => $tag->id,
            'label' => $tag->label,
            'type' => $tag->type->value,
            'isGlobal' => $tag->created_by_user_id === null,
        ];
    }
}
