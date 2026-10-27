<?php

namespace App\Http\Controllers\Api\Student;

use App\Http\Controllers\Controller;
use App\Services\DecanatoWorkflowService;
use App\Services\StudentSolicitudService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ResolutionController extends Controller
{
    public function report(Request $request, int $solicitud, StudentSolicitudService $service): StreamedResponse
    {
        $record = $service->owned($request->user(), $solicitud);
        abort_unless(in_array($service->state($record), ['terminado', 'listo', 'cerrado'], true), 409, 'El informe estará disponible cuando el proceso esté finalizado.');
        if ($record->circuito_electronico) {
            $e = $record->decanatoExpediente;
            abort_unless($e?->remision_final_at, 409, 'Los documentos electrónicos todavía no fueron remitidos.');
            $workflow = app(DecanatoWorkflowService::class);
            $path = $workflow->signedPath($workflow->latest($e, 'informe'));
        } else {
            $generated = $record->documentosGenerados()->where('tipo', 'informe')->orderByDesc('version')->first();
            $path = $generated ? app(DecanatoWorkflowService::class)->signedPath($generated) : $record->resultado?->ruta_informe_tecnico;
        }
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path, 'informe-academico-'.$record->id.'.pdf', [
            'Content-Type' => 'application/pdf', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }

    public function download(Request $request, int $solicitud, StudentSolicitudService $service): StreamedResponse
    {
        $record = $service->owned($request->user(), $solicitud);
        abort_unless(in_array($service->state($record), $record->circuito_electronico ? ['terminado', 'cerrado'] : ['listo', 'cerrado'], true), 409, 'La resolución todavía no está disponible para descarga.');
        if ($record->circuito_electronico) {
            $e = $record->decanatoExpediente;
            abort_unless($e?->remision_final_at, 409, 'La resolución electrónica no fue remitida.');
            $workflow = app(DecanatoWorkflowService::class);
            $path = $workflow->signedPath($workflow->latest($e, 'resolucion'));

            return Storage::disk('local')->download($path, 'resolucion-'.$record->id.'.pdf', ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
        }
        $resolution = $record->resolucion;
        abort_unless($resolution && Storage::disk('local')->exists($resolution->ruta_archivo), 404);

        return Storage::disk('local')->download($resolution->ruta_archivo, 'resolucion-'.$record->id.'.pdf', [
            'Content-Type' => 'application/pdf', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }
}
