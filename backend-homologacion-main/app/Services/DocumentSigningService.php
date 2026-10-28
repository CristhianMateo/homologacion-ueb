<?php

namespace App\Services;

use App\Contracts\SignedPdfVerifier;
use App\Models\EstadoSolicitud;
use App\Models\ExpedienteDocumento;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DocumentSigningService
{
    public function owned(User $user, int $document, bool $forSigning = true, bool $forDemonstration = false, bool $forRegisteredCertificate = false): ExpedienteDocumento
    {
        abort_unless($user->cuenta_activa && ! $user->must_change_password, 403, 'La cuenta debe estar activa y tener una contraseña definitiva.');
        $doc = ExpedienteDocumento::whereHas('solicitud', function ($query) use ($user): void {
            if ($user->hasRole('coordinador')) {
                $query->where('coordinador_id', $user->id);
            } elseif ($user->hasRole('decano')) {
                $query->whereHas('decanatoExpediente', fn ($e) => $e->where('decano_id', $user->id)->whereIn('facultad_id', $user->facultadesDecano()->where('activa', true)->pluck('facultades.id')));
            } else {
                abort(403);
            }
        })->findOrFail($document);
        abort_unless($doc->tipo === ($user->hasRole('decano') ? 'resolucion' : 'informe'), 403, 'Tu rol no puede firmar este tipo de documento.');
        if (! $forSigning) {
            return $doc;
        }
        abort_unless(! $doc->demostracion_autorizada_at && ! $doc->firma_verificada_at && $doc->solicitud->documentosGenerados()->where('tipo', $doc->tipo)->max('version') === $doc->version, 409, 'La versión ya fue firmada o sustituida.');
        if ($doc->expediente_id) {
            abort_unless($doc->expediente->estado === ($doc->tipo === 'informe' ? 'informe_pendiente_firma' : 'resolucion_enviada'), 409, 'El documento no está en una etapa que permita firmarlo.');
        } else {
            abort_unless($doc->solicitud->isRecognition() && $doc->tipo === 'informe', 409);
        }
        $generatedDemoReport = ($forRegisteredCertificate || ($forDemonstration && app(DemonstrationSignatureService::class)->enabledFor($user->id)))
            && $doc->tipo === 'informe'
            && $doc->plantilla_id === null
            && $doc->autor_id === $user->id
            && filled($doc->ruta_pdf)
            && $doc->solicitud->resultado?->ruta_informe_tecnico === $doc->ruta_pdf
            && in_array(app(SolicitudWorkflowService::class)->currentState($doc->solicitud), ['informe_pendiente_firma', 'decanato_informe_pendiente_firma'], true);
        $generatedDemoResolution = ($forRegisteredCertificate || ($forDemonstration && app(DemonstrationSignatureService::class)->enabledFor($user->id)))
            && $doc->tipo === 'resolucion'
            && $doc->plantilla_id === null
            && ($doc->contenido['generada_automaticamente'] ?? false)
            && $doc->autor_id === $doc->expediente?->secretaria_id;
        if ($generatedDemoResolution) {
            app(DecanatoWorkflowService::class)->assertResolutionCurrent($doc->expediente, $doc);
        }
        abort_unless($generatedDemoReport || $generatedDemoResolution || ($doc->plantilla_id && $doc->plantilla?->validado_at && ! ($doc->contenido['plantilla_provisional'] ?? true)), 409, 'Genera el documento con una plantilla institucional validada antes de firmar.');

        return $doc;
    }

    public function original(ExpedienteDocumento $doc): string
    {
        $disk = Storage::disk('local');
        abort_unless($doc->ruta_pdf && $disk->exists($doc->ruta_pdf), 409, 'El PDF original no está disponible. Genera una nueva versión.');
        $bytes = $disk->get($doc->ruta_pdf);
        abort_unless($doc->sha256 && hash_equals($doc->sha256, hash('sha256', $bytes)), 409, 'El documento original cambió. Genera una nueva versión.');

        return $bytes;
    }

    public function accept(User $user, ExpedienteDocumento $doc, string $path, SignedPdfVerifier $verifier): void
    {
        abort_if($doc->demostracion_autorizada_at, 409, 'Crea una nueva versión para firmarla realmente.');
        if ($doc->expediente_id) {
            app(DecanatoWorkflowService::class)->acceptSignedPdf($user, $doc->id, $path, $verifier);

            return;
        }
        DB::transaction(function () use ($user, $doc, $path, $verifier): void {
            $user = User::lockForUpdate()->findOrFail($user->id);
            $s = $doc->solicitud()->lockForUpdate()->firstOrFail();
            $locked = $this->owned($user, $doc->id, forRegisteredCertificate: $verifier instanceof RegisteredCertificatePdfVerifier);
            $this->original($locked);
            $disk = Storage::disk('local');
            $bytes = $disk->get($path);
            $evidence = $verifier->verify($disk->path($path), $disk->path($locked->ruta_pdf), $user);
            abort_unless(filled($evidence['certificate_fingerprint'] ?? null) && filled($evidence['signed_at'] ?? null) && hash_equals(hash('sha256', $bytes), $evidence['verified_hash'] ?? ''), 422, 'No se pudo acreditar el PDF y firmante esperados.');
            $stored = 'expedientes-firmados/'.Str::uuid().'.pdf';
            abort_unless($disk->put($stored, $bytes), 500);
            $locked->update(['ruta_firmado' => $stored, 'firma_sha256' => $evidence['verified_hash'], 'firma_evidencia' => $evidence, 'firmante_id' => $user->id, 'firma_verificada_at' => now()]);
            $s->historialEstados()->create(['estado_solicitud_id' => EstadoSolicitud::where('nombre', 'terminado')->value('id'), 'usuario_responsable_id' => $user->id, 'observacion' => 'Informe de Reconocimiento firmado y verificado. Disponible para el estudiante.']);
            DB::table('movimientos_expediente')->insert(['solicitud_id' => $s->id, 'usuario_id' => $user->id, 'tipo' => 'firma', 'observacion' => 'Firma del informe de Reconocimiento verificada. Versión '.$locked->version.'.', 'created_at' => now(), 'updated_at' => now()]);
        });
    }
}
