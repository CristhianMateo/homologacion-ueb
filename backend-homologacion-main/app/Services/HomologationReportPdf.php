<?php

namespace App\Services;

use App\Models\Solicitud;
use Dompdf\Dompdf;
use Dompdf\Options;

class HomologationReportPdf
{
    public function render(Solicitud $solicitud, string $number, array $texts = []): string
    {
        $solicitud->loadMissing(['estudiante.antecedentesAcademicos', 'carrera.facultad', 'resultado.coordinador', 'resultado.mallaOrigen.modalidad', 'resultado.mallaDestino.modalidad', 'resultado.mallaDestino.asignaturas', 'comparacionesAsignaturas.asignaturasOrigen', 'comparacionesAsignaturas.asignaturaOrigen', 'comparacionesAsignaturas.asignaturaDestino']);
        $result = $solicitud->resultado;
        $background = $solicitud->estudiante->antecedentesAcademicos->sortByDesc('id')->first();
        $comparisons = $solicitud->comparacionesAsignaturas->sortBy(fn ($c) => is_numeric($c->asignaturaDestino?->nivel_ciclo) ? (int) $c->asignaturaDestino->nivel_ciclo : PHP_INT_MAX)->map(function ($comparison) use ($solicitud) {
            $sources = $comparison->asignaturasOrigen->isNotEmpty() ? $comparison->asignaturasOrigen : collect([$comparison->asignaturaOrigen]);

            return [
                'origin' => $sources->pluck('nombre_asignatura')->implode(' + '),
                'origin_cycle' => $sources->pluck('nivel_ciclo')->implode(' / '),
                'origin_credits' => $sources->sum('numero_creditos'),
                'origin_grade' => $comparison->calificacion_origen ?? 'N/R',
                'destination' => $comparison->asignaturaDestino->nombre_asignatura,
                'destination_id' => $comparison->asignatura_destino_id,
                'destination_cycle' => $comparison->asignaturaDestino->nivel_ciclo,
                'destination_credits' => $comparison->asignaturaDestino->numero_creditos,
                'destination_grade' => $comparison->calificacion_destino ?? 'N/R',
                'similarity' => $comparison->porcentaje_coincidencia,
                'approved' => $solicitud->acceptsSimilarity((float) $comparison->porcentaje_coincidencia) && $sources->sum('numero_creditos') >= $comparison->asignaturaDestino->numero_creditos,
            ];
        });
        $approved = $comparisons->where('approved', true);
        $approvedIds = $approved->pluck('destination_id');
        $pending = ($result->mallaDestino?->asignaturas ?? collect())->whereNotIn('id', $approvedIds)->groupBy('nivel_ciclo');
        $assets = [];
        foreach (['image1.png', 'image3.png', 'image4.png', 'image5.png'] as $name) {
            $assets[$name] = 'data:image/png;base64,'.base64_encode(file_get_contents(resource_path('report-assets/'.$name)));
        }

        $html = view('reports.homologation', compact('solicitud', 'result', 'background', 'comparisons', 'approved', 'pending', 'number', 'assets', 'texts'))->render();
        $pdf = new Dompdf(new Options(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Sans']));
        $pdf->setPaper('A4');
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->render();

        return $pdf->output();
    }
}
