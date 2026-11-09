<?php

namespace App\Services;

use App\Models\DecanatoExpediente;
use App\Models\Solicitud;
use Illuminate\Support\Str;

class AcademicReportPdf
{
    /** @var list<string> */
    private array $pages = [];

    private string $content = '';

    private float $y = 0;

    private int $requestId = 0;

    private string $reportTitle = '';

    private string $footerLabel = 'Informe académico';

    /** Memorando académico A4; los datos ausentes no se sustituyen por información ficticia. */
    public function render(Solicitud $solicitud, array $texts = []): string
    {
        $hasReportNumber = filled($texts['numero'] ?? null);
        $texts = $this->editableTexts($solicitud, $texts);
        $this->footerLabel = 'Informe académico';
        $this->pages = [];
        $this->content = '';
        $this->requestId = $solicitud->id;
        $recognition = $solicitud->tramiteProceso->tipoTramite->nombre === 'reconocimiento';
        $this->reportTitle = $recognition ? 'ESTUDIO DE RECONOCIMIENTO POR CAMBIO DE MALLA' : 'ESTUDIO DE HOMOLOGACIÓN';
        $this->newPage();
        $result = $solicitud->resultado;
        $background = $solicitud->estudiante->antecedentesAcademicos->sortByDesc('id')->first();
        $student = $solicitud->estudiante->nombres_completos;
        $career = $solicitud->carrera->nombre;
        $criteria = $result->criterios_aplicados ?? [];
        $subjects = $result->mallaDestino?->asignaturas ?? collect();
        $rows = $criteria['asignaturas'] ?? $solicitud->comparacionesAsignaturas->map(function ($comparison) use ($solicitud): array {
            $sources = $comparison->asignaturasOrigen->isNotEmpty() ? $comparison->asignaturasOrigen : collect([$comparison->asignaturaOrigen]);
            $credits = $sources->sum('numero_creditos');

            return [
                'origen' => $sources->map(fn ($source) => $source->codigo_asignatura.' · '.$source->nombre_asignatura)->implode(' + '),
                'destino' => $comparison->asignaturaDestino->codigo_asignatura.' · '.$comparison->asignaturaDestino->nombre_asignatura,
                'creditos_origen' => $credits, 'creditos_destino' => $comparison->asignaturaDestino->numero_creditos,
                'coincidencia' => (float) $comparison->porcentaje_coincidencia,
                'ciclo' => $comparison->asignaturaDestino->nivel_ciclo,
                'ciclo_origen' => $sources->pluck('nivel_ciclo')->implode(' / '),
                'calificacion_origen' => $comparison->calificacion_origen,
                'calificacion_destino' => $comparison->calificacion_destino,
                'creditos_reconocidos' => $solicitud->acceptsSimilarity((float) $comparison->porcentaje_coincidencia) && $credits >= $comparison->asignaturaDestino->numero_creditos ? $comparison->asignaturaDestino->numero_creditos : 0,
            ];
        })->all();
        foreach ($rows as &$row) {
            $subject = $subjects->first(fn ($subject) => $subject->codigo_asignatura.' · '.$subject->nombre_asignatura === $row['destino']);
            $row['ciclo'] ??= $subject?->nivel_ciclo ?? 'No registrado';
        }
        unset($row);
        if ($recognition) {
            $rows = collect($rows)->sortBy(fn ($row) => is_numeric($row['ciclo'] ?? null) ? (int) $row['ciclo'] : PHP_INT_MAX)->values()->all();
        }
        $recognized = array_values(array_filter($rows, fn ($row) => $row['creditos_reconocidos'] > 0));
        $pending = array_values(array_filter($rows, fn ($row) => $row['creditos_reconocidos'] <= 0));
        $this->paragraph(($hasReportNumber ? 'Oficio No. ' : 'Memorando No. ').$texts['numero'], 10);
        $this->paragraph('Guaranda, '.now()->locale('es')->translatedFormat('j \d\e F \d\e Y'), 10);
        $this->y -= 12;
        $this->paragraph('Señor/a Decano/a', 11);
        $this->paragraph($solicitud->carrera->facultad?->nombre ?? 'Facultad de la carrera de destino', 10);
        $this->paragraph('En su despacho.', 10);
        $this->section('ASUNTO: '.($recognition ? 'Estudio de reconocimiento de ' : 'Estudio de homologación de ').$student);
        $originCareer = $solicitud->carrera_origen ?: ($background?->carrera_origen ?? 'No registrada');
        $institution = $solicitud->procedencia_estudios ?: ($background?->universidad_origen ?? 'No registrada');
        $this->paragraph('De mi consideración:');
        $this->paragraph('Remito el informe del estudio académico de '.$student.', identificación '.$solicitud->estudiante->cedula.', correspondiente al expediente No. '.$solicitud->id.'.');
        if ($recognition) {
            $this->paragraph('El estudio corresponde al reconocimiento por cambio de malla para la carrera de '.$career.'. Se contrastan las asignaturas de la malla de origen con las de la malla de destino registradas en el expediente.');
        } else {
            $this->paragraph('El estudiante registra estudios de origen en '.$institution.', carrera de '.$originCareer.', y solicita homologación para la carrera de '.$career.' de la Universidad Estatal de Bolívar.');
        }
        $this->paragraph('Período o ciclo de origen registrado: '.($background?->periodo_cursado ?? 'No registrado').'.');
        $this->paragraph('Malla de origen: '.($criteria['malla_origen'] ?? $result->mallaOrigen?->nombre ?? 'No registrada').'.');
        $this->paragraph('Malla de destino: '.($criteria['malla_destino'] ?? $result->mallaDestino?->nombre ?? 'No registrada').'.');
        $this->section('Antecedentes y criterio del estudio');
        $this->paragraph($texts['antecedentes'].' '.$texts['analisis']);
        $this->paragraph('Base normativa y resolución institucional aplicable: pendiente de configuración.', 9);
        if ($rows !== [] && (! $recognition || $recognized !== [] || $solicitud->comparacionesAsignaturas->isNotEmpty())) {
            $this->section('Cuadro comparativo de asignaturas');
            $this->paragraph('Origen: '.$institution.' / '.$originCareer, 10);
            $this->paragraph('Destino: Universidad Estatal de Bolívar / '.$career, 10);
            $this->y -= 6;
            $tableRows = array_map(fn ($row, $index) => [
                (string) ($index + 1), (string) ($row['ciclo_origen'] ?? 'N/R'), $row['origen'],
                isset($row['calificacion_origen']) ? number_format((float) $row['calificacion_origen'], 2, ',', '') : 'N/R',
                (string) $row['ciclo'], $row['destino'],
                isset($row['calificacion_destino']) ? number_format((float) $row['calificacion_destino'], 2, ',', '') : 'N/R',
                $row['creditos_reconocidos'] > 0 ? 'Aprueba' : 'No aprueba',
            ], $rows, array_keys($rows));
            $this->table(['No.', 'Ciclo origen', 'Asignatura de origen', 'Calif.', 'Ciclo destino', 'Asignatura de destino', 'Calif.', 'Resultado'], [24, 36, 132, 38, 36, 132, 38, 71], $tableRows, 7.5, 4);
            $this->paragraph('N/R: calificación no registrada en el expediente.', 9);
        }
        $this->section('Conclusiones y recomendaciones');
        $this->paragraph($texts['conclusiones']);
        $this->paragraph('Créditos reconocidos: '.$result->total_creditos_reconocidos);
        if ($result->total_creditos_destino !== null) {
            $this->paragraph('Créditos de la malla de destino: '.$result->total_creditos_destino.'. Cobertura: '.number_format((float) $result->porcentaje_cobertura, 2, ',', '.').'%.');
        }
        $conclusion = $recognition
            ? ($recognized === [] ? 'Sin asignaturas reconocidas' : 'Reconocimiento por cambio de malla')
            : ['total' => 'Homologación total', 'parcial' => 'Homologación parcial', 'rechazada' => 'Sin cobertura suficiente para homologación'][$result->conclusion_general];
        $this->paragraph('RESULTADO: '.$conclusion.'.');
        if ($recognized !== [] && isset($criteria['cobertura_parcial_minima'], $criteria['cobertura_total_minima'])) {
            $this->paragraph('Criterios de cobertura aplicados: parcial desde '.$criteria['cobertura_parcial_minima'].'%; total desde '.$criteria['cobertura_total_minima'].'% con todas las asignaturas cubiertas.', 9);
            if ($result->conclusion_general === 'rechazada' && $recognized !== []) {
                $this->paragraph('La cobertura registrada no alcanza el mínimo aplicado al resultado general. Las equivalencias válidas se detallan individualmente.');
            }
        }
        if ($recognized === []) {
            $this->paragraph($recognition
                ? 'No existen equivalencias aprobadas. Se emite este estudio para orientar la matrícula en la malla de destino.'
                : 'No se registran asignaturas con equivalencia válida para homologación en este estudio.');
        } else {
            $this->ensureSpace(120);
            $this->paragraph('Las siguientes asignaturas cuentan con equivalencias válidas en el análisis registrado:');
            $this->table(['No.', 'Ciclo', 'Asignaturas reconocidas'], [32, 80, 395], array_map(fn ($row, $index) => [(string) ($index + 1), $row['ciclo'], $row['destino']], $recognized, array_keys($recognized)));
        }
        if ($pending !== []) {
            $this->ensureSpace(140);
            $this->paragraph('Se recomienda revisar la matrícula de las siguientes asignaturas pendientes, según los prerrequisitos y la programación académica.');
            $this->table(['Ciclo', 'Asignaturas pendientes para matrícula'], [80, 427], array_map(fn ($row) => [$row['ciclo'], $row['destino']], $pending));
        } elseif ($rows === []) {
            $this->paragraph('No existe detalle de asignaturas de destino en el resultado registrado; no se genera una lista de matrícula sin esos datos.');
        }
        if ($texts['recomendaciones']) {
            $this->paragraph('Recomendaciones de la coordinación:');
            $this->paragraph($texts['recomendaciones']);
        }
        if ($result->observacion) {
            $this->paragraph('Observaciones de la coordinación:');
            $this->paragraph($result->observacion);
        }
        foreach ($solicitud->comparacionesAsignaturas as $comparison) {
            if ($comparison->observacion && $comparison->observacion !== 'Coincidencia automática por nombre normalizado.') {
                $this->paragraph($comparison->asignaturaDestino->codigo_asignatura.': '.$comparison->observacion, 9);
            }
        }
        $signature = [
            [$result->coordinador->nombres_completos, 11],
            ['Coordinador/a de la carrera de '.$career, 10],
            ['Adjunto: expediente y análisis académico registrados en el sistema.', 9],
        ];
        $signatureHeight = 65 + array_sum(array_map(fn ($line) => 15 * count($this->wrap($line[0], 507, $line[1])), $signature));
        $this->ensureSpace($signatureHeight);
        $this->y -= 10;
        $this->paragraph('Particular que comunico para los trámites correspondientes.');
        $this->paragraph('Atentamente,');
        $this->y -= 10;
        foreach ($signature as [$text, $size]) {
            $this->paragraph($text, $size);
        }
        $this->pages[] = $this->content;

        return $this->document();
    }

