<?php

namespace App\Http\Resources\Api;

use App\Models\HistorialEstadoSolicitud;
use App\Models\Solicitud;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Solicitud */
class StudentSolicitudResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $state = $this->resource->ultimoHistorialEstado?->estadoSolicitud?->nombre;

        return [
            'id' => $this->resource->id,
            'procedencia_estudios' => $this->resource->procedencia_estudios,
            'carrera_origen' => $this->resource->carrera_origen,
            'procedencia_origen' => $this->resource->procedencia_origen,
            'carrera' => CareerResource::make($this->whenLoaded('carrera')),
            'coordinador' => $this->whenLoaded('coordinador', fn () => $this->resource->coordinador === null ? null : [
                'id' => $this->resource->coordinador->id, 'nombres_completos' => $this->resource->coordinador->nombres_completos,
            ]),
            'tramite' => $this->whenLoaded('tramiteProceso', fn (): array => [
                'id' => $this->resource->tramiteProceso->id,
                'tipo_tramite' => $this->resource->tramiteProceso->tipoTramite->nombre,
                'tipo_proceso' => $this->resource->tramiteProceso->tipoProceso->nombre,
            ]),
            'estado_actual' => $state,
            'puede_editar' => false,
            'puede_editar_procedencia' => false,
            'puede_enviar' => false,
            'progreso_documental' => $this->whenLoaded('documentos', function (): int {
                $required = $this->resource->documentos->where('obligatorio', true);

                return $required->isEmpty() ? 0 : (int) floor(100 * $required->filter(fn ($d): bool => $d->estadoDocumento->nombre === 'aprobado' && $d->validez)->count() / $required->count());
            }),
            'documentos' => StudentDocumentResource::collection($this->whenLoaded('documentos')),
            'historial_estados' => $this->whenLoaded('historialEstados', fn () => $this->resource->historialEstados->sortBy('id')->values()->map(fn (HistorialEstadoSolicitud $history): array => [
                'id' => $history->id, 'estado' => $history->estadoSolicitud->nombre,
                'observacion' => $history->observacion, 'created_at' => $history->created_at,
            ])),
            'resultado' => $this->whenLoaded('resultado', fn () => $this->resource->resultado === null ? null : [
                'conclusion_general' => $this->resource->resultado->conclusion_general,
                'total_creditos_reconocidos' => $this->resource->resultado->total_creditos_reconocidos,
                'porcentaje_cobertura' => $this->resource->resultado->porcentaje_cobertura,
                'informe_download_url' => ! in_array($state, ['terminado', 'listo', 'cerrado'], true) || $this->resource->resultado->ruta_informe_tecnico === null ? null : route('student.informe.download', $this->resource->id, false),
            ]),
            'resolucion' => $this->resource->circuito_electronico ? $this->electronicResolution($state) : $this->whenLoaded('resolucion', fn () => ! in_array($state, ['listo', 'cerrado'], true) || $this->resource->resolucion === null ? null : [
                'numero_resolucion' => $this->resource->resolucion->numero_resolucion,
                'fecha_aprobacion' => $this->resource->resolucion->fecha_aprobacion?->toDateString(),
                'download_url' => route('student.resolucion.download', $this->resource->id, false),
            ]),
            'created_at' => $this->resource->created_at,
            'updated_at' => $this->resource->updated_at,
        ];
    }

    private function electronicResolution(?string $state): ?array
    {
        $e = $this->resource->decanatoExpediente;
        if (! in_array($state, ['terminado', 'cerrado'], true) || ! $e?->remision_final_at || ($state === 'terminado' && ! $e->coordinador_recibido_at)) {
            return null;
        }
        $doc = $e->documentos()->where('tipo', 'resolucion')->where(fn ($q) => $q->whereNotNull('firma_verificada_at')->orWhereNotNull('demostracion_autorizada_at'))->orderByDesc('version')->first();

        return $doc ? ['numero_resolucion' => $doc->contenido['numero'], 'fecha_aprobacion' => $doc->firma_verificada_at?->toDateString() ?? $doc->demostracion_autorizada_at?->toDateString() ?? $e->consejo_fecha?->toDateString(), 'download_url' => route('student.resolucion.download', $this->resource->id, false)] : null;
    }
}
