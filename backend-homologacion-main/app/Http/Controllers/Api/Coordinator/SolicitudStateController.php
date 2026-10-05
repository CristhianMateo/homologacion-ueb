<?php

namespace App\Http\Controllers\Api\Coordinator;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Coordinator\ChangeSolicitudStateRequest;
use App\Services\CoordinatorAccessService;
use Illuminate\Http\JsonResponse;

class SolicitudStateController extends Controller
{
    public function store(ChangeSolicitudStateRequest $request, int $solicitud, CoordinatorAccessService $access): JsonResponse
    {
        $access->solicitud($request->user(), $solicitud);
        abort(409, 'El estado avanza automáticamente al revisar documentos, comparar mallas y generar el informe.');
    }
}
