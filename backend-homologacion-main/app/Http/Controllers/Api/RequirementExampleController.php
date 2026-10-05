<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DocumentoRequeridoProceso;
use App\Services\CoordinatorAccessService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RequirementExampleController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request, int $requirement, CoordinatorAccessService $access): StreamedResponse
    {
        $query = DocumentoRequeridoProceso::query();
        if ($request->routeIs('coordinator.*')) {
            $query->where(fn ($query) => $query->whereIn('carrera_id', $access->careerIds($request->user()))
                ->orWhere(fn ($global) => $global->whereNull('carrera_id')->where('activo', true)));
        } else {
            // Permitir ejemplos del catálogo propio y de requisitos ya incluidos en sus expedientes.
            $careerIds = $request->user()->carrerasComoEstudiante()->with('coordinadorCarrera')->get()
                ->pluck('coordinadorCarrera.carrera_id')->unique()->all();
            $query->where(fn ($query) => $query
                ->where(fn ($catalog) => $catalog->where('activo', true)
                    ->where(fn ($scope) => $scope->whereNull('carrera_id')->orWhereIn('carrera_id', $careerIds)))
                ->orWhereHas('documentosPresentados.solicitud', fn ($application) => $application->where('estudiante_id', $request->user()->id)));
        }
        $record = $query->findOrFail($requirement);
        abort_unless($record->ruta_ejemplo && Storage::disk('local')->exists($record->ruta_ejemplo), 404, 'Este requisito no tiene un PDF de ejemplo disponible.');

        return Storage::disk('local')->download($record->ruta_ejemplo, 'ejemplo-requisito-'.$record->id.'.pdf', [
            'Content-Type' => 'application/pdf', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }
}