    public function editableTexts(Solicitud $solicitud, array $content = []): array
    {
        $criteria = $solicitud->resultado?->criterios_aplicados ?? [];
        $defaults = [
            'numero' => 'EJEMPLO-UEB-'.now()->year.'-'.$solicitud->id.' (numeración provisional)',
            'antecedentes' => 'La comparación corresponde a las equivalencias registradas por la coordinación.',
            'analisis' => 'Coincidencia '.(($criteria['minimo_inclusivo'] ?? true) ? 'mínima de ' : 'mayor a ').($criteria['coincidencia_minima'] ?? $solicitud->minimumSimilarity()).' % y créditos de origen suficientes para cubrir la asignatura de destino.',
            'conclusiones' => 'De acuerdo con el análisis de contenidos y créditos registrado por la coordinación, se detallan a continuación las equivalencias válidas y el alcance del estudio. El resultado corresponde a la malla de destino seleccionada para este expediente.',
            'recomendaciones' => '',
        ];

        return collect($defaults)->map(fn ($value, $key) => filled($content[$key] ?? null) ? $content[$key] : $value)->all();
    }

    public function renderResolution(DecanatoExpediente $expediente, array $content): string
    {
        $s = $expediente->solicitud;
        $this->pages = [];
        $this->content = '';
        $this->requestId = $s->id;
        $this->footerLabel = 'Proyecto de resolución';
        $this->reportTitle = 'PROYECTO DE RESOLUCIÓN - PLANTILLA PROVISIONAL';
        $this->newPage();
        $this->paragraph('Referencia: '.$content['numero']);
        $this->paragraph('Facultad: '.$s->carrera->facultad->nombre);
        $this->paragraph('Estudiante: '.$s->estudiante->nombres_completos.' | Identificación: '.$s->estudiante->cedula);
        $this->paragraph('Carrera: '.$s->carrera->nombre);
        if (($content['origen_decision'] ?? null) === 'informe_tecnico') {
            $this->paragraph('Resultado del informe técnico: '.($content['resultado_academico'] ?? '').'. Fecha de generación: '.($content['fecha_generacion'] ?? ''));
            $this->paragraph('Resolución elaborada desde el expediente para revisión y firma del Decano.');
        } else {
            $this->paragraph('Decisión del Consejo: '.$expediente->consejo_resultado.' | Fecha: '.$expediente->consejo_fecha?->format('d/m/Y'));
            $this->paragraph('Referencia oficial del Consejo: '.$expediente->consejo_referencia);
        }
        foreach (['antecedentes' => 'Antecedentes', 'fundamentos' => 'Fundamentos', 'disposiciones' => 'Disposiciones'] as $key => $title) {
            $this->section($title);
            $this->paragraph($content[$key] ?? '');
        }
        $this->paragraph('Este documento usa una plantilla provisional pendiente de validación institucional. El nombre de una persona o una imagen no acredita firma electrónica.', 9);
        $this->pages[] = $this->content;

        return $this->document();
    }

