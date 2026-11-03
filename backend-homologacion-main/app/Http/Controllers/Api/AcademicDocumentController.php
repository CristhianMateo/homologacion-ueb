<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AcademicDocumentService;
use App\Services\AcademicReportPdf;
use App\Services\DecanatoWorkflowService;
use App\Services\DemonstrationSignatureService;
use App\Services\DocumentSigningService;
use App\Services\InstitutionalTemplateService;
use App\Services\PyHankoSignedPdfVerifier;
use App\Services\SolicitudWorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

class AcademicDocumentController extends Controller
{
    public function prepareRealSignature(Request $r, int $solicitud, int $documento, AcademicDocumentService $service): JsonResponse
    {
        $r->validate(['confirmar' => ['required', 'accepted']]);
        $doc = $service->prepareRealSignature($r->user(), $solicitud, $documento);

        return response()->json(['message' => 'Nueva versión preparada para firma real. Se conserva el historial de demostración.', 'data' => $doc], 201);
    }

    public function edit(Request $r, int $solicitud, int $documento, AcademicDocumentService $service): JsonResponse
    {
        $s = $service->owned($r->user(), $solicitud);
        abort_unless($r->user()->hasRole('coordinador'), 403);
        $doc = app(DocumentSigningService::class)->owned($r->user(), $documento, forRegisteredCertificate: true);
        abort_unless($doc->solicitud_id === $s->id && $doc->tipo === 'informe', 404);
        abort_if(str_starts_with($doc->contenido['formato'] ?? '', 'word_original_'), 409, 'Use Preparar informe para modificar únicamente los campos autorizados del Word original.');

        return response()->json(['data' => ['documento' => $doc->id, 'version' => $doc->version, 'sha256' => $doc->sha256, 'textos' => app(AcademicReportPdf::class)->editableTexts($s, $doc->contenido ?? [])]]);
    }

    public function update(Request $r, int $solicitud, int $documento, AcademicDocumentService $service): JsonResponse
    {
        $rules = ['version' => ['required', 'integer', 'min:1'], 'sha256' => ['required', 'string', 'size:64'], 'confirmar' => ['required', 'accepted'], 'textos' => ['required', 'array:numero,antecedentes,analisis,conclusiones,recomendaciones']];
        foreach (['numero', 'antecedentes', 'analisis', 'conclusiones', 'recomendaciones'] as $field) {
            $rules['textos.'.$field] = ['nullable', 'string', 'max:'.($field === 'numero' ? 255 : 10000)];
        }
        $doc = $service->editReport($r->user(), $solicitud, $documento, $r->validate($rules));

        return response()->json(['message' => 'Nueva versión del informe guardada. Revisa el documento antes de firmarlo.', 'data' => $doc], 201);
    }

    public function show(Request $r, int $solicitud, AcademicDocumentService $service): JsonResponse
    {
        $s = $service->owned($r->user(), $solicitud);
        $docs = $s->documentosGenerados()->whereIn('tipo', ['informe', 'resolucion'])->orderByDesc('id')->get();
        $finished = in_array(app(SolicitudWorkflowService::class)->currentState($s), ['revisado', 'aprobado', 'decanato_informe_pendiente_firma', 'informe_pendiente_firma', 'terminado'], true);

        $s->setRelation('documentosGenerados', $docs);

        return response()->json(['data' => $docs->map(fn ($d) => [...$d->toArray(), 'firmado' => (bool) $d->firma_verificada_at, 'puede_preparar_firma_real' => $service->canPrepareRealSignature($r->user(), $s, $d)]), 'plantillas' => $service->templates($s, 'informe')->get(), 'editable' => $finished && (! $s->decanatoExpediente || $s->decanatoExpediente->estado === 'informe_pendiente_firma'), 'firma_disponible' => app(PyHankoSignedPdfVerifier::class)->available() || app(DemonstrationSignatureService::class)->enabledFor($r->user()->id)]);
    }

    public function store(Request $r, int $solicitud, AcademicDocumentService $service): JsonResponse
    {
        $rules = ['tipo' => ['required', 'in:informe'], 'plantilla_id' => ['required', 'integer'], 'confirmar' => ['required', 'accepted'], 'textos' => ['sometimes', 'array:'.implode(',', InstitutionalTemplateService::TEXTS)]];
        foreach (InstitutionalTemplateService::TEXTS as $field) {
            $rules['textos.'.$field] = ['nullable', 'string', 'max:10000'];
        }
        $doc = $service->draft($r->user(), $solicitud, $r->validate($rules));

        return response()->json(['message' => 'Nueva versión guardada. Revisa la vista previa antes de firmar.', 'data' => $doc], 201);
    }

    public function pdf(Request $r, int $solicitud, int $documento, AcademicDocumentService $service): Response
    {
        $s = $service->owned($r->user(), $solicitud);
        $doc = $s->documentosGenerados()->whereIn('tipo', ['informe', 'resolucion'])->findOrFail($documento);
        $path = $doc->firma_verificada_at ? app(DecanatoWorkflowService::class)->signedPath($doc) : $doc->ruta_pdf;
        abort_unless($path && Storage::disk('local')->exists($path), 404);
        $bytes = Storage::disk('local')->get($path);
        abort_unless(hash_equals($doc->firma_verificada_at ? $doc->firma_sha256 : $doc->sha256, hash('sha256', $bytes)), 409, 'La integridad del documento no coincide.');

        return response($bytes, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$doc->tipo.'-v'.$doc->version.'.pdf"', 'Cache-Control' => 'private, no-store']);
    }
}
