<?php

namespace App\Http\Controllers\Api\Coordinator;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Secretary\StartSolicitudRequest;
use App\Models\Carrera;
use App\Models\CoordinadorCarrera;
use App\Models\Facultad;
use App\Models\TramiteProceso;
use App\Services\CoordinatorAccessService;
use App\Services\StudentIntakeService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StudentRegisterController extends Controller
{
    public function catalog(Request $request, CoordinatorAccessService $access): JsonResponse
    {
        $ids = $access->careerIds($request->user());

        return response()->json(['data' => [
            'carreras' => Carrera::with('modalidades')->whereIn('id', $ids)->where('activa', true)->where(fn ($q) => $q->whereNull('facultad_id')->orWhereHas('facultad', fn ($f) => $f->where('activa', true)))->get(),
            'facultades' => Facultad::whereIn('id', Carrera::whereIn('id', $ids)->select('facultad_id'))->where('activa', true)->orderBy('nombre')->get(['id', 'nombre']),
            'coordinaciones' => CoordinadorCarrera::with('coordinador')->where('coordinador_id', $request->user()->id)->get()->map(fn ($a) => ['id' => $a->id, 'carrera_id' => $a->carrera_id, 'coordinador' => $a->coordinador->nombres_completos]),
            'carreras_origen' => Carrera::whereIn('id', $ids)->where('activa', true)->where(fn ($q) => $q->whereNull('facultad_id')->orWhereHas('facultad', fn ($f) => $f->where('activa', true)))->get(['id', 'nombre', 'facultad_id']),
            'tramites' => TramiteProceso::with(['tipoTramite', 'tipoProceso'])->whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'reconocimiento'))->get()->map(fn ($p) => ['id' => $p->id, 'tipo_tramite' => $p->tipoTramite->nombre, 'tipo_proceso' => $p->tipoProceso->nombre]),
        ]]);
    }

    public function store(StartSolicitudRequest $request, StudentIntakeService $intake): JsonResponse
    {
        try {
            $solicitud = $intake->start($request->user(), $request->validated());
        } catch (QueryException $exception) {
            abort_if(in_array((string) $exception->getCode(), ['23505', '23000'], true), 409, 'Los datos cambiaron durante el inicio del proceso. Actualice el padrón e intente nuevamente.');
            throw $exception;
        }

        return response()->json(['data' => ['id' => $solicitud->id], 'message' => 'Reconocimiento iniciado correctamente.'], 201);
    }
}
