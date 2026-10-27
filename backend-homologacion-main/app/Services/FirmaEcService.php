<?php

namespace App\Services;

use App\Models\ExpedienteDocumento;
use App\Models\FirmaEcRequest;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class FirmaEcService
{
    public function __construct(private FirmaEcConfiguration $configuration, private DocumentSigningService $documents) {}

    public function current(User $user, int $document): array
    {
        $this->documents->owned($user, $document, false);
        $attempt = FirmaEcRequest::where('documento_id', $document)->where('user_id', $user->id)->orderByRaw("CASE WHEN status = 'completed' THEN 0 WHEN status = 'pending' THEN 1 ELSE 2 END")->latest('created_at')->latest('id')->first();
        if ($attempt && $attempt->status === 'pending' && $attempt->expires_at->isPast()) {
            $attempt->update(['status' => 'expired', 'launch_url' => null]);
        }
        $status = $this->configuration->status();

        return ['available' => $status['available'], 'reason' => $status['reason'], 'environment' => $status['environment'], 'attempt' => $attempt ? $this->present($attempt) : null];
    }

    public function start(User $user, int $document): array
    {
        abort_unless($this->configuration->status()['available'], 503, 'FirmaEC no está listo. El Administrador debe configurar el servicio institucional, sus claves y la URL HTTPS de retorno.');

        return DB::transaction(function () use ($user, $document): array {
            $user = User::lockForUpdate()->findOrFail($user->id);
            $initial = ExpedienteDocumento::findOrFail($document);
            $initial->solicitud()->lockForUpdate()->firstOrFail();
            $doc = $this->documents->owned($user, $document);
            $identity = $user->cedula;
            abort_unless(is_string($identity) && preg_match('/^[A-Za-z0-9]{5,30}$/D', $identity), 409, 'La cuenta necesita una identificación válida del titular del certificado.');
            $bytes = $this->documents->original($doc);
            abort_if(strlen($bytes) > 4 * 1024 * 1024, 422, 'El documento supera el límite de 4 MB para esta integración.');
            $settings = $this->configuration->read();
            $fingerprint = $this->configuration->fingerprint();
            $id = (string) Str::uuid();
            $name = 'ueb-'.$id.'.pdf';
            try {
                $response = Http::connectTimeout(5)->timeout(25)->withoutRedirecting()->withHeaders(['X-API-KEY' => $settings['api_key'], 'Accept' => 'text/plain'])->post(rtrim($settings['service_url'], '/').'/documentos', ['sistema' => $settings['system'], 'cedula' => $identity, 'documentos' => [['nombre' => $name, 'documento' => base64_encode($bytes)]]]);
            } catch (ConnectionException) {
                $this->fail('FIRMAEC_CONNECTION_FAILED', 'No se pudo conectar con el servicio institucional de FirmaEC. No se registró ninguna firma.', 502);
            }
            if ($response->status() === 403 || $response->status() === 401) {
                $this->fail('FIRMAEC_ACCESS_DENIED', 'El servicio FirmaEC rechazó las credenciales o el nombre del sistema. Debe revisarlos el Administrador.', 502);
            }
            if ($response->status() !== 201 || strlen($response->body()) > 16384) {
                $this->fail('FIRMAEC_INVALID_RESPONSE', 'FirmaEC no aceptó el documento o devolvió una respuesta incompatible. El trámite conserva su estado.', 502);
            }
            $token = trim($response->body());
            if (! preg_match('/^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/D', $token)) {
                $this->fail('FIRMAEC_INVALID_RESPONSE', 'FirmaEC no devolvió una autorización válida.', 502);
            }
            $part = explode('.', $token)[1];
            $claims = json_decode(base64_decode(strtr($part, '-_', '+/'), true) ?: '', true);
            if (! is_array($claims) || ! is_int($claims['exp'] ?? null) || $claims['exp'] <= now()->timestamp || ($claims['cedula'] ?? null) !== $identity || ($claims['sistema'] ?? null) !== $settings['system']) {
                $this->fail('FIRMAEC_INVALID_RESPONSE', 'La autorización devuelta por FirmaEC no corresponde al sistema y titular esperados o está vencida.', 502);
            }
            $parameters = ['token' => $token, 'razon' => 'Firma de '.$doc->tipo.' UEB. Versión '.$doc->version];
            if ($settings['environment'] === 'pruebas') {
                $parameters['pre'] = 'true';
            }
            if ($settings['mode'] === 'descentralizada') {
                $parameters['url'] = rtrim($settings['api_url'], '/');
            }
            $url = 'firmaec://'.$settings['system'].'/firmar?'.http_build_query($parameters, '', '&', PHP_QUERY_RFC3986);
            FirmaEcRequest::where('documento_id', $doc->id)->where('status', 'pending')->update(['status' => 'cancelled', 'launch_url' => null]);
            $attempt = new FirmaEcRequest(['documento_id' => $doc->id, 'user_id' => $user->id, 'version' => $doc->version, 'identity' => $identity, 'original_hash' => $doc->sha256, 'configuration_hash' => $fingerprint, 'remote_name' => $name, 'launch_url' => $url, 'expires_at' => now()->setTimestamp(min($claims['exp'], now()->addMinutes(5)->timestamp))]);
            $attempt->id = $id;
            $attempt->save();

            return $this->present($attempt->refresh());
        });
    }

    public function cancel(User $user, int $document, string $attemptId): void
    {
        $this->documents->owned($user, $document, false);
        DB::transaction(function () use ($user, $document, $attemptId): void {
            $attempt = FirmaEcRequest::whereKey($attemptId)->where('documento_id', $document)->where('user_id', $user->id)->lockForUpdate()->firstOrFail();
            if ($attempt->status === 'pending') {
                $attempt->update(['status' => 'cancelled', 'launch_url' => null]);
            }
        });
    }

    /** Called only by the callback controller after authenticating X-API-KEY. */
    public function receive(array $receipt): void
    {
        $path = 'firmas-entrada/firmaec-'.Str::uuid().'.pdf';
        $disk = Storage::disk('local');
        try {
            DB::transaction(function () use ($receipt, $path, $disk): void {
                $initial = FirmaEcRequest::where('remote_name', $receipt['nombreDocumento'])->firstOrFail();
                $user = User::lockForUpdate()->findOrFail($initial->user_id);
                ExpedienteDocumento::findOrFail($initial->documento_id)->solicitud()->lockForUpdate()->firstOrFail();
                $attempt = FirmaEcRequest::whereKey($initial->id)->lockForUpdate()->firstOrFail();
                $bytes = base64_decode($receipt['archivo'], true);
                abort_unless(is_string($bytes) && strlen($bytes) <= 4 * 1024 * 1024 && str_starts_with($bytes, '%PDF-'), 422, 'FirmaEC no devolvió un PDF permitido.');
                $hash = hash('sha256', $bytes);
                if ($attempt->status === 'completed') {
                    abort_unless(hash_equals($attempt->signed_hash, $hash), 409, 'Este intento ya recibió otro documento.');

                    return;
                }
                abort_unless($attempt->status === 'pending' && $attempt->expires_at->isFuture(), 409, 'El intento fue cancelado o caducó. Inicia una nueva firma.');
                abort_unless(hash_equals($attempt->configuration_hash, $this->configuration->fingerprint()), 409, 'La configuración de FirmaEC cambió. Inicia una nueva firma.');
                abort_unless($user->cedula === $attempt->identity && $receipt['cedula'] === $attempt->identity, 409, 'La identificación de la cuenta cambió o no corresponde al intento.');
                $doc = $this->documents->owned($user, $attempt->documento_id);
                abort_unless($doc->version === $attempt->version && hash_equals($doc->sha256, $attempt->original_hash), 409, 'La versión preparada cambió. Revisa el documento e inicia una nueva firma.');
                $this->documents->original($doc);
                abort_unless($disk->put($path, $bytes), 500, 'No se pudo recibir el PDF firmado.');
                $this->documents->accept($user, $doc, $path, new FirmaEcSignedPdfVerifier($receipt, $attempt->id));
                $attempt->update(['status' => 'completed', 'signed_hash' => $hash, 'completed_at' => now(), 'launch_url' => null, 'error_code' => null]);
            });
        } catch (\Throwable $exception) {
            $code = 'FIRMAEC_RECEIPT_REJECTED';
            if ($exception instanceof HttpResponseException) {
                $response = $exception->getResponse();
                $reported = $response instanceof JsonResponse ? $response->getData(true)['code'] ?? '' : '';
                if (is_string($reported) && preg_match('/^SIGN_[A-Z_]{1,50}$/D', $reported)) {
                    $code = $reported;
                }
            }
            FirmaEcRequest::where('remote_name', $receipt['nombreDocumento'])->where('status', 'pending')->update(['status' => 'failed', 'error_code' => $code, 'launch_url' => null]);
            throw $exception;
        } finally {
            $disk->delete($path);
        }
    }

    private function present(FirmaEcRequest $attempt): array
    {
        return ['id' => $attempt->id, 'documento' => $attempt->documento_id, 'version' => $attempt->version, 'status' => $attempt->status, 'expires_at' => $attempt->expires_at->toIso8601String(), 'launch_url' => $attempt->status === 'pending' ? $attempt->launch_url : null, 'error_code' => $attempt->error_code];
    }

    private function fail(string $code, string $message, int $status): never
    {
        throw new HttpResponseException(response()->json(['success' => false, 'message' => $message, 'code' => $code], $status));
    }
}
