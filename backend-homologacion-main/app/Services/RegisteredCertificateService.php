<?php

namespace App\Services;

use App\Models\DocumentSignatureRecord;
use App\Models\ExpedienteDocumento;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class RegisteredCertificateService
{
    private function locked(User $user, Closure $operation): mixed
    {
        try {
            return Cache::lock('user-signing-certificate:'.$user->id, 180)->block(5, $operation);
        } catch (LockTimeoutException) {
            abort(409, 'Hay otra operación de firma en curso. Espera a que termine.');
        }
    }

    private function certificateOperation(User $user, Closure $operation): array
    {
        $key = 'certificate-password-attempts:'.$user->id;
        abort_if(RateLimiter::tooManyAttempts($key, 5), 429, 'Demasiadas contraseñas incorrectas. Intenta nuevamente en 15 minutos.');
        try {
            $result = $operation();
            RateLimiter::clear($key);

            return $result;
        } catch (HttpResponseException $exception) {
            if (($exception->getResponse()->getData(true)['code'] ?? null) === 'SIGN_CERTIFICATE_OPEN_FAILED') {
                RateLimiter::hit($key, 900);
            }
            throw $exception;
        }
    }

    public function sign(User $user, int $documentId, UploadedFile $file, #[\SensitiveParameter] array $data): ExpedienteDocumento
    {
        return $this->locked($user, function () use ($user, $documentId, $file, $data): ExpedienteDocumento {
            try {
                return Cache::lock('document-signature:'.$documentId, 180)->block(5, function () use ($user, $documentId, $file, $data): ExpedienteDocumento {
                    $signing = app(DocumentSigningService::class);
                    $doc = $signing->owned($user, $documentId, forRegisteredCertificate: true);
                    abort_unless($doc->version === (int) $data['version'] && hash_equals((string) $doc->sha256, $data['sha256']), 409, 'El documento cambió. Previsualiza la versión actual antes de firmar.');
                    $signing->original($doc);
                    $disk = Storage::disk('local');
                    $uuid = (string) Str::uuid();
                    $path = 'firmas-entrada/'.$uuid.'.pdf';
                    $disk->makeDirectory('firmas-entrada');
                    $persistedPath = null;
                    try {
                        $evidence = $this->certificateOperation($user, fn () => app(PyHankoSignedPdfVerifier::class)->execute([
                            'action' => 'sign_registered', 'original' => $disk->path($doc->ruta_pdf), 'output' => $disk->path($path),
                            'certificate' => base64_encode(file_get_contents($file->getRealPath())), 'password' => $data['certificado_password'],
                            'position' => $data['posicion'],
                            ...($doc->tipo === 'informe' && $doc->solicitud->circuito_electronico ? ['second_position' => $data['segunda_posicion']] : []),
                            'verification_url' => route('signature-verifications.show', $uuid),
                        ]));

                        return DB::transaction(function () use ($signing, $user, $doc, $path, $evidence, $uuid, $data, &$persistedPath): ExpedienteDocumento {
                            $signing->accept($user, $doc, $path, app(RegisteredCertificatePdfVerifier::class));
                            $signed = $doc->fresh();
                            $persistedPath = $signed->ruta_firmado;
                            DocumentSignatureRecord::create([
                                'verification_id' => $uuid, 'expediente_documento_id' => $signed->id, 'user_id' => $user->id,
                                'titular' => $evidence['certificate_details']['titular'], 'emisor' => $evidence['certificate_details']['emisor'], 'serial' => $evidence['certificate_details']['serial'],
                                'huella_sha256' => $evidence['certificate_fingerprint'], 'hash_sha256' => $signed->firma_sha256,
                                'estado' => $signed->firma_evidencia['verification_status'], 'firmado_at' => $signed->firma_verificada_at,
                                'reporte' => $signed->firma_evidencia,
                            ]);

                            if (! empty($data['enviar'])) {
                                abort_unless($signed->expediente_id && $signed->tipo === 'informe' && $user->hasRole('coordinador'), 422, 'Este documento no tiene una remisión de informe a Secretaría.');
                                app(DecanatoWorkflowService::class)->sendReport($user, $signed->solicitud_id);
                            }

                            return $signed->fresh();
                        });
                    } catch (\Throwable $exception) {
                        if ($persistedPath) {
                            $disk->delete($persistedPath);
                        }
                        throw $exception;
                    } finally {
                        $disk->delete($path);
                    }
                });
            } catch (LockTimeoutException) {
                abort(409, 'El documento ya se está firmando. Espera a que termine.');
            }
        });
    }
}
