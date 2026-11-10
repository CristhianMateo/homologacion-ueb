<?php

namespace App\Http\Controllers\Api\Decanato;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Decanato\WorkflowActionRequest;
use App\Models\User;
use App\Services\AcademicDocumentService;
use App\Services\DecanatoWorkflowService;
use App\Services\DemonstrationSignatureService;
use App\Services\PyHankoSignedPdfVerifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WorkflowController extends Controller
{
    public function index(Request $request, DecanatoWorkflowService $service): JsonResponse
    {
        $data = $request->validate(['search' => ['nullable', 'string', 'max:120'], 'page' => ['nullable', 'integer', 'min:1']]);
        $query = $service->query($request->user())->with(['solicitud.estudiante:id,nombres_completos,cedula', 'solicitud.carrera:id,nombre', 'solicitud.tramiteProceso.tipoTramite']);
        if ($term = $data['search'] ?? null) {
            $query->whereHas('solicitud.estudiante', fn ($s) => $s->where(fn ($q) => $q->whereLike('nombres_completos', '%'.$term.'%')->orWhereLike('cedula', '%'.$term.'%')));
        }

        return response()->json($query->latest('updated_at')->paginate(20));
    }

    public function show(Request $request, int $solicitud, DecanatoWorkflowService $service): JsonResponse
    {
        $e = $service->owned($request->user(), $solicitud)->load(['solicitud.estudiante:id,nombres_completos,cedula', 'solicitud.carrera:id,nombre', 'solicitud.tramiteProceso.tipoTramite', 'solicitud.coordinador:id,nombres_completos']);
        $capabilityRequest = $e->solicitud->withoutRelations();
        $docs = $e->documentos()->whereIn('tipo', ['informe', 'resolucion'])->when($request->user()->hasRole('decano'), fn ($q) => $q->whereNotNull('remitido_at'))->orderByDesc('id')->get()->map(fn ($doc) => [...$doc->toArray(), 'pdf_disponible' => (bool) $doc->ruta_pdf, 'firmado' => $doc->firma_verificada_at !== null, 'puede_preparar_firma_real' => app(AcademicDocumentService::class)->canPrepareRealSignature($request->user(), $capabilityRequest, $doc)]);
        $deans = User::role('decano')->where('cuenta_activa', true)->whereHas('facultadesDecano', fn ($q) => $q->where('facultades.id', $e->facultad_id)->where('activa', true))->get(['id', 'nombres_completos']);
        $events = DB::table('movimientos_expediente')->join('users', 'users.id', '=', 'movimientos_expediente.usuario_id')->where('solicitud_id', $solicitud)->where('tipo', 'decanato')->orderBy('movimientos_expediente.id')->get(['movimientos_expediente.id', 'movimientos_expediente.observacion', 'movimientos_expediente.created_at', 'users.nombres_completos as responsable'])->map(function ($event) {
            $event->created_at = Carbon::parse($event->created_at)->toISOString();

            return $event;
        });

        return response()->json(['data' => $e, 'documentos' => $docs, 'decanos' => $request->user()->hasRole('secretaria') ? $deans : [], 'eventos' => $events, 'firma_disponible' => app(PyHankoSignedPdfVerifier::class)->available() || app(DemonstrationSignatureService::class)->enabledFor($request->user()->id), 'plantillas' => app(AcademicDocumentService::class)->templates($e->solicitud, 'resolucion')->get()]);
    }

    public function action(WorkflowActionRequest $request, int $solicitud, string $accion, DecanatoWorkflowService $service): JsonResponse
    {
        $actor = $request->user();
        $data = $request->validated();
        match ($accion) {
            'remitir-informe' => $service->sendReport($actor, $solicitud),
            'recibir-informe' => $service->receiveReport($actor, $solicitud),
            'consejo' => $service->council($actor, $solicitud, $data),
            'borrador' => $service->saveResolution($actor, $solicitud, $data),
            'generar-resolucion' => $service->generateResolution($actor, $solicitud),
            'remitir-decano' => $service->sendResolution($actor, $solicitud, isset($data['decano_id']) ? (int) $data['decano_id'] : null),
            'rectificar' => $service->rectifyResolution($actor, $solicitud, $data['motivo']),
            'devolver-informe' => $service->returnReport($actor, $solicitud, $data['motivo']),
            'devolver' => $service->returnResolution($actor, $solicitud, $data['motivo']),
            'remitir-final' => $service->remitFinal($actor, $solicitud),
            'recibir-final' => $service->receiveFinal($actor, $solicitud),
            default => abort(404),
        };

        return response()->json(['message' => 'Operación registrada correctamente.']);
    }

    public function pdf(Request $request, int $solicitud, int $documento, DecanatoWorkflowService $service): StreamedResponse
    {
        $e = $service->owned($request->user(), $solicitud);
        $doc = $e->documentos()->when($request->user()->hasRole('decano'), fn ($q) => $q->whereNotNull('remitido_at'))->findOrFail($documento);
        $path = ($doc->firma_verificada_at || $doc->demostracion_autorizada_at) ? $service->signedPath($doc) : $doc->ruta_pdf;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path, $doc->tipo.'-v'.$doc->version.'.pdf', ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$doc->tipo.'-v'.$doc->version.'.pdf"', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
