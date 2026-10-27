<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AcademicDocumentService;
use App\Services\DecanatoWorkflowService;
use App\Services\InstitutionalTemplateService;
use App\Services\PyHankoSignedPdfVerifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class AcademicDocumentController extends Controller
{
    public function show(Request $r, int $solicitud, AcademicDocumentService $service): JsonResponse
    {
        $s = $service->owned($r->user(), $solicitud);
        $docs = $s->documentosGenerados()->orderByDesc('id')->get();

        return response()->json(['data' => $docs->map(fn ($d) => [...$d->toArray(), 'firmado' => (bool) $d->firma_verificada_at]), 'plantillas' => $service->templates($s, 'informe')->get(), 'formatos_v' => $service->templates($s, 'comparativa')->get(), 'editable' => ! $s->decanatoExpediente || $s->decanatoExpediente->estado === 'informe_pendiente_firma', 'firma_disponible' => app(PyHankoSignedPdfVerifier::class)->available()]);
    }

    public function store(Request $r, int $solicitud, AcademicDocumentService $service): JsonResponse
    {
        $rules = ['tipo' => ['required', 'in:informe,comparativa'], 'plantilla_id' => ['required', 'integer'], 'confirmar' => ['required', 'accepted'], 'textos' => ['sometimes', 'array:'.implode(',', InstitutionalTemplateService::TEXTS)]];
        foreach (InstitutionalTemplateService::TEXTS as $field) {
            $rules['textos.'.$field] = ['nullable', 'string', 'max:10000'];
        }
        $doc = $service->draft($r->user(), $solicitud, $r->validate($rules));

        return response()->json(['message' => 'Nueva versión guardada. Revisa la vista previa antes de firmar.', 'data' => $doc], 201);
    }

    public function comparative(Request $request, int $solicitud, AcademicDocumentService $service): Response
    {
        return DB::transaction(function () use ($request, $solicitud, $service): Response {
            $s = $service->owned($request->user(), $solicitud, true);
            $template = $service->templates($s, 'comparativa')->first();
            abort_unless($template, 409, 'Solicita al Administrador cargar y validar el Formato V de esta carrera. La tabla de trabajo conserva las equivalencias registradas.');
            $renderer = app(InstitutionalTemplateService::class);
            $data = $renderer->data($s);
            $bytes = $renderer->render($template, $data, $renderer->rows($s));

            return response($bytes, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="comparativa-'.$s->id.'.pdf"', 'Cache-Control' => 'private, no-store']);
        });
    }

    public function pdf(Request $r, int $solicitud, int $documento, AcademicDocumentService $service): Response
    {
        $s = $service->owned($r->user(), $solicitud);
        $doc = $s->documentosGenerados()->findOrFail($documento);
        $path = $doc->firma_verificada_at ? app(DecanatoWorkflowService::class)->signedPath($doc) : $doc->ruta_pdf;
        abort_unless($path && Storage::disk('local')->exists($path), 404);
        $bytes = Storage::disk('local')->get($path);
        abort_unless(hash_equals($doc->firma_verificada_at ? $doc->firma_sha256 : $doc->sha256, hash('sha256', $bytes)), 409, 'La integridad del documento no coincide.');

        return response($bytes, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$doc->tipo.'-v'.$doc->version.'.pdf"', 'Cache-Control' => 'private, no-store']);
    }
}
