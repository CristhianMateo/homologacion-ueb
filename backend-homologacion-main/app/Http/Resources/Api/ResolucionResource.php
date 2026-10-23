<?php

namespace App\Http\Resources\Api;

use App\Models\ResolucionSolicitud;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ResolucionSolicitud */
class ResolucionResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $registrar = $this->resource->registrado_por_id ? User::find($this->resource->registrado_por_id) : $this->resource->coordinador;

        return [
            'id' => $this->resource->getKey(),
            'solicitud_id' => $this->resource->solicitud_id,
            'numero_resolucion' => $this->resource->numero_resolucion,
            'fecha_aprobacion' => $this->resource->fecha_aprobacion?->toDateString(),
            'registrado_por' => $registrar === null ? null : [
                'id' => $registrar->getKey(),
                'nombres_completos' => $registrar->nombres_completos,
            ],
            'download_url' => $request->user()?->hasRole('secretaria') ? route('secretary.files.download', ['solicitud' => $this->resource->solicitud_id, 'kind' => 'resolucion'], false) : route(
                $request->user()?->hasRole('coordinador') ? 'coordinator.solicitudes.resolucion.download' : 'admin.solicitudes.resolucion.download',
                $this->resource->solicitud_id,
                false,
            ),
            'created_at' => $this->resource->created_at,
        ];
    }
}
