<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ExpedienteDocumento;
use App\Services\DocumentSigningService;
use App\Services\PyHankoSignedPdfVerifier;
use App\Services\SignatureTrustService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DocumentSignatureController extends Controller
{
    private function owned(Request $r, int $documento): ExpedienteDocumento
    {
        return app(DocumentSigningService::class)->owned($r->user(), $documento);
    }

    public function challenge(Request $r, int $documento, PyHankoSignedPdfVerifier $verifier): JsonResponse
    {
        $doc = $this->owned($r, $documento);
        app(SignatureTrustService::class)->ensureCurrent();
        abort_unless($verifier->available(), 503, 'Firma no configurada: faltan autoridades de confianza y listas de revocación vigentes.');
        $token = Crypt::encryptString(json_encode(['documento' => $doc->id, 'hash' => $doc->sha256, 'usuario' => $r->user()->id, 'expira' => now()->addMinutes(5)->timestamp, 'nonce' => Str::random(40)], JSON_THROW_ON_ERROR));

        return response()->json(['challenge' => $token, 'expires_in' => 300, 'documento' => $doc->id, 'version' => $doc->version, 'firmante' => ['nombre' => $r->user()->nombres_completos, 'email' => $r->user()->email]]);
    }

    public function store(Request $r, int $documento, PyHankoSignedPdfVerifier $verifier): JsonResponse
    {
        abort_if(app()->isProduction() && ! $r->isSecure(), 400, 'La firma debe utilizar HTTPS.');
        $doc = $this->owned($r, $documento);
        $data = $r->validate(['challenge' => ['required', 'string'], 'current_password' => ['required', 'string'], 'certificado' => ['required', 'file', 'extensions:p12,pfx', 'max:2048'], 'certificado_password' => ['required', 'string', 'max:255'], 'confirmar' => ['required', 'accepted']]);
        if (! Hash::check($data['current_password'], $r->user()->password)) {
            throw ValidationException::withMessages(['current_password' => 'La contraseña de acceso al sistema UEB no coincide con la cuenta '.$r->user()->email.'. Ingresa la misma contraseña que utilizas para iniciar sesión.']);
        }
        try {
            $challenge = json_decode(Crypt::decryptString($data['challenge']), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            abort(422, 'La autorización de firma no es válida.');
        }
        abort_unless(($challenge['documento'] ?? null) === $doc->id && ($challenge['usuario'] ?? null) === $r->user()->id && ($challenge['expira'] ?? 0) >= now()->timestamp && hash_equals($doc->sha256, $challenge['hash'] ?? ''), 409, 'La autorización caducó o el documento cambió. Revisa la nueva versión.');
        $path = 'firmas-entrada/'.Str::uuid().'.pdf';
        $disk = Storage::disk('local');
        $disk->makeDirectory('firmas-entrada');
        try {
            abort_unless($doc->ruta_pdf && $disk->exists($doc->ruta_pdf) && hash_equals($doc->sha256, hash('sha256', $disk->get($doc->ruta_pdf))), 409, 'El documento original cambió. Genera una nueva versión.');
            $verifier->execute(['action' => 'sign', 'original' => $disk->path($doc->ruta_pdf), 'output' => $disk->path($path), 'identity' => $r->user()->cedula, 'certificate' => base64_encode(file_get_contents($r->file('certificado')->getRealPath())), 'password' => $data['certificado_password']]);
            app(DocumentSigningService::class)->accept($r->user(), $doc, $path, $verifier);

            return response()->json(['message' => 'Firma electrónica verificada. La versión firmada queda protegida.']);
        } catch (\Throwable $exception) {
            DB::table('movimientos_expediente')->insert(['solicitud_id' => $doc->solicitud_id, 'usuario_id' => $r->user()->id, 'tipo' => 'firma_fallida', 'observacion' => 'No se completó la firma verificable del documento '.$doc->id.', versión '.$doc->version.'. No se alteró el expediente.', 'created_at' => now(), 'updated_at' => now()]);
            throw $exception;
        } finally {
            $disk->delete($path);
        }
    }
}
