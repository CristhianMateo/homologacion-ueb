<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\InstitutionalTemplate;
use App\Services\InstitutionalTemplateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InstitutionalTemplateController extends Controller
{
    public function index(Request $r): JsonResponse
    {
        return response()->json(['data' => InstitutionalTemplate::whereIn('tipo', ['informe', 'resolucion'])->orderByDesc('id')->get(), 'variables' => [...InstitutionalTemplateService::FIELDS, ...InstitutionalTemplateService::TEXTS], 'columnas_comparativa' => InstitutionalTemplateService::ROWS]);
    }

    public function store(Request $r, InstitutionalTemplateService $service): JsonResponse
    {
        $data = $r->validate(['nombre' => ['required', 'string', 'max:150'], 'carrera_id' => ['required', 'integer', 'exists:carreras,id'], 'tipo' => ['required', 'in:informe,resolucion'], 'tramite' => ['required', 'in:homologacion,reconocimiento'], 'archivo' => ['required', 'file', 'extensions:docx', 'max:5120']]);
        abort_if($data['tipo'] === 'resolucion' && $data['tramite'] !== 'homologacion', 422, 'Reconocimiento no utiliza resoluciones del Decanato.');
        unset($data['archivo']);
        $t = $service->upload($r->file('archivo'), $data, $r->user()->id);

        return response()->json(['message' => 'Plantilla cargada como nueva versión. Revisa el PDF antes de validarla.', 'data' => $t], 201);
    }

    public function preview(Request $r, int $template, InstitutionalTemplateService $service): Response
    {
        $t = InstitutionalTemplate::whereIn('tipo', ['informe', 'resolucion'])->findOrFail($template);
        $values = array_fill_keys([...$service::FIELDS, ...$service::TEXTS], 'DATOS DE VISTA PREVIA');
        $values['estudiante'] = 'Estudiante de vista previa';
        $values['cedula'] = 'DOCUMENTO DE PRUEBA';
        $pdf = $service->render($t, $values, [array_fill_keys($service::ROWS, 'Ejemplo de comparativa')]);
        $t->update(['previsualizado_at' => now(), 'previsualizado_por' => $r->user()->id]);

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="plantilla-v'.$t->version.'.pdf"', 'Cache-Control' => 'private, no-store']);
    }

    public function approve(Request $r, int $template): JsonResponse
    {
        $data = $r->validate(['referencia' => ['required', 'string', 'min:5', 'max:255'], 'confirmar' => ['required', 'accepted']]);
        $t = InstitutionalTemplate::findOrFail($template);
        abort_unless($t->previsualizado_at && $t->previsualizado_por === $r->user()->id, 409, 'Debes previsualizar esta versión antes de validar su formato.');
        abort_if($t->validado_at, 409, 'La versión ya está validada. Carga otra para modificar el formato.');
        $t->update(['validado_at' => now(), 'validado_por' => $r->user()->id, 'referencia_institucional' => $data['referencia']]);

        return response()->json(['message' => 'Formato institucional validado. Esta versión queda disponible para elaborar documentos.', 'data' => $t]);
    }

    public function download(int $template): StreamedResponse
    {
        $t = InstitutionalTemplate::findOrFail($template);

        return Storage::disk('local')->download($t->ruta, 'plantilla-'.$t->tipo.'-v'.$t->version.'.docx', ['Cache-Control' => 'private, no-store']);
    }
}
