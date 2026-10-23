<?php

namespace App\Http\Controllers\Api\Student;

use App\Http\Controllers\Controller;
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
        $path = $record->resultado?->ruta_informe_tecnico;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path, 'informe-academico-'.$record->id.'.pdf', [
            'Content-Type' => 'application/pdf', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }

    public function download(Request $request, int $solicitud, StudentSolicitudService $service): StreamedResponse
    {
        $record = $service->owned($request->user(), $solicitud);
        abort_unless(in_array($service->state($record), ['listo', 'cerrado'], true), 409, 'La resolución todavía no está disponible para descarga.');
        $resolution = $record->resolucion;
        abort_unless($resolution && Storage::disk('local')->exists($resolution->ruta_archivo), 404);

        return Storage::disk('local')->download($resolution->ruta_archivo, 'resolucion-'.$record->id.'.pdf', [
            'Content-Type' => 'application/pdf', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }
}
