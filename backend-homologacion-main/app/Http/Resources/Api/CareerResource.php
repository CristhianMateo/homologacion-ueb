<?php

namespace App\Http\Resources\Api;

use App\Models\Carrera;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Carrera */
class CareerResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->getKey(),
            'nombre' => $this->resource->nombre,
            'numero_ciclos' => (int) ($this->resource->numero_ciclos ?? 10),
            'facultad' => $this->whenLoaded('facultad', fn () => $this->resource->facultad === null ? null : [
                'id' => $this->resource->facultad->id,
                'nombre' => $this->resource->facultad->nombre,
            ]),
        ];
    }
}