    private function newPage(): void
    {
        if ($this->content !== '') {
            $this->pages[] = $this->content;
        }
        $this->content = '';
        $this->text(44, 798, 'UNIVERSIDAD ESTATAL DE BOLÍVAR', 14, true);
        $this->text(44, 778, $this->reportTitle, 11, true);
        $this->line(44, 763, 551, 763);
        $this->y = 744;
    }

    /** @param list<string> $headers @param list<int> $widths @param list<list<string>> $rows */
    private function table(array $headers, array $widths, array $rows, float $size = 9, ?int $splitColumn = null): void
    {
        $draw = function (array $cells, bool $header = false) use ($widths, $size, $splitColumn): void {
            $height = 12 * max(array_map('count', $cells)) + 12;
            $x = 44;
            foreach ($cells as $column => $lines) {
                if ($splitColumn !== null) {
                    $this->rectangle($x, $this->y - $height, $widths[$column], $height, $column < $splitColumn ? '0.98 0.90 0.85' : '0.89 0.94 0.85');
                } elseif ($header) {
                    $this->rectangle($x, $this->y - $height, $widths[$column], $height, '0.94 0.94 0.94');
                }
                $this->line($x, $this->y, $x, $this->y - $height);
                foreach ($lines as $index => $text) {
                    $this->text($x + 5, $this->y - 14 - $index * 12, $text, $size, $header);
                }
                $x += $widths[$column];
            }
            $this->line($x, $this->y, $x, $this->y - $height);
            $this->line(44, $this->y, $x, $this->y);
            $this->y -= $height;
            $this->line(44, $this->y, $x, $this->y);
        };
        $headerCells = array_map(fn ($value, $width) => $this->wrap($value, $width - 10, $size), $headers, $widths);
        $headerHeight = 12 * max(array_map('count', $headerCells)) + 12;
        $this->ensureSpace($headerHeight + 60);
        $draw($headerCells, true);
        foreach ($rows as $row) {
            $cells = array_map(fn ($value, $width) => $this->wrap($value, $width - 10, $size), $row, $widths);
            $lineCount = max(array_map('count', $cells));
            $height = 12 * $lineCount + 12;
            if ($this->y - min($height, 744 - $headerHeight - 76) < 76) {
                $this->newPage();
                $draw($headerCells, true);
            }
            for ($offset = 0; $offset < $lineCount;) {
                $availableLines = (int) floor(($this->y - 76 - 12) / 12);
                if ($availableLines < 1) {
                    $this->newPage();
                    $draw($headerCells, true);
                    $availableLines = (int) floor(($this->y - 76 - 12) / 12);
                }
                $length = min($availableLines, $lineCount - $offset);
                $draw(array_map(fn ($lines) => array_slice($lines, $offset, $length), $cells));
                $offset += $length;
            }
        }
        $this->y -= 12;
    }

