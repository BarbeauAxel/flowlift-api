<?php

namespace App\Http\Resources;

use App\Models\Measurement;
use App\Support\Json;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * { id, type, value (NOMBRE JSON : 80.5), measuredAt }.
 *
 * @property-read Measurement $resource
 */
final class MeasurementResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return self::shape($this->resource);
    }

    /** @return array{id: string, type: string, value: int|float, measuredAt: string} */
    public static function shape(Measurement $measurement): array
    {
        return [
            'id' => $measurement->id,
            'type' => $measurement->type->value,
            'value' => Json::number($measurement->value),
            'measuredAt' => Json::date($measurement->measured_at),
        ];
    }
}
