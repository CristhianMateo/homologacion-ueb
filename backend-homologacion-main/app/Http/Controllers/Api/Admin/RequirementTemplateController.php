<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\AssignRequirementTemplatesRequest;
use App\Http\Requests\Api\Admin\SaveRequirementTemplateRequest;
use App\Models\Carrera;
use App\Models\DocumentoRequeridoProceso;
use App\Models\RequirementTemplate;
use App\Models\TramiteProceso;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RequirementTemplateController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['success' => true, 'data' => RequirementTemplate::query()->orderBy('nombre')->get()]);
    }

    public function store(SaveRequirementTemplateRequest $request): JsonResponse
    {
        return response()->json(['success' => true, 'data' => RequirementTemplate::query()->create($request->validated())], 201);
    }

    public function update(SaveRequirementTemplateRequest $request, int $template): JsonResponse
    {
        $record = RequirementTemplate::query()->findOrFail($template);
        $record->update($request->validated());

        return response()->json(['success' => true, 'data' => $record]);
    }

    public function destroy(int $template): JsonResponse
    {
        DB::transaction(function () use ($template): void {
            RequirementTemplate::query()->lockForUpdate()->findOrFail($template)->delete();
        });

        return response()->json(['success' => true, 'message' => 'Requisito eliminado de la biblioteca. Las listas asignadas se conservan.']);
    }

    public function prepare(Request $request): JsonResponse
    {
        $data = $request->validate(['tipo_tramite' => ['required', Rule::in(['homologacion'])]]);
        $records = DB::transaction(function () use ($data) {
            $sources = RequirementTemplate::query()->whereNull('tipo_tramite')->where('activo', true)->orderBy('id')->lockForUpdate()->get();
            foreach ($sources as $source) {
                RequirementTemplate::query()->firstOrCreate(['tipo_tramite' => $data['tipo_tramite'], 'nombre' => $source->nombre], ['descripcion' => $source->descripcion, 'obligatorio' => $source->obligatorio, 'activo' => true]);
            }

            return RequirementTemplate::query()->where('tipo_tramite', $data['tipo_tramite'])->where('activo', true)->orderBy('id')->get();
        });

        return response()->json(['success' => true, 'data' => $records, 'message' => 'Precargados incorporados al proceso elegido. Revise cuáles corresponden antes de asignarlos.']);
    }

    public function assign(AssignRequirementTemplatesRequest $request): JsonResponse
    {
        $data = $request->validated();
        $counts = DB::transaction(function () use ($data): array {
            $careers = Carrera::query()->with('facultad')->whereIn('id', $data['carrera_ids'])->orderBy('id')->lockForUpdate()->get();
            if ($careers->contains(fn ($career) => ! $career->activa || ($career->facultad && ! $career->facultad->activa))) {
                throw ValidationException::withMessages(['carrera_ids' => 'Selecciona únicamente carreras y facultades activas.']);
            }
            $templates = RequirementTemplate::query()->whereIn('id', $data['template_ids'])->orderBy('id')->lockForUpdate()->get();
            if ($templates->contains(fn ($template) => ! $template->activo)) {
                throw ValidationException::withMessages(['template_ids' => 'Un requisito seleccionado está inactivo. Actualiza la biblioteca.']);
            }
            $process = TramiteProceso::query()->with('tipoTramite')->findOrFail($data['tramite_proceso_id']);
            abort_unless($process->tipoTramite->nombre === 'homologacion', 422, 'Los requisitos de Reconocimiento los define el Coordinador; no se asignan precargados.');
            if ($templates->contains(fn ($template) => $template->tipo_tramite !== $process->tipoTramite->nombre)) {
                throw ValidationException::withMessages(['template_ids' => 'Selecciona requisitos clasificados para el proceso elegido. Homologación y reconocimiento tienen bibliotecas separadas.']);
            }
            $created = 0;
            $skipped = 0;
            foreach ($careers as $career) {
                foreach ($templates as $template) {
                    $exists = DocumentoRequeridoProceso::query()->where('carrera_id', $career->id)->where('tramite_proceso_id', $data['tramite_proceso_id'])
                        ->whereRaw('LOWER(TRIM(nombre_documento)) = ?', [mb_strtolower(trim($template->nombre))])->exists();
                    if ($exists) {
                        $skipped++;

                        continue;
                    }
                    DocumentoRequeridoProceso::query()->create(['carrera_id' => $career->id, 'tramite_proceso_id' => $data['tramite_proceso_id'], 'nombre_documento' => $template->nombre, 'descripcion' => $template->descripcion, 'obligatorio' => $template->obligatorio, 'activo' => true, 'origen_configuracion' => 'administrador']);
                    $created++;
                }
            }

            return ['asignados' => $created, 'existentes' => $skipped];
        });

        return response()->json(['success' => true, 'message' => 'Requisitos asignados. El coordinador puede consultarlos y ajustarlos en su carrera.', 'data' => $counts]);
    }
}
