<?php

namespace App\Http\Resources;

use App\Support\Json;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * { message, repeat, receivedAt }.
 *
 * @property-read array{message: string, repeat: int, receivedAt: CarbonImmutable} $resource
 */
final class EchoResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'message' => $this->resource['message'],
            'repeat' => $this->resource['repeat'],
            'receivedAt' => Json::date($this->resource['receivedAt']),
        ];
    }
}
