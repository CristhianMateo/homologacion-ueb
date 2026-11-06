<?php

namespace App\Http\Resources\Api;

use App\Models\AsignaturaCredito;
use App\Models\ComparacionAsignatura;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ComparacionAsignatura */
class ComparisonResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'solicitud_id' => $this->resource->solicitud_id,
            'asignatura_origen' => $this->whenLoaded('asignaturaOrigen', fn () => $this->subject($this->resource->asignaturaOrigen)),
            'asignaturas_origen' => $this->whenLoaded('asignaturasOrigen', fn () => $this->resource->asignaturasOrigen->map(fn ($subject) => $this->subject($subject))),
            'creditos_origen_total' => $this->whenLoaded('asignaturasOrigen', fn () => $this->resource->asignaturasOrigen->isNotEmpty() ? $this->resource->asignaturasOrigen->sum('numero_creditos') : $this->resource->asignaturaOrigen->numero_creditos),
            'asignatura_destino' => $this->whenLoaded('asignaturaDestino', fn () => $this->subject($this->resource->asignaturaDestino)),
            'porcentaje_coincidencia' => $this->resource->porcentaje_coincidencia,
            'observacion' => $this->resource->observacion,
            'calificacion_origen' => $this->resource->calificacion_origen,
            'calificacion_destino' => $this->resource->calificacion_destino,
            'calificaciones_origen' => $this->resource->calificaciones_origen === null ? null : (object) $this->resource->calificaciones_origen,
            'created_at' => $this->resource->created_at,
            'updated_at' => $this->resource->updated_at,
        ];
    }

    /** @return array<string, mixed> */
    private function subject(AsignaturaCredito $subject): array
    {
        return [
            'id' => $subject->id,
            'codigo' => $subject->codigo_asignatura,
            'nombre' => $subject->nombre_asignatura,
            'creditos' => $subject->numero_creditos,
            'nivel_ciclo' => $subject->nivel_ciclo,
            'malla' => $subject->relationLoaded('mallaCurricular') ? [
                'id' => $subject->mallaCurricular->id,
                'nombre' => $subject->mallaCurricular->nombre,
                'tipo' => $subject->mallaCurricular->tipo,
            ] : null,
        ];
    }
}
