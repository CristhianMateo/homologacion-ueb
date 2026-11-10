<?php

namespace Tests\Feature;

use App\Models\Carrera;
use App\Models\DecanatoExpediente;
use App\Models\Facultad;
use App\Models\Solicitud;
use App\Models\TipoTramite;
use App\Models\TramiteProceso;
use App\Models\User;
use App\Services\AcademicReportPdf;
use App\Services\ResolutionReportPdf;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ResolutionReportPdfTest extends TestCase
{
    private function expediente(): DecanatoExpediente
    {
        $faculty = new Facultad(['nombre' => 'Facultad de Ciencias Administrativas, Gestión Empresarial e Informática']);
        $career = (new Carrera(['nombre' => 'Administración de Empresas']))->setRelation('facultad', $faculty);
        $student = new User(['nombres_completos' => 'Ana María Torres Andrade', 'cedula' => '0201234567']);
        $process = (new TramiteProceso)->setRelation('tipoTramite', new TipoTramite(['nombre' => 'homologacion']));
        $request = (new Solicitud)->setRelation('estudiante', $student)->setRelation('carrera', $career)->setRelation('tramiteProceso', $process);
        $request->id = 123;

        return (new DecanatoExpediente)->setRelation('solicitud', $request);
    }

    private function content(): array
    {
        return ['numero' => 'RES-2026-EXP-123-V1', 'fecha_generacion' => '2026-11-09', 'origen_decision' => 'informe_tecnico', 'antecedentes' => 'Se incorpora al expediente el informe técnico académico suscrito por la Coordinación de Carrera.', 'fundamentos' => 'El análisis académico contiene las equivalencias de asignaturas y los créditos reconocidos conforme al informe técnico.', 'disposiciones' => "PRIMERO. Acoger el resultado académico consignado en el informe técnico del expediente.\nSEGUNDO. Remitir la resolución firmada a la Coordinación de Carrera para continuar el trámite y comunicar el resultado al estudiante."];
    }

    public function test_reference_layout_escapes_content_and_does_not_invent_council_decisions(): void
    {
        $e = $this->expediente();
        $content = $this->content();
        $content['fundamentos'] = '<script>inseguro</script>';
        $html = app(ResolutionReportPdf::class)->html($e, $content);
        $this->assertStringContainsString('DECANATO', $html);
        $this->assertStringContainsString('9 de noviembre de 2026', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('decisión del Consejo', $html);
        $e->consejo_fecha = '2026-11-05';
        $e->consejo_referencia = 'CD-2026-001';
        $content['origen_decision'] = 'consejo';
        $html = app(ResolutionReportPdf::class)->html($e, $content);
        $this->assertStringContainsString('CD-2026-001', $html);
        $this->assertStringContainsString('decisión del Consejo', $html);
    }

    public function test_pdf_renders_short_and_multipage_resolutions_without_losing_the_closing(): void
    {
        $content = $this->content();
        foreach ([false, true] as $long) {
            if ($long) {
                $content['fundamentos'] = implode("\n", array_fill(0, 35, $content['fundamentos']));
            }
            $pdf = app(AcademicReportPdf::class)->renderResolution($this->expediente(), $content);
            $this->assertStringStartsWith('%PDF-', $pdf);
            $path = tempnam(sys_get_temp_dir(), 'ueb-resolution-');
            try {
                file_put_contents($path, $pdf);
                $process = new Process(['pdftotext', '-layout', $path, '-']);
                $process->mustRun();
                $text = $process->getOutput();
                $this->assertStringContainsString('RESUELVE', $text);
                $this->assertStringContainsString('c.c. Archivo', $text);
                $this->assertStringContainsString('DECANO/A', $text);
                $this->assertStringContainsString('Página 1 de', $text);
                $this->assertSame($long, substr_count($text, 'DECANATO') > 1);
                if (! $long && getenv('UEB_RESOLUTION_PREVIEW_PATH')) {
                    file_put_contents(getenv('UEB_RESOLUTION_PREVIEW_PATH'), $pdf);
                }
            } finally {
                unlink($path);
            }
        }
    }
}
