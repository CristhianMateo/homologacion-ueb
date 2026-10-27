<?php

namespace App\Services;

use App\Models\EstadoSolicitud;
use App\Models\ExpedienteDocumento;
use App\Models\InstitutionalTemplate;
use App\Models\Solicitud;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AcademicDocumentService
{
    public function prepareLegacyDraft(User $actor, Solicitud $s): void
    {
        if (! $s->documentosGenerados()->where('tipo', 'informe')->exists()) {
            $path = $s->resultado->ruta_informe_tecnico;
            $s->documentosGenerados()->create(['tipo' => 'informe', 'version' => 1, 'autor_id' => $actor->id, 'ruta_pdf' => $path, 'sha256' => hash('sha256', Storage::disk('local')->get($path)), 'contenido' => ['plantilla_provisional' => true]]);
        }
        if (app(SolicitudWorkflowService::class)->currentState($s) !== 'informe_pendiente_firma') {
            $s->historialEstados()->create(['estado_solicitud_id' => EstadoSolicitud::where('nombre', 'informe_pendiente_firma')->value('id'), 'usuario_responsable_id' => $actor->id, 'observacion' => 'Informe preparado. Complete el formato institucional y la firma verificable antes de finalizar.']);
        }
    }

    public function owned(User $actor, int $id, bool $lock = false): Solicitud
    {
        $q = Solicitud::query();
        if ($actor->hasRole('coordinador')) {
            $q->where('coordinador_id', $actor->id);
        } elseif ($actor->hasRole('secretaria')) {
            $q->where('secretaria_id', $actor->id)->whereIn('carrera_id', $actor->carrerasSecretaria()->pluck('carreras.id'));
        } else {
            abort(403);
        }

        return $q->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($id);
    }

    public function templates(Solicitud $s, string $type): Builder
    {
        return InstitutionalTemplate::where('carrera_id', $s->carrera_id)->where('tipo', $type)->where('tramite', $s->isRecognition() ? 'reconocimiento' : 'homologacion')->whereNotNull('validado_at')->orderByDesc('version');
    }

    public function draft(User $actor, int $id, array $data): ExpedienteDocumento
    {
        return DB::transaction(function () use ($actor, $id, $data) {
            $s = $this->owned($actor, $id, true);
            abort_unless($actor->hasRole('coordinador'), 403);
            abort_unless($s->resultado, 409, 'Completa el análisis académico antes de elaborar el documento.');
            $e = $s->decanatoExpediente;
            abort_if($e && $e->estado !== 'informe_pendiente_firma', 409, 'El informe ya fue remitido. Su corrección requiere devolución autorizada.');
            $type = $data['tipo'];
            abort_unless($type === 'informe', 422, 'Solo se elabora el informe tecnico en Coordinacion.');
            abort_unless(in_array(app(SolicitudWorkflowService::class)->currentState($s), ['revisado', 'aprobado', 'decanato_informe_pendiente_firma', 'informe_pendiente_firma', 'terminado'], true), 409, 'Finaliza el análisis antes de elaborar el informe.');
            $template = $this->templates($s, $type)->findOrFail($data['plantilla_id']);
            $service = app(InstitutionalTemplateService::class);
            $values = $service->data($s, $data['textos'] ?? []);
            $bytes = $service->render($template, $values, $service->rows($s));
            $content = [...($data['textos'] ?? []), 'plantilla_provisional' => false, 'plantilla_version' => $template->version];
            if ($type === 'informe' && ! $s->documentosGenerados()->where('tipo', 'informe')->exists()) {
                $oldPath = $s->resultado->ruta_informe_tecnico;
                if ($oldPath && Storage::disk('local')->exists($oldPath)) {
                    $s->documentosGenerados()->create(['tipo' => 'informe', 'version' => 1, 'autor_id' => $actor->id, 'ruta_pdf' => $oldPath, 'sha256' => hash('sha256', Storage::disk('local')->get($oldPath)), 'contenido' => ['plantilla_provisional' => true, 'origen' => 'Informe histórico conservado antes de elaborar la nueva versión']]);
                }
            }
            $version = (int) $s->documentosGenerados()->where('tipo', $type)->max('version') + 1;
            $path = 'documentos-generados/'.$s->id.'-'.Str::uuid().'.pdf';
            abort_unless(Storage::disk('local')->put($path, $bytes), 500, 'No se pudo guardar la vista previa.');
            $doc = $s->documentosGenerados()->create(['expediente_id' => $e?->id, 'tipo' => $type, 'version' => $version, 'autor_id' => $actor->id, 'plantilla_id' => $template->id, 'contenido' => $content, 'ruta_pdf' => $path, 'sha256' => hash('sha256', $bytes)]);
            if ($type === 'informe') {
                $s->resultado->update(['ruta_informe_tecnico' => $path, 'informe_generado_at' => now()]);
                if ($s->circuito_electronico) {
                    $e = app(DecanatoWorkflowService::class)->begin($actor, $s);
                    $doc->update(['expediente_id' => $e->id]);
                } elseif ($s->isRecognition()) {
                    $s->historialEstados()->create(['estado_solicitud_id' => EstadoSolicitud::where('nombre', 'informe_pendiente_firma')->value('id'), 'usuario_responsable_id' => $actor->id, 'observacion' => 'Informe institucional preparado. Pendiente de firma del Coordinador.']);
                }
            }
            DB::table('movimientos_expediente')->insert(['solicitud_id' => $s->id, 'usuario_id' => $actor->id, 'tipo' => 'documento', 'observacion' => 'Documento '.$type.' versión '.$version.'. Plantilla '.$template->id.' versión '.$template->version.'.', 'created_at' => now(), 'updated_at' => now()]);

            return $doc->refresh();
        });
    }
}
