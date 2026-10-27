<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ProcedureChangeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProcedureChangeController extends Controller
{
    public function update(Request $request, int $solicitud, ProcedureChangeService $service): JsonResponse
    {
        $data = $request->validate(['tramite_proceso_id' => ['required', 'integer', 'exists:tramite_proceso,id'], 'secretaria_id' => ['nullable', 'integer'], 'motivo' => ['required', 'string', 'min:5', 'max:2000'], 'confirmar' => ['required', 'accepted']]);
        $s = $service->change($request->user(), $solicitud, $data);

        return response()->json(['message' => 'Trámite actualizado. Se conserva el historial anterior.', 'data' => ['id' => $s->id]]);
    }

    public function catalog(Request $request): JsonResponse
    {
        $user = $request->user();
        $ids = $user->hasRole('coordinador') ? $user->carrerasCoordinadas()->pluck('carreras.id') : $user->carrerasSecretaria()->pluck('carreras.id');

        return response()->json(['secretarias' => User::role('secretaria')->where('cuenta_activa', true)->whereHas('carrerasSecretaria', fn ($q) => $q->whereIn('carreras.id', $ids))->with('carrerasSecretaria:id,nombre')->get(['id', 'nombres_completos'])]);
    }
}
