<?php

namespace App\Services;

use App\Models\Solicitud;
use App\Models\User;
use Dompdf\Dompdf;
use Dompdf\Options;

class RecognitionReportPdf
{
    public function render(Solicitud $solicitud, string $number): string
    {
        $pdf = new Dompdf(new Options(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'serif']));
        $pdf->setPaper('A4');
        $pdf->loadHtml($this->html($solicitud, $number), 'UTF-8');
        $pdf->render();

        return $pdf->output();
    }

    public function html(Solicitud $solicitud, string $number): string
    {
        $solicitud->loadMissing(['estudiante', 'carrera.facultad', 'resultado.coordinador', 'resultado.mallaOrigen.modalidad', 'resultado.mallaDestino.modalidad', 'resultado.mallaDestino.asignaturas', 'comparacionesAsignaturas.asignaturasOrigen', 'comparacionesAsignaturas.asignaturaOrigen', 'comparacionesAsignaturas.asignaturaDestino', 'tramiteProceso.tipoTramite']);
        $result = $solicitud->resultado;
        $recordedResults = collect($result->criterios_aplicados['asignaturas'] ?? [])->keyBy('destino');
        $comparisons = $solicitud->comparacionesAsignaturas
            ->sortBy(fn ($comparison) => is_numeric($comparison->asignaturaDestino?->nivel_ciclo) ? (int) $comparison->asignaturaDestino->nivel_ciclo : PHP_INT_MAX)
            ->values()->map(function ($comparison) use ($solicitud, $recordedResults): array {
                $sources = $comparison->asignaturasOrigen->isNotEmpty() ? $comparison->asignaturasOrigen : collect([$comparison->asignaturaOrigen])->filter();
                $destination = $comparison->asignaturaDestino;
                $recorded = $destination ? $recordedResults->get($destination->codigo_asignatura.' · '.$destination->nombre_asignatura) : null;

                return [
                    'origin' => $sources->pluck('nombre_asignatura')->implode(' + '),
                    'origin_cycle' => $sources->pluck('nivel_ciclo')->implode(' / '),
                    'origin_grade' => $comparison->calificacion_origen,
                    'destination' => $destination?->nombre_asignatura ?? 'No registrado',
                    'destination_id' => $destination?->id,
                    'destination_cycle' => $destination?->nivel_ciclo ?? 'No registrado',
                    'destination_grade' => $comparison->calificacion_destino,
                    'approved' => $recorded !== null ? ($recorded['creditos_reconocidos'] ?? 0) > 0 : ($destination && $solicitud->acceptsSimilarity((float) $comparison->porcentaje_coincidencia) && $sources->sum('numero_creditos') >= $destination->numero_creditos),
                ];
            });
        $approved = $comparisons->where('approved', true);
        $pending = ($result->mallaDestino?->asignaturas ?? collect())->whereNotIn('id', $approved->pluck('destination_id'))->sortBy('nivel_ciclo')->groupBy('nivel_ciclo');
        $deans = User::role('decano')->where('cuenta_activa', true)->whereHas('facultadesDecano', fn ($query) => $query->where('facultades.id', $solicitud->carrera->facultad_id))->limit(2)->get();
        $dean = $deans->count() === 1 ? $deans->first()->nombres_completos : 'Señor/a Decano/a';
        $assets = [];
        foreach (['image2.png', 'image3.png'] as $name) {
            $assets[$name] = 'data:image/png;base64,'.base64_encode(file_get_contents(resource_path('report-assets/recognition-'.$name)));
        }

        return view('reports.recognition', compact('solicitud', 'result', 'number', 'comparisons', 'approved', 'pending', 'dean', 'assets'))->render();
    }
}
