<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DocumentSignatureRecord;
use App\Models\ExpedienteDocumento;
use App\Services\DocumentSigningService;
use App\Services\RegisteredCertificateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

class UserSigningCertificateController extends Controller
{
    public function authorization(Request $request, int $documento): JsonResponse
    {
        $doc = app(DocumentSigningService::class)->owned($request->user(), $documento, forRegisteredCertificate: true);
        app(DocumentSigningService::class)->original($doc);

        return response()->json(['data' => ['documento' => $doc->id, 'version' => $doc->version, 'sha256' => $doc->sha256]]);
    }

    public function source(Request $request, int $documento): Response
    {
        $service = app(DocumentSigningService::class);
        $doc = $service->owned($request->user(), $documento, forRegisteredCertificate: true);

        return response($service->original($doc))->header('Content-Type', 'application/pdf')->header('Content-Disposition', 'inline; filename="documento-para-firmar.pdf"')->header('Cache-Control', 'no-store');
    }

    public function sign(Request $request, int $documento, RegisteredCertificateService $service): JsonResponse
    {
        abort_if(app()->isProduction() && ! $request->isSecure(), 400, 'Utiliza HTTPS.');
        $doc = app(DocumentSigningService::class)->owned($request->user(), $documento, forRegisteredCertificate: true);
        $twoSignatures = $doc->tipo === 'informe' && $doc->solicitud->circuito_electronico;
        $data = $request->validate([
            'certificado' => ['required', 'file', 'extensions:p12,pfx', 'max:2048'],
            'certificado_password' => ['required', 'string', 'max:255'],
            'version' => ['required', 'integer', 'min:1'], 'sha256' => ['required', 'string', 'size:64'], 'confirmar' => ['required', 'accepted'],
            'enviar' => ['sometimes', 'boolean'],
            'posicion' => ['required', 'array:pagina,x1,y1,x2,y2'],
            'posicion.pagina' => ['required', 'integer', 'min:1'],
            'posicion.x1' => ['required', 'numeric', 'min:-20000', 'max:20000'],
            'posicion.y1' => ['required', 'numeric', 'min:-20000', 'max:20000'],
            'posicion.x2' => ['required', 'numeric', 'gt:posicion.x1', 'max:20000'],
            'posicion.y2' => ['required', 'numeric', 'gt:posicion.y1', 'max:20000'],
            'segunda_posicion' => [$twoSignatures ? 'required' : 'sometimes', 'array:pagina,x1,y1,x2,y2'],
            'segunda_posicion.pagina' => ['required_with:segunda_posicion', 'integer', 'min:1'],
            'segunda_posicion.x1' => ['required_with:segunda_posicion', 'numeric', 'min:-20000', 'max:20000'],
            'segunda_posicion.y1' => ['required_with:segunda_posicion', 'numeric', 'min:-20000', 'max:20000'],
            'segunda_posicion.x2' => ['required_with:segunda_posicion', 'numeric', 'gt:segunda_posicion.x1', 'max:20000'],
            'segunda_posicion.y2' => ['required_with:segunda_posicion', 'numeric', 'gt:segunda_posicion.y1', 'max:20000'],
        ]);
        $doc = $service->sign($request->user(), $documento, $request->file('certificado'), $data);

        return response()->json(['message' => $doc->remitido_at ? 'Informe firmado y enviado a Secretaría.' : 'PDF firmado y comprobado criptográficamente.', 'data' => ['documento' => $doc->id, 'firma_estado' => $doc->firma_estado, 'revocacion_verificada' => false, 'enviado' => (bool) $doc->remitido_at]]);
    }

    public function verify(Request $request, string $verification): JsonResponse|Response
    {
        $record = DocumentSignatureRecord::where('verification_id', $verification)->firstOrFail();
        $doc = ExpedienteDocumento::findOrFail($record->expediente_documento_id);
        $disk = Storage::disk('local');
        $intact = $doc->ruta_firmado && $disk->exists($doc->ruta_firmado) && hash_equals($record->hash_sha256, hash('sha256', $disk->get($doc->ruta_firmado)));

        if (! $request->expectsJson()) {
            return response()->view('signatures.verification', ['record' => $record, 'document' => $doc, 'intact' => (bool) $intact], $intact ? 200 : 409)->header('Cache-Control', 'no-store')->header('X-Content-Type-Options', 'nosniff');
        }

        return response()->json(['data' => ['documento' => $doc->tipo, 'version' => $doc->version, 'titular' => $record->titular, 'emisor' => $record->emisor, 'firmado_at' => $record->firmado_at, 'hash_sha256' => $record->hash_sha256, 'estado' => $intact ? $record->estado : 'alterado', 'archivo_integro' => (bool) $intact, 'revocacion_verificada' => false]], $intact ? 200 : 409);
    }
}
