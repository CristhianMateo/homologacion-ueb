<?php

namespace App\Services;

use App\Contracts\SignedPdfVerifier;
use App\Models\User;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;

class PyHankoSignedPdfVerifier implements SignedPdfVerifier
{
    public function available(): bool
    {
        return app(SignatureTrustService::class)->status()['available'];
    }

    public function execute(#[\SensitiveParameter] array $payload): array
    {
        $inspection = in_array($payload['action'] ?? '', ['inspect_external_signature', 'inspect_certificate', 'sign_registered', 'verify_registered'], true);
        abort_unless($inspection ? is_file((string) config('signatures.python')) : $this->available(), 503, 'La firma requiere configurar el motor PDF y los datos de validación.');
        $paths = $inspection ? [] : app(SignatureTrustService::class)->paths();
        if (in_array($payload['action'] ?? '', ['sign_registered', 'verify_registered'], true)) {
            $trust = app(SignatureTrustService::class)->paths();
            $configuredRoots = (string) config('signatures.trust_roots');
            $bundledRoots = resource_path('signing/trust/securitydata-ca2.pem');
            $rootPath = $trust['roots'] ?? (is_file($configuredRoots) && is_readable($configuredRoots) ? $configuredRoots : $bundledRoots);
            $paths = is_file($rootPath) && is_readable($rootPath) ? ['roots' => $rootPath] : [];
        }
        $payload = [...$payload, ...$paths];
        $result = Process::env(config('signatures.process_environment', []))->timeout((int) config('signatures.timeout'))->input(json_encode($payload, JSON_THROW_ON_ERROR))->run([config('signatures.python'), resource_path('signing/pdf_signing.py')]);
        $data = json_decode($result->output(), true);
        if (! $result->successful() || ! ($data['ok'] ?? false)) {
            $messages = [
                'SIGN_POSITION_INVALID' => 'La posición de la firma no cabe en la página seleccionada. Coloca el sello dentro del documento.',
                'SIGN_CERTIFICATE_OPEN_FAILED' => 'No se pudo abrir el archivo .p12/.pfx. Comprueba la contraseña del archivo de firma y que el archivo no esté dañado.',
                'SIGN_IDENTITY_MISMATCH' => 'La cédula o pasaporte del certificado no coincide con la identificación de la cuenta que está firmando. Revisa el titular del archivo y los datos de tu cuenta.',
                'SIGN_IDENTITY_UNREADABLE' => 'No se pudo obtener una identificación única del titular en el certificado. Debe revisarse la compatibilidad de sus campos con la entidad emisora.',
                'SIGN_CERTIFICATE_EXPIRED' => 'El certificado o una autoridad de su cadena está vencido. Revisa la vigencia de tu firma y actualiza la cadena de confianza.',
                'SIGN_CERTIFICATE_NOT_YET_VALID' => 'El certificado todavía no está vigente. Comprueba sus fechas y la fecha del servidor.',
                'SIGN_CERTIFICATE_REVOKED' => 'El certificado o una autoridad de su cadena figura revocado. No se puede utilizar para firmar.',
                'SIGN_REVOCATION_UNAVAILABLE' => 'No hay información de revocación vigente suficiente para esta cadena. Actualiza las revocaciones desde Administración → Firma electrónica.',
                'SIGN_CHAIN_UNTRUSTED' => 'La cadena emisora de este certificado no está configurada o está incompleta. Deben cargarse las autoridades y revocaciones que corresponden a la entidad emisora de tu archivo.',
                'SIGN_CERTIFICATE_INVALID' => 'El certificado no superó la validación de confianza, vigencia o uso permitido. Revisa su cadena de certificación.',
                'SIGN_PDF_INTEGRITY' => 'El PDF firmado no coincide íntegramente con esta versión. Genera una nueva versión del documento.',
                'SIGN_PDF_CREATION_ERROR' => 'El certificado se abrió, pero el motor no pudo incorporarlo al PDF. Debe revisarse la compatibilidad del certificado y del documento.',
                'SIGN_PDF_VERIFICATION_ERROR' => 'El PDF se generó, pero no superó la comprobación final de la firma. El documento permanece sin firmar.',
                'SIGN_ENGINE_FAILURE' => 'El motor no pudo completar la firma. Informa al Administrador el código SIGN_ENGINE_FAILURE para revisar la compatibilidad del certificado y el PDF.',
            ];
            $code = isset($messages[$data['error_code'] ?? '']) ? $data['error_code'] : 'SIGN_ENGINE_FAILURE';
            $type = (string) ($data['exception_type'] ?? '');
            $stage = (string) ($data['stage'] ?? '');
            Log::warning('No se completó la firma electrónica.', ['error_code' => $code, 'exception_type' => preg_match('/^[A-Za-z_]{1,80}$/D', $type) ? $type : 'UnknownError', 'stage' => in_array($stage, ['certificate', 'identity', 'chain', 'pdf_sign', 'pdf_verify'], true) ? $stage : 'unknown']);
            if ($code === 'SIGN_IDENTITY_UNREADABLE' && is_array($data['identity_structure'] ?? null)) {
                $reason = $data['identity_structure']['reason'] ?? null;
                $structure = ['reason' => in_array($reason, ['encoding', 'conflicting', 'missing'], true) ? $reason : 'unknown'];
                foreach (['subject_oids', 'extension_oids', 'alternative_oids'] as $key) {
                    $oids = $data['identity_structure'][$key] ?? [];
                    $structure[$key] = is_array($oids) ? array_values(array_filter(array_slice($oids, 0, 40), fn ($oid) => is_string($oid) && preg_match('/^[0-9]+(?:\.[0-9]+){1,25}$/D', $oid) && strlen($oid) <= 150)) : [];
                }
                Log::warning('Estructura de identificación del certificado sin valores personales.', $structure);
            }
            $message = $messages[$code];
            $comparison = $data['identity_comparison'] ?? null;
            if ($code === 'SIGN_IDENTITY_MISMATCH' && is_array($comparison)) {
                $account = $comparison['account'] ?? '';
                $certificate = $comparison['certificate'] ?? '';
                $sources = ['securitydata' => 'identificación Security Data', 'lazzate' => 'identificación Lazzate / eNext', 'documented_holder' => 'identificación del titular', 'subject_serial_number' => 'número de serie del titular'];
                $source = $sources[$comparison['source'] ?? ''] ?? null;
                if (is_string($account) && is_string($certificate) && preg_match('/^\*{4}[A-Z0-9]{0,4}$/D', $account) && preg_match('/^\*{4}[A-Z0-9]{0,4}$/D', $certificate) && $source) {
                    $message .= ' Cuenta: '.$account.'. Identificador leído del archivo: '.$certificate.' ('.$source.').';
                }
            }
            throw new HttpResponseException(response()->json(['success' => false, 'message' => $message, 'code' => $code], 422));
        }

        return $data['evidence'];
    }

    public function verify(string $signedPath, string $originalPath, User $expectedSigner): array
    {
        return $this->execute(['action' => 'verify', 'signed' => $signedPath, 'original' => $originalPath, 'identity' => $expectedSigner->cedula]);
    }
}
