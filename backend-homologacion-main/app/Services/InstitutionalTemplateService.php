<?php

namespace App\Services;

use App\Models\InstitutionalTemplate;
use App\Models\Solicitud;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\TemplateProcessor;
use ZipArchive;

class InstitutionalTemplateService
{
    public const TEXTS = ['numero', 'antecedentes', 'analisis', 'conclusiones', 'recomendaciones', 'fundamentos', 'disposiciones'];

    public const ROWS = ['fila', 'origen', 'destino', 'creditos_origen', 'creditos_destino', 'coincidencia', 'ciclo', 'observacion', 'ciclo_origen', 'calificacion_origen', 'calificacion_destino', 'resultado'];

    public const FIELDS = ['estudiante', 'cedula', 'correo', 'carrera', 'facultad', 'tramite', 'fecha', 'expediente', 'coordinador', 'universidad_origen', 'carrera_origen', 'malla_origen', 'malla_destino', 'total_creditos', 'resultado_oficial', 'consejo_fecha', 'consejo_referencia'];

    public function upload(UploadedFile $file, array $data, int $userId): InstitutionalTemplate
    {
        abort_unless(in_array($data['tipo'], ['informe', 'resolucion'], true), 422, 'Solo se admiten plantillas de informe técnico y resolución.');
        $zip = new ZipArchive;
        abort_unless($zip->open($file->getRealPath()) === true, 422, 'La plantilla debe ser un DOCX válido.');
        try {
            abort_if($zip->numFiles > 300, 422, 'La plantilla contiene demasiados archivos.');
            $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $info = $zip->statIndex($i);
                $name = $info['name'];
                $total += $info['size'];
                abort_if($total > 20 * 1024 * 1024 || str_contains($name, '..') || preg_match('~(?:embeddings/|vbaProject|\.bin$|\.svg$|\.wmf$|\.emf$)~i', $name), 422, 'El DOCX contiene elementos incrustados no admitidos o supera el tamaño permitido.');
                if (str_ends_with($name, '.xml') || str_ends_with($name, '.rels')) {
                    $xml = $zip->getFromIndex($i);
                    abort_if(stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false || preg_match('~TargetMode\s*=\s*["\']External~i', $xml) || stripos($xml, 'altChunk') !== false, 422, 'El DOCX no puede contener vínculos externos, entidades ni contenido activo.');
                }
            }
            abort_unless($zip->locateName('word/document.xml') !== false, 422, 'No se encontró el documento principal del DOCX.');
        } finally {
            $zip->close();
        }
        Settings::setOutputEscapingEnabled(true);
        $processor = new TemplateProcessor($file->getRealPath());
        $variables = $processor->getVariables();
        $allowed = [...self::FIELDS, ...self::TEXTS, ...self::ROWS];
        abort_if(array_diff($variables, $allowed) !== [], 422, 'Marcadores no admitidos: '.implode(', ', array_diff($variables, $allowed)));
        $required = ['estudiante', 'cedula', 'carrera'];
        if ($data['tipo'] === 'resolucion') {
            $required = [...$required, 'numero', 'antecedentes', 'fundamentos', 'disposiciones', 'resultado_oficial'];
        }
        if ($data['tipo'] === 'informe') {
            $required = [...$required, 'conclusiones'];
        }
        abort_if(array_diff($required, $variables) !== [], 422, 'Faltan marcadores obligatorios: '.implode(', ', array_diff($required, $variables)));
        $path = $file->store('plantillas-institucionales', 'local');
        try {
            return DB::transaction(function () use ($data, $userId, $path, $variables) {
                DB::table('carreras')->where('id', $data['carrera_id'])->lockForUpdate()->first();
                $version = (int) InstitutionalTemplate::where('carrera_id', $data['carrera_id'])->where('tipo', $data['tipo'])->where('tramite', $data['tramite'])->max('version') + 1;

                return InstitutionalTemplate::create([...$data, 'version' => $version, 'ruta' => $path, 'sha256' => hash_file('sha256', Storage::disk('local')->path($path)), 'variables' => $variables, 'creado_por' => $userId]);
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }
    }

    public function data(Solicitud $s, array $texts = []): array
    {
        $s->loadMissing(['estudiante', 'carrera.facultad', 'coordinador', 'resultado.mallaOrigen', 'resultado.mallaDestino', 'comparacionesAsignaturas.asignaturasOrigen', 'comparacionesAsignaturas.asignaturaOrigen', 'comparacionesAsignaturas.asignaturaDestino', 'tramiteProceso.tipoTramite', 'decanatoExpediente']);

        return [...array_fill_keys(self::TEXTS, ''), 'numero' => 'UEB-'.now()->year.'-'.$s->id, 'estudiante' => $s->estudiante->nombres_completos, 'cedula' => $s->estudiante->cedula, 'correo' => $s->estudiante->email, 'carrera' => $s->carrera->nombre, 'facultad' => $s->carrera->facultad?->nombre ?? '', 'tramite' => $s->isRecognition() ? 'Reconocimiento' : 'Homologación', 'fecha' => now('America/Guayaquil')->format('d/m/Y'), 'expediente' => (string) $s->id, 'coordinador' => $s->coordinador->nombres_completos, 'universidad_origen' => $s->procedencia_estudios, 'carrera_origen' => $s->carrera_origen ?? '', 'malla_origen' => $s->resultado?->mallaOrigen?->nombre ?? '', 'malla_destino' => $s->resultado?->mallaDestino?->nombre ?? '', 'total_creditos' => (string) ($s->resultado?->total_creditos_reconocidos ?? 0), 'resultado_oficial' => $s->decanatoExpediente?->consejo_resultado ?? 'Sin decisión oficial registrada', 'consejo_fecha' => $s->decanatoExpediente?->consejo_fecha?->format('d/m/Y') ?? '', 'consejo_referencia' => $s->decanatoExpediente?->consejo_referencia ?? '', ...array_intersect_key($texts, array_flip(self::TEXTS))];
    }

    public function rows(Solicitud $s): array
    {
        $comparisons = $s->isRecognition()
            ? $s->comparacionesAsignaturas->sortBy(fn ($c) => is_numeric($c->asignaturaDestino?->nivel_ciclo) ? (int) $c->asignaturaDestino->nivel_ciclo : PHP_INT_MAX)
            : $s->comparacionesAsignaturas;

        return $comparisons->values()->map(function ($c, $i) use ($s): array {
            $sources = $c->asignaturasOrigen->isNotEmpty() ? $c->asignaturasOrigen : collect([$c->asignaturaOrigen]);

            return ['fila' => (string) ($i + 1), 'origen' => $sources->map(fn ($a) => $a->codigo_asignatura.' · '.$a->nombre_asignatura)->implode(' + '), 'destino' => $c->asignaturaDestino->codigo_asignatura.' · '.$c->asignaturaDestino->nombre_asignatura, 'creditos_origen' => (string) $sources->sum('numero_creditos'), 'creditos_destino' => (string) $c->asignaturaDestino->numero_creditos, 'coincidencia' => (string) $c->porcentaje_coincidencia.' %', 'ciclo' => (string) $c->asignaturaDestino->nivel_ciclo, 'observacion' => $c->observacion ?? '', 'ciclo_origen' => $sources->pluck('nivel_ciclo')->implode(' / '), 'calificacion_origen' => $c->calificacion_origen ?? 'N/R', 'calificacion_destino' => $c->calificacion_destino ?? 'N/R', 'resultado' => $s->acceptsSimilarity((float) $c->porcentaje_coincidencia) && $sources->sum('numero_creditos') >= $c->asignaturaDestino->numero_creditos ? 'Aprueba' : 'No aprueba'];
        })->all();
    }

    public function render(InstitutionalTemplate $template, array $values, array $rows = []): string
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($template->ruta) && hash_equals($template->sha256, hash('sha256', $disk->get($template->ruta))), 409, 'La plantilla cambió o no está disponible. Cargue otra versión.');
        $directory = storage_path('framework/cache/docx-'.Str::uuid());
        mkdir($directory, 0700, true);
        $oldTemp = Settings::getTempDir();
        Settings::setTempDir($directory);
        Settings::setOutputEscapingEnabled(true);
        try {
            $processor = new TemplateProcessor($disk->path($template->ruta));
            if (in_array('fila', $template->variables, true)) {
                $processor->cloneRowAndSetValues('fila', $rows ?: [array_fill_keys(self::ROWS, 'Sin equivalencias registradas')]);
            }
            $processor->setValues(array_map(fn ($v) => str_replace(["\r\n", "\n", "\r"], ' ', (string) $v), $values));
            $processor->saveAs($directory.'/documento.docx');
            $word = IOFactory::load($directory.'/documento.docx');
            $html = IOFactory::createWriter($word, 'HTML')->getContent();
            if ($template->tipo === 'informe' && ! in_array('fila', $template->variables, true) && $rows !== []) {
                $html = str_replace('</body>', $this->equivalenceTable($values, $rows).'</body>', $html);
            }
            $options = new Options(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isJavascriptEnabled' => false, 'chroot' => $directory, 'tempDir' => $directory, 'fontCache' => $directory, 'defaultFont' => 'DejaVu Sans']);
            $pdf = new Dompdf($options);
            $pdf->setPaper('A4');
            $pdf->loadHtml($html, 'UTF-8');
            $pdf->render();

            return $pdf->output();
        } finally {
            Settings::setTempDir($oldTemp);
            File::deleteDirectory($directory);
        }
    }

