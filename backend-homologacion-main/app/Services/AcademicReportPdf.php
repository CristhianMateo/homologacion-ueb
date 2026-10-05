<?php

namespace App\Services;

use App\Models\Solicitud;
use Illuminate\Support\Str;

class AcademicReportPdf
{
    /** @var list<string> */
    private array $pages = [];

    private string $content = '';

    private float $y = 0;

    private int $requestId = 0;

    /** Informe A4 con fuentes estándar PDF: compatible con Windows sin librerías adicionales. */
    public function render(Solicitud $solicitud): string
    {
        $this->pages = [];
        $this->content = '';
        $this->requestId = $solicitud->id;
        $this->newPage();
        $result = $solicitud->resultado;
        $background = $solicitud->estudiante->antecedentesAcademicos->sortByDesc('id')->first();
        $this->section('1. Datos del expediente');
        foreach ([
            'Estudiante' => $solicitud->estudiante->nombres_completos,
            'Identificación' => $solicitud->estudiante->cedula,
            'Institución de origen' => $solicitud->procedencia_estudios,
            'Carrera de origen' => $background?->carrera_origen ?? 'No registrada',
            'Carrera de destino' => $solicitud->carrera->nombre,
            'Trámite' => $solicitud->tramiteProceso->tipoTramite->nombre.' / '.$solicitud->tramiteProceso->tipoProceso->nombre,
        ] as $label => $value) {
            $this->paragraph($label.': '.$value);
        }
        $criteria = $result->criterios_aplicados;
        if ($criteria) {
            $this->paragraph('Mallas evaluadas: '.$criteria['malla_origen'].' / '.$criteria['malla_destino']);
        }
        $this->section('2. Comparación de asignaturas y créditos');
        $this->tableHeader();
        $rows = $criteria['asignaturas'] ?? $solicitud->comparacionesAsignaturas->map(fn ($comparison): array => [
            'origen' => $comparison->asignaturaOrigen->codigo_asignatura.' · '.$comparison->asignaturaOrigen->nombre_asignatura,
            'destino' => $comparison->asignaturaDestino->codigo_asignatura.' · '.$comparison->asignaturaDestino->nombre_asignatura,
            'creditos_origen' => $comparison->asignaturaOrigen->numero_creditos,
            'creditos_destino' => $comparison->asignaturaDestino->numero_creditos,
            'coincidencia' => $comparison->porcentaje_coincidencia,
            'creditos_reconocidos' => (float) $comparison->porcentaje_coincidencia >= config('homologacion.coincidencia_minima') ? $comparison->asignaturaDestino->numero_creditos : 0,
        ])->all();
        foreach ($rows as $index => $row) {
            $cells = [$this->wrap($row['origen'], 140, 8.5), $this->wrap($row['destino'], 145, 8.5), [(string) $row['creditos_origen']], [(string) $row['creditos_destino']], [number_format((float) $row['coincidencia'], 1).'%'], [(string) $row['creditos_reconocidos']]];
            $height = 12 * max(array_map('count', $cells)) + 14;
            if ($this->y - $height < 76) {
                $this->newPage();
                $this->tableHeader();
            }
            if ($index % 2 === 0) {
                $this->rectangle(44, $this->y - $height, 507, $height, '0.95 0.97 0.99');
            }
            foreach ($cells as $column => $lines) {
                foreach ($lines as $line => $text) {
                    $this->text([49, 199, 354, 399, 444, 499][$column], $this->y - 15 - $line * 12, $text, 8.5);
                }
            }
            $this->y -= $height;
            $this->line(44, $this->y, 551, $this->y);
        }
        $this->section('3. Resultado del análisis académico');
        $this->paragraph('Créditos reconocidos: '.$result->total_creditos_reconocidos.' / '.($result->total_creditos_destino ?? 'No registrado'));
        $this->paragraph('Cobertura de la malla de destino: '.($result->porcentaje_cobertura === null ? 'No registrada' : number_format($result->porcentaje_cobertura, 2).'%'));
        $this->ensureSpace(50);
        $this->rectangle(44, $this->y - 40, 507, 36, '0.90 0.94 0.98');
        $label = ['total' => 'HOMOLOGACIÓN TOTAL', 'parcial' => 'HOMOLOGACIÓN PARCIAL', 'rechazada' => 'RECHAZADO'][$result->conclusion_general];
        $this->text(57, $this->y - 26, 'RESULTADO: '.$label, 12, true);
        $this->y -= 52;
        if ($criteria) {
            $this->paragraph('Criterios aplicados: coincidencia mínima '.$criteria['coincidencia_minima'].'%; cobertura parcial desde '.$criteria['cobertura_parcial_minima'].'%; total desde '.$criteria['cobertura_total_minima'].'% y todas las asignaturas cubiertas.', 9);
            $this->paragraph('Las equivalencias se estiman por similitud de nombres. El informe documenta el análisis y no sustituye una resolución institucional.', 9);
        }
        $this->section('4. Observaciones');
        $this->paragraph($result->observacion ?: 'Sin observaciones adicionales.');
        foreach ($solicitud->comparacionesAsignaturas as $comparison) {
            if ($comparison->observacion && $comparison->observacion !== 'Coincidencia automática por nombre normalizado.') {
                $this->paragraph($comparison->asignaturaDestino->codigo_asignatura.': '.$comparison->observacion, 9);
            }
        }
        $this->section('5. Responsables y fecha');
        $this->paragraph('Fecha de emisión: '.now()->format('d/m/Y H:i'));
        $signatureLines = $this->wrap($result->coordinador->nombres_completos, 210, 9);
        $this->ensureSpace(88 + count($signatureLines) * 12);
        $this->y -= 48;
        $this->line(54, $this->y, 274, $this->y);
        $this->line(320, $this->y, 540, $this->y);
        foreach ($signatureLines as $index => $name) {
            $this->text(54, $this->y - 16 - $index * 12, $name, 9);
        }
        $this->text(54, $this->y - 20 - count($signatureLines) * 12, 'Coordinación académica', 9, true);
        $this->text(320, $this->y - 16, 'Autoridad académica', 9, true);
        $this->text(320, $this->y - 32, 'Firma y sello institucional', 9);
        $this->pages[] = $this->content;

        return $this->document();
    }

