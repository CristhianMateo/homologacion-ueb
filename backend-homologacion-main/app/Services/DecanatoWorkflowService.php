<?php

namespace App\Services;

use App\Contracts\SignedPdfVerifier;
use App\Models\DecanatoExpediente;
use App\Models\EstadoSolicitud;
use App\Models\ExpedienteDocumento;
use App\Models\Solicitud;
use App\Models\User;
use App\Notifications\SolicitudActivityNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DecanatoWorkflowService
{
    public function __construct(private SignedPdfVerifier $verifier) {}

    public function query(User $actor): Builder
    {
        $q = DecanatoExpediente::query()->whereHas('solicitud.tramiteProceso.tipoTramite', fn ($t) => $t->whereIn('nombre', ['homologacion', 'reconocimiento']));
        if ($actor->hasRole('coordinador')) {
            return $q->whereHas('solicitud', fn ($s) => $s->where('coordinador_id', $actor->id));
        }
        if ($actor->hasRole('secretaria')) {
            return $q->whereHas('solicitud', fn ($s) => $s->whereIn('carrera_id', app(SecretaryService::class)->careerIds($actor)))->whereNotNull('informe_enviado_at');
        }
        if ($actor->hasRole('decano')) {
            return $q->where('decano_id', $actor->id)->whereIn('facultad_id', $actor->facultadesDecano()->where('activa', true)->pluck('facultades.id'));
        }
        abort(403);
    }

    public function owned(User $actor, int $solicitudId, bool $lock = false): DecanatoExpediente
    {
        return $this->query($actor)->where('solicitud_id', $solicitudId)->when($lock, fn ($q) => $q->lockForUpdate())->firstOrFail();
    }

    public function begin(User $coordinator, Solicitud $solicitud): DecanatoExpediente
    {
        return DB::transaction(function () use ($coordinator, $solicitud) {
            $s = Solicitud::lockForUpdate()->findOrFail($solicitud->id);
            abort_unless($coordinator->hasRole('coordinador') && $s->coordinador_id === $coordinator->id, 403);
            if ($s->isRecognition() && ! $s->secretaria_id) {
                $secretary = app(SecretaryService::class)->secretariesForCareers([$s->carrera_id])->orderBy('users.id')->lockForUpdate()->first();
                abort_unless($secretary, 409, 'Asigne una Secretaría activa a la carrera antes de preparar el informe de reconocimiento.');
                $s->update(['secretaria_id' => $secretary->id]);
            }
            if ($existing = $s->decanatoExpediente()->first()) {
                return $existing;
            }
            abort_unless($s->circuito_electronico, 409, 'El expediente utiliza el circuito anterior; requiere una migración administrativa explícita.');
            abort_unless($s->carrera?->facultad_id && $s->secretaria_id, 409, 'Configure facultad y Secretaría responsable antes de iniciar el circuito electrónico.');
            $path = $s->resultado?->ruta_informe_tecnico;
            abort_unless($path && Storage::disk('local')->exists($path), 409, 'Genere primero el informe técnico.');
            $e = DecanatoExpediente::create(['solicitud_id' => $s->id, 'facultad_id' => $s->carrera->facultad_id, 'secretaria_id' => $s->secretaria_id]);
            $prepared = $s->documentosGenerados()->where('tipo', 'informe')->orderByDesc('version')->first();
            if ($prepared) {
                $prepared->update(['expediente_id' => $e->id]);
            } else {
                $e->documentos()->create(['tipo' => 'informe', 'version' => 1, 'autor_id' => $coordinator->id, 'ruta_pdf' => $path, 'sha256' => hash('sha256', Storage::disk('local')->get($path))]);
            }
            $this->event($e, $coordinator, 'informe_pendiente_firma', 'Informe técnico preparado. Pendiente de firma electrónica verificable del Coordinador.');

            return $e;
        });
    }

    public function latest(DecanatoExpediente $e, string $type): ExpedienteDocumento
    {
        return $e->documentos()->where('tipo', $type)->orderByDesc('version')->firstOrFail();
    }

    public function signedPath(ExpedienteDocumento $doc): string
    {
        if ($doc->demostracion_autorizada_at) {
            return app(DemonstrationSignatureService::class)->path($doc);
        }
        abort_unless($doc->firma_verificada_at && $doc->firmante_id && $doc->ruta_firmado && $doc->firma_sha256, 409, 'El documento requiere una firma electrónica verificada.');
        abort_unless(Storage::disk('local')->exists($doc->ruta_firmado) && hash_equals($doc->firma_sha256, hash('sha256', Storage::disk('local')->get($doc->ruta_firmado))), 409, 'No se pudo comprobar la integridad del documento firmado.');

        return $doc->ruta_firmado;
    }

    /** Entrada interna para el adaptador de firma; no acepta indicadores de firma del navegador. */
    public function acceptSignedPdf(User $signer, int $documentId, string $signedPath, ?SignedPdfVerifier $verifier = null): ExpedienteDocumento
    {
        abort_unless($signer->cuenta_activa, 403, 'La cuenta firmante debe estar activa.');

        return DB::transaction(function () use ($signer, $documentId, $signedPath, $verifier) {
            $signer = User::lockForUpdate()->findOrFail($signer->id);
            abort_unless($signer->cuenta_activa, 403, 'La cuenta firmante debe estar activa.');
            $initial = ExpedienteDocumento::findOrFail($documentId);
            $e = $this->owned($signer, $initial->expediente->solicitud_id, true);
            $doc = $this->latest($e, $initial->tipo);
            abort_unless($doc->id === $documentId && ! $doc->demostracion_autorizada_at && ! $doc->firma_verificada_at, 409, 'La versión ya fue firmada o sustituida.');
            $report = $doc->tipo === 'informe';
            abort_unless($report ? ($signer->hasRole('coordinador') && $e->estado === 'informe_pendiente_firma') : ($signer->hasRole('decano') && $e->estado === 'resolucion_enviada'), 409, 'La versión no está disponible para su firma.');
            abort_unless($doc->ruta_pdf && Storage::disk('local')->exists($doc->ruta_pdf), 409, 'Debe generarse el PDF definitivo antes de firmar.');
            abort_unless($doc->sha256 && hash_equals($doc->sha256, hash('sha256', Storage::disk('local')->get($doc->ruta_pdf))), 409, 'El PDF original cambió después de prepararlo. Genere una nueva versión.');
            abort_unless(str_starts_with($signedPath, 'firmas-entrada/') && ! str_contains($signedPath, '..') && Storage::disk('local')->exists($signedPath), 422, 'Archivo de firma no disponible.');
            $bytes = Storage::disk('local')->get($signedPath);
            abort_unless(str_starts_with($bytes, '%PDF-'), 422, 'El documento firmado debe ser un PDF.');
            $evidence = ($verifier ?? $this->verifier)->verify(Storage::disk('local')->path($signedPath), Storage::disk('local')->path($doc->ruta_pdf), $signer);
            abort_unless(filled($evidence['certificate_fingerprint'] ?? null) && filled($evidence['signed_at'] ?? null) && filled($evidence['provider'] ?? null) && hash_equals(hash('sha256', $bytes), $evidence['verified_hash'] ?? ''), 422, 'La verificación no acredita el documento y firmante esperados.');
            $stored = 'expedientes-firmados/'.$doc->id.'-'.Str::uuid().'.pdf';
            abort_unless(Storage::disk('local')->put($stored, $bytes), 500, 'No se pudo conservar el documento firmado.');
            $doc->update(['ruta_firmado' => $stored, 'firma_sha256' => hash('sha256', $bytes), 'firmante_id' => $signer->id, 'firma_verificada_at' => now(), 'firma_evidencia' => $evidence]);
            if (! $report) {
                $this->event($e, $signer, 'resolucion_firmada', 'Resolución firmada electrónicamente por el Decano. Disponible en Secretaría.');
            } else {
                $this->event($e, $signer, null, 'Firma electrónica del informe verificada. Versión '.$doc->version.'.');
            }

            return $doc->refresh();
        });
    }

    public function sendReport(User $actor, int $id): void
    {
        DB::transaction(function () use ($actor, $id) {
            $e = $this->owned($actor, $id, true);
            abort_unless($actor->hasRole('coordinador') && $e->estado === 'informe_pendiente_firma', 409);
            $doc = $this->latest($e, 'informe');
            abort_if($doc->version < $e->informe_version_minima, 409, 'El informe fue devuelto. Genere y firme una nueva versión.');
            $this->signedPath($doc);
            abort_unless(($doc->firmante_id === $actor->id || (app(DemonstrationSignatureService::class)->completed($doc) && $doc->demostracion_usuario_id === $actor->id)), 409, 'El informe debe estar firmado por el Coordinador responsable.');
            $available = app(SecretaryService::class)->secretariesForCareers([$e->solicitud->carrera_id])->lockForUpdate()->exists();
            abort_unless($available, 409, 'No hay una Secretaría activa y autorizada para recibir el informe de esta carrera.');
            $e->update(['informe_enviado_at' => now()]);
            $doc->update(['remitido_at' => now()]);
            $this->event($e, $actor, 'informe_enviado', 'Informe técnico firmado enviado electrónicamente a Secretaría del Decanato.');
        });
    }

    public function receiveReport(User $actor, int $id): void
    {
        DB::transaction(function () use ($actor, $id) {
            $e = $this->owned($actor, $id, true);
            abort_unless($actor->hasRole('secretaria'), 403);
            if ($e->informe_recibido_at) {
                return;
            }
            abort_unless($e->estado === 'informe_enviado', 409);
            $this->signedPath($this->latest($e, 'informe'));
            $e->update(['informe_recibido_at' => now()]);
            $this->event($e, $actor, 'informe_recibido', 'Secretaría confirmó electrónicamente la recepción del informe firmado.');
        });
    }

    public function council(User $actor, int $id, array $data): void
    {
        DB::transaction(function () use ($actor, $id, $data) {
            $e = $this->owned($actor, $id, true);
            abort_unless($actor->hasRole('secretaria') && in_array($e->estado, ['informe_recibido', 'resolucion_borrador', 'resolucion_devuelta'], true), 409, 'No se puede cambiar la decisión en esta etapa.');
            abort_if($e->documentos()->where('tipo', 'resolucion')->whereNotNull('firma_verificada_at')->exists(), 409, 'Una decisión respaldada por resolución firmada requiere un procedimiento de rectificación.');
            $e->update(['consejo_resultado' => $data['resultado'], 'consejo_fecha' => $data['fecha'], 'consejo_referencia' => $data['referencia']]);
            $this->event($e, $actor, null, 'Decisión oficial del Consejo registrada: '.$data['resultado'].'. Referencia: '.$data['referencia'].'.');
        });
    }

    public function saveResolution(User $actor, int $id, array $data): ExpedienteDocumento
    {
        return DB::transaction(function () use ($actor, $id, $data) {
            $e = $this->owned($actor, $id, true);
            abort_unless($actor->hasRole('secretaria') && in_array($e->estado, ['informe_recibido', 'resolucion_borrador', 'resolucion_devuelta'], true), 409, 'La resolución no está disponible para edición.');
            abort_unless($e->consejo_resultado && $e->consejo_referencia, 409, 'Registre primero la decisión oficial del Consejo.');
            $e->update(['secretaria_id' => $actor->id]);
            $version = (int) $e->documentos()->where('tipo', 'resolucion')->max('version') + 1;
            $template = isset($data['plantilla_id']) ? app(AcademicDocumentService::class)->templates($e->solicitud, 'resolucion')->findOrFail($data['plantilla_id']) : null;
            $doc = $e->documentos()->create(['plantilla_id' => $template?->id, 'tipo' => 'resolucion', 'version' => $version, 'autor_id' => $actor->id, 'contenido' => [...$data, 'resultado_oficial' => $e->consejo_resultado, 'consejo_fecha' => $e->consejo_fecha->toDateString(), 'consejo_referencia' => $e->consejo_referencia, 'plantilla_provisional' => $template === null, 'plantilla_version' => $template?->version]]);
            $path = 'resoluciones-borradores/'.$doc->id.'-'.Str::uuid().'.pdf';
            abort_unless(Storage::disk('local')->put($path, $template ? app(InstitutionalTemplateService::class)->render($template, app(InstitutionalTemplateService::class)->data($e->solicitud, $data), app(InstitutionalTemplateService::class)->rows($e->solicitud)) : app(AcademicReportPdf::class)->renderResolution($e, $doc->contenido)), 500, 'No se pudo generar la vista previa.');
            $doc->update(['ruta_pdf' => $path, 'sha256' => hash('sha256', Storage::disk('local')->get($path))]);
            $this->event($e, $actor, 'resolucion_borrador', 'Borrador de resolución guardado. Versión '.$version.'. Plantilla provisional.');

            return $doc;
        });
    }

    public function generateResolution(User $actor, int $id): ExpedienteDocumento
    {
        return DB::transaction(function () use ($actor, $id): ExpedienteDocumento {
            $e = $this->owned($actor, $id, true);
            abort_unless($actor->hasRole('secretaria') && in_array($e->estado, ['informe_recibido', 'resolucion_borrador', 'resolucion_devuelta'], true), 409, 'Confirme la recepción del informe antes de generar la resolución.');
            $report = $this->latest($e, 'informe');
            $this->signedPath($report);
            $result = $e->solicitud->resultado;
            abort_unless($result && in_array($result->conclusion_general, ['total', 'parcial', 'rechazada'], true), 409, 'Falta el resultado del análisis académico.');
            $existing = $e->documentos()->where('tipo', 'resolucion')->orderByDesc('version')->first();
            if ($e->estado === 'resolucion_borrador' && ($existing?->contenido['generada_automaticamente'] ?? false)) {
                $this->assertResolutionCurrent($e, $existing);

                return $existing;
            }
            $template = app(AcademicDocumentService::class)->templates($e->solicitud, 'resolucion')->first();
            $e->update(['secretaria_id' => $actor->id]);
            $version = (int) $e->documentos()->where('tipo', 'resolucion')->max('version') + 1;
            $outcome = $e->consejo_resultado ?? ($result->conclusion_general === 'rechazada' ? 'rechazado' : 'aprobado');
            $data = [
                'numero' => 'RES-'.now('America/Guayaquil')->year.'-EXP-'.$id.'-V'.$version,
                'antecedentes' => 'Solicitud de '.($e->solicitud->isRecognition() ? 'reconocimiento' : 'homologación').' de '.$e->solicitud->estudiante->nombres_completos.', identificación '.$e->solicitud->estudiante->cedula.', carrera de destino '.$e->solicitud->carrera->nombre.'. Informe técnico versión '.$report->version.' emitido por la Coordinación responsable.',
                'fundamentos' => 'La resolución se sustenta en el informe técnico y las equivalencias registradas en el expediente. Resultado académico: '.$result->conclusion_general.'. Créditos reconocidos: '.$result->total_creditos_reconocidos.'. Cobertura: '.($result->porcentaje_cobertura ?? 0).'%.',
                'disposiciones' => ($outcome === 'aprobado' ? 'Reconocer las asignaturas y créditos detallados en el informe técnico.' : ($outcome === 'rechazado' ? 'No conceder el trámite conforme al resultado documentado.' : 'Devolver el expediente para revisión conforme a la decisión registrada.')).' Remitir la resolución al Decano de la facultad para revisión y firma; posteriormente, a Secretaría y al Coordinador para finalizar el proceso.',
                'generada_automaticamente' => true, 'informe_id' => $report->id, 'informe_sha256' => $report->sha256,
                'resultado_academico' => $result->conclusion_general, 'resultado_oficial' => $outcome,
                'fecha_generacion' => now('America/Guayaquil')->toDateString(),
                'origen_decision' => $e->consejo_resultado ? 'consejo' : 'informe_tecnico',
                'consejo_referencia' => $e->consejo_referencia, 'consejo_fecha' => $e->consejo_fecha?->toDateString(),
                'plantilla_provisional' => $template === null, 'plantilla_version' => $template?->version,
            ];
            $bytes = $template
                ? app(InstitutionalTemplateService::class)->render($template, [...app(InstitutionalTemplateService::class)->data($e->solicitud, $data), 'resultado_oficial' => $outcome], app(InstitutionalTemplateService::class)->rows($e->solicitud))
                : app(AcademicReportPdf::class)->renderResolution($e, $data);
            $path = 'resoluciones-borradores/'.$id.'-'.Str::uuid().'.pdf';
            abort_unless(Storage::disk('local')->put($path, $bytes), 500, 'No se pudo generar la resolución.');
            $doc = $e->documentos()->create(['plantilla_id' => $template?->id, 'tipo' => 'resolucion', 'version' => $version, 'autor_id' => $actor->id, 'contenido' => $data, 'ruta_pdf' => $path, 'sha256' => hash('sha256', $bytes)]);
            $this->event($e, $actor, 'resolucion_borrador', 'Resolución generada automáticamente desde el informe técnico. Versión '.$version.'. Pendiente de revisión y firma del Decano.');

            return $doc;
        });
    }

    public function assertResolutionCurrent(DecanatoExpediente $e, ExpedienteDocumento $doc): void
    {
        if ($doc->contenido['generada_automaticamente'] ?? false) {
            $report = $this->latest($e, 'informe');
            $this->signedPath($report);
            abort_unless(($doc->contenido['informe_id'] ?? null) === $report->id && ($doc->contenido['informe_sha256'] ?? null) === $report->sha256 && ($doc->contenido['resultado_academico'] ?? null) === $e->solicitud->resultado?->conclusion_general, 409, 'El informe cambió. Genere una nueva resolución.');
            if (($doc->contenido['origen_decision'] ?? null) !== 'consejo') {
                abort_if($e->consejo_resultado !== null, 409, 'Se registró una decisión posterior. Genere una nueva resolución.');

                return;
            }
        }
        abort_unless(($doc->contenido['resultado_oficial'] ?? null) === $e->consejo_resultado && ($doc->contenido['consejo_referencia'] ?? null) === $e->consejo_referencia && ($doc->contenido['consejo_fecha'] ?? null) === $e->consejo_fecha?->toDateString(), 409, 'La decisión registrada cambió. Genere una nueva resolución.');
    }

    public function sendResolution(User $actor, int $id, ?int $deanId = null): void
    {
        DB::transaction(function () use ($actor, $id, $deanId) {
            $e = $this->owned($actor, $id, true);
            abort_unless($actor->hasRole('secretaria') && $e->estado === 'resolucion_borrador', 409);
            if ($deanId === null) {
                $deans = User::role('decano')->where('cuenta_activa', true)->whereHas('facultadesDecano', fn ($q) => $q->where('facultades.id', $e->facultad_id)->where('activa', true))->lockForUpdate()->get();
                abort_unless($deans->count() === 1, 422, 'El Administrador debe asignar un único Decano activo a esta facultad.');
                $deanId = $deans->sole()->id;
            }
            $dean = User::lockForUpdate()->findOrFail($deanId);
            abort_unless($dean->cuenta_activa && $dean->hasRole('decano') && $dean->facultadesDecano()->whereKey($e->facultad_id)->where('activa', true)->exists(), 422, 'Seleccione un Decano activo de la facultad del expediente.');
            $this->signedPath($this->latest($e, 'informe'));
            $doc = $this->latest($e, 'resolucion');
            $this->assertResolutionCurrent($e, $doc);
            $e->update(['decano_id' => $dean->id]);
            $doc->update(['remitido_at' => now()]);
            $this->event($e, $actor, 'resolucion_enviada', 'Informe firmado y resolución versión '.$doc->version.' remitidos al Decano para revisión y firma.');
        });
    }

    public function returnResolution(User $actor, int $id, string $reason): void
    {
        DB::transaction(function () use ($actor, $id, $reason) {
            $e = $this->owned($actor, $id, true);
            abort_unless($actor->hasRole('decano') && $e->estado === 'resolucion_enviada', 409);
            abort_if($this->latest($e, 'resolucion')->firma_verificada_at !== null, 409, 'Una resolución firmada no se devuelve para editar.');
            $this->event($e, $actor, 'resolucion_devuelta', 'El Decano devolvió la resolución para corrección: '.$reason);
        });
    }

    public function remitFinal(User $actor, int $id): void
    {
        DB::transaction(function () use ($actor, $id) {
            $e = $this->owned($actor, $id, true);
            abort_unless($actor->hasRole('secretaria') && $e->estado === 'resolucion_firmada', 409, 'Se requiere la resolución firmada por el Decano.');
            $this->signedPath($this->latest($e, 'informe'));
            $resolution = $this->latest($e, 'resolucion');
            $this->signedPath($resolution);
            $this->assertResolutionCurrent($e, $resolution);
            $generatedSignedResolution = ($resolution->contenido['generada_automaticamente'] ?? false) && $resolution->firma_verificada_at && ($resolution->firma_evidencia['provider'] ?? null) === 'pyHanko-0.36.0-registered-certificate';
            abort_if(($resolution->contenido['plantilla_provisional'] ?? true) && ! app(DemonstrationSignatureService::class)->completed($resolution) && ! $generatedSignedResolution, 409, 'La plantilla de resolución aún es provisional. Valide el formato institucional antes de la remisión final.');
            abort_unless(($resolution->firmante_id === $e->decano_id || (app(DemonstrationSignatureService::class)->completed($resolution) && $resolution->demostracion_usuario_id === $e->decano_id)), 409, 'La resolución no está firmada por el Decano responsable.');
            $e->update(['remision_final_at' => now(), 'estado' => 'documentos_remitidos']);
            $this->event($e, $actor, null, 'Informe técnico y resolución remitidos al Coordinador. Pendiente de recepción y finalización.', 'decanato_documentos_remitidos');
        });
    }

    public function returnReport(User $actor, int $id, string $reason): void
    {
        DB::transaction(function () use ($actor, $id, $reason): void {
            $e = $this->owned($actor, $id, true);
            abort_unless($actor->hasRole('secretaria') && in_array($e->estado, ['informe_enviado', 'informe_recibido'], true), 409);
            abort_if($e->consejo_resultado || $e->documentos()->where('tipo', 'resolucion')->exists(), 409, 'La decisión oficial requiere un procedimiento de rectificación independiente.');
            $e->update(['informe_version_minima' => $this->latest($e, 'informe')->version + 1, 'informe_enviado_at' => null, 'informe_recibido_at' => null]);
            $this->event($e, $actor, 'informe_pendiente_firma', 'Secretaría devuelve el informe para crear y firmar una nueva versión: '.$reason);
        });
    }

    public function rectifyResolution(User $actor, int $id, string $reason): void
    {
        DB::transaction(function () use ($actor, $id, $reason): void {
            $e = $this->owned($actor, $id, true);
            abort_unless($actor->hasRole('secretaria') && $e->estado === 'resolucion_firmada' && ! $e->remision_final_at, 409, 'Los documentos ya remitidos requieren un procedimiento institucional de rectificación.');
            $this->event($e, $actor, 'resolucion_devuelta', 'Se solicita una nueva versión de la resolución. La versión firmada anterior se conserva íntegra. Motivo: '.$reason);
        });
    }

    public function receiveFinal(User $actor, int $id): void
    {
        DB::transaction(function () use ($actor, $id) {
            $e = $this->owned($actor, $id, true);
            abort_unless($actor->hasRole('coordinador') && $e->remision_final_at, 409);
            if ($e->coordinador_recibido_at) {
                return;
            }
            $e->update(['coordinador_recibido_at' => now()]);
            $this->signedPath($this->latest($e, 'informe'));
            $resolution = $this->latest($e, 'resolucion');
            $this->signedPath($resolution);
            $this->assertResolutionCurrent($e, $resolution);
            $e->solicitud->update(['cerrado_at' => now()]);
            $this->event($e, $actor, null, 'El Coordinador confirmó los documentos finales y dio por terminado el proceso.', 'terminado');
            if (! app(DemonstrationSignatureService::class)->caseHasDemo($id)) {
                $outcome = $resolution->contenido['resultado_oficial'] ?? $e->consejo_resultado;
                $e->solicitud->estudiante->notify(new SolicitudActivityNotification($id, 'resultado_oficial', 'Tu proceso de '.($e->solicitud->isRecognition() ? 'reconocimiento' : 'homologación').' ha terminado. Resultado: '.($outcome === 'rechazado' ? 'rechazo' : ($outcome === 'aprobado' ? 'aprobación' : 'devolución para revisión')).'. El informe técnico y la resolución están disponibles.', null, true));
            }
        });
    }

    private function event(DecanatoExpediente $e, User $actor, ?string $state, string $message, ?string $parentState = null): void
    {
        if ($state) {
            $e->update(['estado' => $state]);
            $parentState = 'decanato_'.$state;
        }
        if (app(DemonstrationSignatureService::class)->caseHasDemo($e->solicitud_id)) {
            $message = '[Demostración sin firma criptográfica] '.str_replace(['firmados', 'firmado', 'firmada'], ['autorizados', 'autorizado', 'autorizada'], $message);
        }
        DB::table('movimientos_expediente')->insert(['solicitud_id' => $e->solicitud_id, 'usuario_id' => $actor->id, 'tipo' => 'decanato', 'observacion' => $message, 'created_at' => now(), 'updated_at' => now()]);
        $recipients = match ($state) {
            'informe_enviado', 'resolucion_devuelta', 'resolucion_firmada' => app(SecretaryService::class)->secretariesForCareers([$e->solicitud->carrera_id])->pluck('id')->all(),
            'informe_recibido', 'informe_pendiente_firma' => [$e->solicitud->coordinador_id],
            'resolucion_enviada' => [$e->decano_id],
            default => in_array($parentState, ['cerrado', 'decanato_documentos_remitidos'], true) ? [$e->solicitud->coordinador_id] : [],
        };
        foreach (array_unique(array_filter($recipients)) as $recipientId) {
            if ($recipientId === $actor->id) {
                continue;
            }
            User::findOrFail($recipientId)->notify(new SolicitudActivityNotification($e->solicitud_id, $state ?? 'remision_final', $message, 'decanato/'.$e->solicitud_id, true));
        }
        if ($parentState) {
            $s = $e->solicitud;
            $previous = $s->ultimoHistorialEstado()->with('estadoSolicitud')->first()?->estadoSolicitud?->nombre;
            $s->historialEstados()->create(['estado_solicitud_id' => EstadoSolicitud::where('nombre', $parentState)->firstOrFail()->id, 'usuario_responsable_id' => $actor->id, 'etapa_origen' => $previous, 'observacion' => $message]);
        }
    }
}