    private function equivalenceTable(array $values, array $rows): string
    {
        $escape = fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $origin = $escape($values['universidad_origen'] ?? 'Institución de origen');
        $careerOrigin = $escape($values['carrera_origen'] ?? 'Carrera de origen');
        $career = $escape($values['carrera'] ?? 'Carrera de destino');
        $table = '<div style="margin-top:20px;font-size:10px"><p>Tabla 1. Equivalencia por asignatura</p><table style="width:100%;border-collapse:collapse;table-layout:fixed;font-size:9px"><colgroup><col style="width:5%"><col style="width:6%"><col style="width:26%"><col style="width:7%"><col style="width:6%"><col style="width:26%"><col style="width:7%"><col style="width:17%"></colgroup>';
        $table .= '<thead><tr><th colspan="4" style="background:#fae6d9;border:1px solid #555">'.$origin.'</th><th colspan="3" style="background:#e3efd8;border:1px solid #555">Universidad Estatal de Bolívar</th><th rowspan="3" style="background:#e3efd8;border:1px solid #555">Informe final</th></tr>';
        $table .= '<tr><th colspan="4" style="background:#fae6d9;border:1px solid #555">'.$careerOrigin.'</th><th colspan="3" style="background:#e3efd8;border:1px solid #555">'.$career.'</th></tr><tr><th colspan="4" style="background:#fae6d9;border:1px solid #555">Malla de origen / antigua</th><th colspan="3" style="background:#e3efd8;border:1px solid #555">Malla de destino / vigente</th></tr><tr>';
        foreach (['No.', 'Ciclo', 'Asignatura', 'Calif.', 'Ciclo', 'Asignatura', 'Calif.', 'Resultado'] as $index => $title) {
            $table .= '<th style="padding:5px;border:1px solid #555;background:'.($index < 4 ? '#fae6d9' : '#e3efd8').'">'.$title.'</th>';
        }
        $table .= '</tr></thead><tbody>';
        foreach ($rows as $row) {
            $table .= '<tr>';
            foreach (['fila', 'ciclo_origen', 'origen', 'calificacion_origen', 'ciclo', 'destino', 'calificacion_destino', 'resultado'] as $index => $key) {
                $table .= '<td style="padding:5px;vertical-align:middle;border:1px solid #555;overflow-wrap:break-word;background:'.($index < 4 ? '#fae6d9' : '#e3efd8').'">'.$escape($row[$key] ?? 'N/R').'</td>';
            }
            $table .= '</tr>';
        }

        return $table.'</tbody></table><p>Fuente: equivalencias registradas en el expediente. N/R: dato no registrado.</p></div>';
    }
}
