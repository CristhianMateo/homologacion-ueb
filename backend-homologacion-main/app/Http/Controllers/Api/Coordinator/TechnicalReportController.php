<?php

namespace App\Http\Controllers\Api\Coordinator;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\AnalysisResultResource;
use App\Services\AcademicDocumentService;
use App\Services\CoordinatorAccessService;
use App\Services\OfficialReportService;
use App\Services\TechnicalReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TechnicalReportController extends Controller
{
    public function store(Request $request, int $solicitud, CoordinatorAccessService $access, OfficialReportService $reports): JsonResponse
    {
        $record = $access->solicitud($request->user(), $solicitud);
        if (! $record->documentacion_versionada && ! $request->has('vista_previa')) {
            // Compatibility for historical, non-versioned case files only.
            $data = $request->validate(['numero_oficio' => ['sometimes', 'required', 'string', 'max:255']]);
            app(TechnicalReportService::class)->generate($request->user(), $record, $data['numero_oficio'] ?? null);
        } else {
            $data = $request->validate(['vista_previa' => ['required', 'uuid'], 'confirmar' => ['required', 'accepted']], ['vista_previa.required' => 'Previsualice el informe antes de generar la versión final.', 'confirmar.required' => 'Confirme que revisó el documento.', 'confirmar.accepted' => 'Confirme que revisó el documento.']);
            $reports->publish($request->user(), $record, $data['vista_previa']);
        }

        return response()->json([
            'success' => true,
            'message' => 'Informe técnico generado correctamente.',
            'data' => AnalysisResultResource::make($record->resultado()->with('coordinador')->firstOrFail()),
        ], 201);
    }

    public function preparation(Request $request, int $solicitud, CoordinatorAccessService $access, OfficialReportService $reports): JsonResponse
    {
        $record = $access->solicitud($request->user(), $solicitud);
        abort_unless($record->resultado, 409, 'Finalice primero el análisis académico.');

        return response()->json(['data' => $reports->schema($record)]);
    }

    public function saveDraft(Request $request, int $solicitud, CoordinatorAccessService $access, OfficialReportService $reports): JsonResponse
    {
        $record = $access->solicitud($request->user(), $solicitud);
        $request->validate(['version_base' => ['nullable', 'integer'], 'revision' => ['nullable', 'uuid']]);

        return response()->json(['data' => $reports->saveDraft($request->user(), $record, $request->all()), 'message' => 'Borrador guardado. Todavía no se ha generado ni firmado el informe.']);
    }

    public function preview(Request $request, int $solicitud, CoordinatorAccessService $access, OfficialReportService $reports): JsonResponse
    {
        $record = $access->solicitud($request->user(), $solicitud);
        $request->validate(['version_base' => ['nullable', 'integer'], 'revision' => ['nullable', 'uuid']]);

        return response()->json(['data' => $reports->preview($request->user(), $record, $request->all())]);
    }

    public function download(Request $request, int $solicitud, CoordinatorAccessService $access): StreamedResponse
    {
        $record = $access->solicitud($request->user(), $solicitud);
        $result = $record->resultado;
        abort_unless($result?->ruta_informe_tecnico && Storage::disk('local')->exists($result->ruta_informe_tecnico), 404);

        return Storage::disk('local')->download($result->ruta_informe_tecnico, 'informe-tecnico-'.$record->id.'.pdf', [
            'Content-Type' => 'application/pdf', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }

    public function updateFormat(Request $request, int $solicitud, AcademicDocumentService $documents): JsonResponse
    {
        $s = $documents->owned($request->user(), $solicitud);
        abort_if($s->documentacion_versionada || str_starts_with($s->documentosGenerados()->where('tipo', 'informe')->orderByDesc('version')->first()?->contenido['formato'] ?? '', 'word_original_'), 409, 'Use Preparar informe para completar los campos y conservar el formato Word original.');
        $data = $request->validate(['numero_oficio' => ['required', 'string', 'max:255']]);
        $document = $documents->updateReportFormat($request->user(), $solicitud, trim($data['numero_oficio']));

        return response()->json(['success' => true, 'data' => $document], 201);

    }
}