    private function ensureSpace(float $height): void
    {
        if ($this->y - $height < 76) {
            $this->newPage();
        }
    }

    private function section(string $title): void
    {
        $this->ensureSpace(100);
        $this->y -= 12;
        foreach ($this->wrap($title, 507, 11) as $line) {
            $this->ensureSpace(15);
            $this->text(44, $this->y, $line, 11, true);
            $this->y -= 15;
        }
        $this->y -= 7;
    }

    private function paragraph(string $text, float $size = 11): void
    {
        foreach ($this->wrap($text, 507, $size) as $line) {
            $this->ensureSpace(15);
            $this->text(44, $this->y, $line, $size);
            $this->y -= 15;
        }
    }

    /** @return list<string> */
    private function wrap(string $text, float $width, float $size): array
    {
        $lines = [];
        foreach (explode("\n", str_replace(["\r\n", "\r", "\t"], ["\n", "\n", ' '], $text)) as $paragraph) {
            $line = '';
            foreach (preg_split('/\s+/u', trim($paragraph)) as $word) {
                if ($line !== '' && $this->textWidth($line.' '.$word, $size) > $width) {
                    $lines[] = $line;
                    $line = '';
                }
                // Partir cadenas extensas garantiza que nombres y códigos no invadan otra columna.
                while ($this->textWidth($word, $size) > $width) {
                    $chunk = '';
                    foreach (mb_str_split($word) as $character) {
                        if ($this->textWidth($chunk.$character, $size) > $width) {
                            break;
                        }
                        $chunk .= $character;
                    }
                    $lines[] = $chunk;
                    $word = mb_substr($word, mb_strlen($chunk));
                }
                $line .= ($line !== '' ? ' ' : '').$word;
            }
            $lines[] = $line;
        }

        return $lines;
    }