    private function newPage(): void
    {
        if ($this->content !== '') {
            $this->pages[] = $this->content;
        }
        $this->content = '';
        $this->rectangle(44, 750, 507, 48, '0.09 0.22 0.39');
        $this->text(56, 776, 'UNIVERSIDAD ESTATAL DE BOLÍVAR', 13, true, '1 1 1');
        $this->text(56, 759, 'INFORME ACADÉMICO DE HOMOLOGACIÓN', 10, true, '1 1 1');
        $this->text(44, 732, 'Expediente N.º '.$this->requestId.'  |  Coordinación académica', 9);
        $this->line(44, 723, 551, 723);
        $this->y = 704;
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
        $this->text(44, $this->y, $title, 11, true);
        $this->y -= 22;
    }

    private function paragraph(string $text, float $size = 10): void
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

    /** Anchuras conservadoras de Helvetica para respetar los márgenes también con mayúsculas. */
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

    private function tableHeader(): void
    {
        $this->ensureSpace(60);
        $this->rectangle(44, $this->y - 32, 507, 32, '0.09 0.22 0.39');
        foreach (['Asignatura de origen', 'Asignatura de destino', 'Créd.', 'Créd.', 'Coincid.', 'Recon.'] as $index => $label) {
            $this->text([49, 199, 354, 399, 444, 499][$index], $this->y - 13, $label, 8, true, '1 1 1');
        }
        $this->text(354, $this->y - 25, 'origen', 7, false, '1 1 1');
        $this->text(399, $this->y - 25, 'destino', 7, false, '1 1 1');
        $this->text(499, $this->y - 25, 'créditos', 7, false, '1 1 1');
        $this->y -= 32;
    }

    private function text(float $x, float $y, string $text, float $size, bool $bold = false, string $color = '0.09 0.16 0.25'): void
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
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
        ];
        foreach ($this->pages as $index => $page) {
            $this->content = $page;
            $this->line(44, 59, 551, 59);
            $this->text(44, 43, 'UEB | Informe académico | Expediente '.$this->requestId, 8);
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
