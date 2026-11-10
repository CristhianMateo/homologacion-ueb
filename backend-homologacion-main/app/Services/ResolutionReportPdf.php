<?php

namespace App\Services;

use App\Models\DecanatoExpediente;
use App\Models\User;
use Carbon\CarbonImmutable;
use Dompdf\Dompdf;
use Dompdf\Options;

class ResolutionReportPdf
{
    public function render(DecanatoExpediente $expediente, array $content): string
    {
        $pdf = new Dompdf(new Options(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Sans']));
        $pdf->setPaper('A4');
        $pdf->loadHtml($this->html($expediente, $content), 'UTF-8');
        $pdf->render();
        $font = $pdf->getFontMetrics()->getFont('DejaVu Sans');
        $pdf->getCanvas()->page_text(455, 807, 'Página {PAGE_NUM} de {PAGE_COUNT}', $font, 7, [0.35, 0.35, 0.35]);

        return $pdf->output();
    }

    public function html(DecanatoExpediente $expediente, array $content): string
    {
        $expediente->loadMissing(['solicitud.estudiante', 'solicitud.carrera.facultad', 'solicitud.tramiteProceso.tipoTramite']);
        $solicitud = $expediente->solicitud;
        $procedure = $solicitud->isRecognition() ? 'reconocimiento' : 'homologación';
        $dean = $expediente->decano_id ? User::find($expediente->decano_id)?->nombres_completos : null;
        $date = CarbonImmutable::parse($content['fecha_generacion'] ?? now('America/Guayaquil')->toDateString(), 'America/Guayaquil')->locale('es')->isoFormat('D [de] MMMM [de] YYYY');
        $logo = 'data:image/png;base64,'.base64_encode(file_get_contents(resource_path('report-assets/ueb-logo.png')));
        $council = $expediente->consejo_fecha && filled($expediente->consejo_referencia) && ($content['origen_decision'] ?? null) !== 'informe_tecnico';

        return view('reports.resolution', compact('expediente', 'solicitud', 'content', 'procedure', 'dean', 'date', 'logo', 'council'))->render();
    }
}