    /** Anchuras conservadoras para la tipografía del informe para respetar los márgenes también con mayúsculas. */
    private function textWidth(string $text, float $size): float
    {
        $units = 0;
        foreach (str_split(Str::ascii($text)) as $character) {
            $units += match (true) {
                str_contains('ijl.,:;!|\' ', $character) => 280,
                str_contains('WMwm@%', $character) => 1020,
                ctype_upper($character) => 780,
                default => 620,
            };
        }

        return $units * $size / 1000;
    }

    private function text(float $x, float $y, string $text, float $size, bool $bold = false, string $color = '0.08 0.08 0.08'): void
    {
        $encoded = mb_convert_encoding($text, 'Windows-1252', 'UTF-8');
        $escaped = str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', ' ', ' '], $encoded);
        $font = $bold ? 'F2' : 'F1';
        $this->content .= "BT {$color} rg /{$font} {$size} Tf {$x} {$y} Td ({$escaped}) Tj ET\n";
    }

    private function rectangle(float $x, float $y, float $width, float $height, string $color): void
    {
        $this->content .= "q {$color} rg {$x} {$y} {$width} {$height} re f Q\n";
    }

    private function line(float $x1, float $y1, float $x2, float $y2): void
    {
        $this->content .= "q 0.80 0.84 0.89 RG 0.5 w {$x1} {$y1} m {$x2} {$y2} l S Q\n";
    }

    private function document(): string
    {
        $count = count($this->pages);
        $kids = array_map(fn (int $index): string => (5 + $index * 2).' 0 R', array_keys($this->pages));
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.$count.' >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Times-Roman /Encoding /WinAnsiEncoding >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Times-Bold /Encoding /WinAnsiEncoding >>',
        ];
        foreach ($this->pages as $index => $page) {
            $this->content = $page;
            $this->line(44, 59, 551, 59);
            $this->text(44, 43, 'UEB | '.$this->footerLabel.' | Expediente '.$this->requestId, 8);
            $this->text(460, 43, 'Página '.($index + 1).' de '.$count, 8);
            $stream = $this->content;
            $objects[] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents '.(6 + $index * 2).' 0 R >>';
            $objects[] = '<< /Length '.strlen($stream)." >>\nstream\n".$stream.'endstream';
        }
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $index => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($index + 1)." 0 obj\n".$object."\nendobj\n";
        }
        $xref = strlen($pdf);
        $size = count($objects) + 1;
        $pdf .= "xref\n0 {$size}\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf."trailer\n<< /Size {$size} /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }
}
