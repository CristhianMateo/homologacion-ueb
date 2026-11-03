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
    public function updateReportFormat(User $actor, int $requestId, string $number): ExpedienteDocumento
    {
        $path = null;
        try {
            return DB::transaction(function () use ($actor, $requestId, $number, &$path): ExpedienteDocumento {
                $s = $this->owned($actor, $requestId, true);
                abort_unless($actor->hasRole('coordinador') && $s->resultado, 409, 'El expediente no tiene un informe académico disponible.');
                $previous = $s->documentosGenerados()->where('tipo', 'informe')->orderByDesc('version')->firstOrFail();
                $previous = app(DocumentSigningService::class)->owned($actor, $previous->id, forRegisteredCertificate: true);
                app(DocumentSigningService::class)->original($previous);
                $format = $s->isRecognition() ? 'reconocimiento_referencia' : 'homologacion_referencia';
                $bytes = $s->isRecognition() ? app(RecognitionReportPdf::class)->render($s, $number) : app(HomologationReportPdf::class)->render($s, $number);
                $path = 'documentos-generados/'.$s->id.'-'.Str::uuid().'.pdf';
                abort_unless(Storage::disk('local')->put($path, $bytes), 500, 'No se pudo guardar el informe actualizado.');
                $document = $s->documentosGenerados()->create([
                    'expediente_id' => $previous->expediente_id, 'tipo' => 'informe', 'version' => $previous->version + 1,
                    'autor_id' => $actor->id, 'ruta_pdf' => $path, 'sha256' => hash('sha256', $bytes),
                    'contenido' => ['numero' => $number, 'formato' => $format, 'generada_automaticamente' => true],
                ]);
                $s->resultado->update(['ruta_informe_tecnico' => $path, 'informe_generado_at' => now()]);
                DB::table('movimientos_expediente')->insert(['solicitud_id' => $s->id, 'usuario_id' => $actor->id, 'tipo' => 'documento', 'observacion' => 'Formato del informe actualizado. Se conserva la versión '.$previous->version.'.', 'created_at' => now(), 'updated_at' => now()]);

                return $document;
            });
        } catch (\Throwable $exception) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $exception;
        }
    }

    public function canPrepareRealSignature(User $actor, Solicitud $s, ExpedienteDocumento $doc): bool
    {
        if (! $actor->hasRole('coordinador') || ! $actor->cuenta_activa || (int) $s->coordinador_id !== $actor->id || $doc->tipo !== 'informe' || ! $doc->demostracion_autorizada_at || $doc->firma_verificada_at) {
            return false;
        }
        $s->loadMissing(['documentosGenerados', 'decanatoExpediente']);
        $documents = $s->documentosGenerados;
        $latest = $documents->where('tipo', 'informe')->sortByDesc('version')->first();
        if ($latest?->id !== $doc->id || $documents->contains(fn ($document) => $document->firma_verificada_at || $document->tipo === 'resolucion') || $s->resultado?->ruta_informe_tecnico !== $doc->ruta_pdf) {
            return false;
        }
        $e = $s->decanatoExpediente;

        return $e ? ! $e->coordinador_recibido_at && in_array($e->estado, ['informe_pendiente_firma', 'informe_enviado', 'informe_recibido'], true) : $s->isRecognition();
    }

    public function prepareRealSignature(User $actor, int $requestId, int $documentId): ExpedienteDocumento
    {
        $path = null;
        try {
            return DB::transaction(function () use ($actor, $requestId, $documentId, &$path): ExpedienteDocumento {
                $s = $this->owned($actor, $requestId, true);
                $e = $s->decanatoExpediente()->lockForUpdate()->first();
                $s->setRelation('decanatoExpediente', $e);
                $doc = $s->documentosGenerados()->findOrFail($documentId);
                abort_unless($this->canPrepareRealSignature($actor, $s, $doc), 409, 'Este informe no admite convertir una demostración en una nueva versión para firma real.');
                $bytes = app(DocumentSigningService::class)->original($doc);
                abort_unless($doc->demostracion_sha256 && hash_equals($doc->demostracion_sha256, $doc->sha256), 409, 'La versión de demostración cambió.');
                $path = 'documentos-generados/'.$s->id.'-'.Str::uuid().'.pdf';
                abort_unless(Storage::disk('local')->put($path, $bytes), 500, 'No se pudo preparar el informe para firma real.');
                $next = $s->documentosGenerados()->create([
                    'expediente_id' => $e?->id, 'tipo' => 'informe', 'version' => $doc->version + 1, 'autor_id' => $actor->id,
                    'ruta_pdf' => $path, 'sha256' => hash('sha256', $bytes),
                    'contenido' => [...($doc->contenido ?? []), 'plantilla_provisional' => true, 'generada_automaticamente' => true, 'reemplaza_demostracion_id' => $doc->id],
                ]);
                $s->resultado->update(['ruta_informe_tecnico' => $path, 'informe_generado_at' => now()]);
                if ($e) {
                    $e->update(['estado' => 'informe_pendiente_firma', 'informe_enviado_at' => null, 'informe_recibido_at' => null, 'informe_version_minima' => $next->version]);
                }
                $observation = 'Se prepara el informe versión '.$next->version.' para firma electrónica real. La demostración de la versión '.$doc->version.' se conserva en el historial.';
                $s->historialEstados()->create(['estado_solicitud_id' => EstadoSolicitud::where('nombre', $e ? 'decanato_informe_pendiente_firma' : 'informe_pendiente_firma')->firstOrFail()->id, 'usuario_responsable_id' => $actor->id, 'observacion' => $observation]);
                DB::table('movimientos_expediente')->insert(['solicitud_id' => $s->id, 'usuario_id' => $actor->id, 'tipo' => $e ? 'decanato' : 'documento', 'observacion' => $observation, 'created_at' => now(), 'updated_at' => now()]);

                return $next;
            });
        } catch (\Throwable $exception) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $exception;
        }
    }

    public function editReport(User $actor, int $requestId, int $documentId, array $data): ExpedienteDocumento
    {
        $path = null;
        try {
            return DB::transaction(function () use ($actor, $requestId, $documentId, $data, &$path): ExpedienteDocumento {
                $s = $this->owned($actor, $requestId, true);
                abort_unless($actor->hasRole('coordinador'), 403);
                $doc = app(DocumentSigningService::class)->owned($actor, $documentId, forRegisteredCertificate: true);
                abort_unless($doc->solicitud_id === $s->id && $doc->tipo === 'informe', 404);
                abort_if(str_starts_with($doc->contenido['formato'] ?? '', 'word_original_'), 409, 'Use Preparar informe para conservar el formato del Word original.');
                abort_if(($doc->contenido['formato'] ?? null) === 'reconocimiento_referencia', 409, 'El informe de reconocimiento se genera con los datos del expediente. Para cambiar el número, actualiza el formato del informe.');
                abort_unless($doc->version === (int) $data['version'] && hash_equals($doc->sha256, $data['sha256']), 409, 'El informe cambió. Abre la versión actual antes de editarlo.');
                app(DocumentSigningService::class)->original($doc);
                abort_unless($s->resultado, 409, 'El informe no tiene un resultado académico registrado.');
                $texts = app(AcademicReportPdf::class)->editableTexts($s, $data['textos']);
                $path = 'documentos-generados/'.$s->id.'-'.Str::uuid().'.pdf';
                $referenceFormat = ($doc->contenido['formato'] ?? null) === 'homologacion_referencia';
                $bytes = $referenceFormat ? app(HomologationReportPdf::class)->render($s, $texts['numero'], $texts) : app(AcademicReportPdf::class)->render($s, $texts);
                abort_unless(Storage::disk('local')->put($path, $bytes), 500, 'No se pudo guardar el informe editado.');
                $next = $s->documentosGenerados()->create([
                    'expediente_id' => $doc->expediente_id, 'tipo' => 'informe', 'version' => $doc->version + 1,
                    'autor_id' => $actor->id, 'plantilla_id' => null, 'ruta_pdf' => $path, 'sha256' => hash('sha256', $bytes),
                    'contenido' => [...$texts, 'plantilla_provisional' => true, 'generada_automaticamente' => true, ...($referenceFormat ? ['formato' => 'homologacion_referencia'] : [])],
                ]);
                $s->resultado->update(['ruta_informe_tecnico' => $path, 'informe_generado_at' => now()]);
                DB::table('movimientos_expediente')->insert(['solicitud_id' => $s->id, 'usuario_id' => $actor->id, 'tipo' => 'documento', 'observacion' => 'Informe editado. Nueva versión '.$next->version.'. Se conserva la versión '.$doc->version.'.', 'created_at' => now(), 'updated_at' => now()]);

                return $next;
            });
        } catch (\Throwable $exception) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $exception;
        }
    }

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
