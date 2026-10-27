<?php

namespace App\Services;

use App\Models\DocumentoRequeridoProceso;
use App\Models\EstadoDocumento;
use App\Models\EstadoSolicitud;
use App\Models\Solicitud;
use App\Models\TramiteProceso;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ProcedureChangeService
{
    public function change(User $actor, int $id, array $data): Solicitud
    {
        return DB::transaction(function () use ($actor, $id, $data): Solicitud {
            $s = Solicitud::query()->where(function ($q) use ($actor): void {
                if ($actor->hasRole('coordinador')) {
                    $q->where('coordinador_id', $actor->id);
                } elseif ($actor->hasRole('secretaria')) {
                    $q->where('secretaria_id', $actor->id)->whereIn('carrera_id', $actor->carrerasSecretaria()->pluck('carreras.id'));
                } else {
                    abort(403);
                }
            })->lockForUpdate()->findOrFail($id);
            $state = app(SolicitudWorkflowService::class)->currentState($s);
            abort_unless(in_array($state, ['pendiente', 'en_recepcion', 'en_revision', 'observado', 'en_proceso'], true), 409, 'El expediente ya no permite cambiar el trámite.');
            abort_if($s->resultado()->exists() || $s->comparacionesAsignaturas()->exists() || $s->resolucion()->exists() || $s->decanatoExpediente()->exists() || $s->documentos()->whereNotNull('revisado_at')->exists(), 409, 'Existen actuaciones académicas. Solicite una rectificación autorizada; se conserva el expediente.');
            $process = TramiteProceso::with(['tipoTramite', 'tipoProceso'])->findOrFail($data['tramite_proceso_id']);
            abort_if($process->id === $s->tramite_proceso_id, 422, 'Seleccione un trámite diferente.');
            $recognition = $process->tipoTramite->nombre === 'reconocimiento';
            if ($recognition) {
                $scope = app(RecognitionScopeService::class);
                $scope->validate($s->coordinador, $s->procedencia_origen, $scope->originId($s->coordinador, $s->carrera_origen));
            }
            $expected = match ($process->tipoProceso->nombre) {
                'otra_universidad' => 'externa', 'carreras_facultad' => 'interna', default => null
            };
            abort_if($expected && $expected !== $s->procedencia_origen, 422, 'La procedencia registrada no corresponde al nuevo trámite.');
            $secretary = null;
            if (! $recognition) {
                $secretary = User::role('secretaria')->where('cuenta_activa', true)->whereHas('carrerasSecretaria', fn ($q) => $q->where('carreras.id', $s->carrera_id))->findOrFail($data['secretaria_id'] ?? $s->secretaria_id ?? 0);
                abort_unless($s->carrera->facultad?->activa, 409, 'La carrera requiere una facultad activa.');
            }
            $requirements = DocumentoRequeridoProceso::where('activo', true)->where('tramite_proceso_id', $process->id)->where(fn ($q) => $q->whereNull('carrera_id')->orWhere('carrera_id', $s->carrera_id))->when($recognition, fn ($q) => $q->whereRaw('1=0'))->get();
            abort_if(! $recognition && ! $requirements->contains('obligatorio', true), 409, 'Configure los requisitos obligatorios del nuevo trámite.');
            $old = $s->tramite_proceso_id;
            $s->documentos()->update(['archivado_at' => now()]);
            $s->update(['tramite_proceso_id' => $process->id, 'secretaria_id' => $secretary?->id, 'circuito_electronico' => ! $recognition, 'remitido_at' => null]);
            foreach ($requirements as $r) {
                $s->documentos()->create(['documento_requerido_proceso_id' => $r->id, 'obligatorio' => $r->obligatorio, 'requisito_nombre' => $r->nombre_documento, 'requisito_descripcion' => $r->descripcion, 'estado_documento_id' => EstadoDocumento::where('nombre', 'pendiente')->value('id')]);
            }
            $message = 'Cambio de trámite '.$old.' → '.$process->id.'. Los requisitos anteriores se conservan archivados. Motivo: '.$data['motivo'];
            $s->historialEstados()->create(['estado_solicitud_id' => EstadoSolicitud::where('nombre', $recognition ? 'en_proceso' : 'en_recepcion')->value('id'), 'usuario_responsable_id' => $actor->id, 'observacion' => $message]);
            DB::table('movimientos_expediente')->insert(['solicitud_id' => $s->id, 'usuario_id' => $actor->id, 'tipo' => 'cambio_tramite', 'observacion' => $message, 'created_at' => now(), 'updated_at' => now()]);

            return $s;
        });
    }
}
