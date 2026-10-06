<?php

namespace App\Http\Resources\Api;

use App\Models\EstudianteCarrera;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class StudentResource extends JsonResource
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
            'nombres_completos' => $this->resource->nombres_completos,
            'nombres' => $this->resource->nombres,
            'apellidos' => $this->resource->apellidos,
            'tipo_identificacion' => $this->resource->tipo_identificacion,
            'cedula' => $this->resource->cedula,
            'email' => $this->resource->email,
            'numero_celular' => $this->resource->numero_celular,
            'cuenta_activa' => $this->resource->cuenta_activa,
            'tiene_proceso_previo' => (bool) $this->resource->tiene_proceso_previo,
            'detalle_proceso_previo' => $this->resource->detalle_proceso_previo,
            'creador_id' => $this->resource->creador_id,
            'antecedentes_academicos' => $this->whenLoaded('antecedentesAcademicos'),
            'carreras' => $this->whenLoaded('carrerasComoEstudiante', fn () => $this->resource->carrerasComoEstudiante->map(fn (EstudianteCarrera $assignment): array => [
                'id' => $assignment->coordinadorCarrera?->carrera?->getKey(),
                'modalidad_id' => $assignment->modalidad_id,
                'modalidad' => $assignment->modalidad?->nombre,
                'nombre' => $assignment->coordinadorCarrera?->carrera?->nombre,
                'coordinador' => $assignment->coordinadorCarrera?->coordinador === null ? null : [
                    'id' => $assignment->coordinadorCarrera->coordinador->getKey(),
                    'nombres_completos' => $assignment->coordinadorCarrera->coordinador->nombres_completos,
                ],
            ])),
            'solicitudes' => SolicitudResource::collection($this->whenLoaded('solicitudesComoEstudiante')),
            'procesos_registrados' => $this->when(isset($this->resource->procesos_registrados_count), fn () => (int) $this->resource->procesos_registrados_count),
            'procesos_finalizados' => $this->when(isset($this->resource->procesos_finalizados_count), fn () => (int) $this->resource->procesos_finalizados_count),
            'created_at' => $this->resource->created_at,
        ];
    }
}
