<?php

namespace App\Http\Controllers\Api\Coordinator;

use App\AcademicLevel;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Coordinator\StoreSubjectRequest;
use App\Services\CoordinatorAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SubjectImportController extends Controller
{
    private const HEADERS = ['codigo_asignatura', 'nombre_asignatura', 'numero_creditos', 'nivel_ciclo'];

    public function template(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $stream = fopen('php://output', 'w');
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, self::HEADERS, ';', '"', '');
            fputcsv($stream, ['MAT-001', 'Asignatura de ejemplo (reemplazar)', 4, '1'], ';', '"', '');
            fclose($stream);
        }, 'plantilla-asignaturas.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function store(Request $request, int $malla, CoordinatorAccessService $access): JsonResponse
    {
        $access->curriculum($request->user(), $malla);
        $request->validate(['archivo' => ['required', 'file', 'mimes:csv,txt', 'max:2048'], 'confirmar' => ['required', 'boolean']]);
        $contents = file_get_contents($request->file('archivo')->getRealPath());
        abort_unless(mb_check_encoding($contents, 'UTF-8'), 422, 'Guarda el archivo como CSV UTF-8.');
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, preg_replace('/^\xEF\xBB\xBF/', '', $contents));
        rewind($stream);
        $firstLine = fgets($stream);
        abort_if($firstLine === false, 422, 'El archivo está vacío.');
        $firstLine = rtrim($firstLine, "\r\n");
        $delimiter = str_getcsv($firstLine, ';', '"', '') === self::HEADERS ? ';' : ',';
        abort_unless(str_getcsv($firstLine, $delimiter, '"', '') === self::HEADERS, 422, 'Las columnas deben ser: '.implode(', ', self::HEADERS).'.');
        $input = [];
        $line = 1;
        while (($values = fgetcsv($stream, null, $delimiter, '"', '')) !== false) {
            $line++;
            if (count($values) === 1 && trim($values[0] ?? '') === '') {
                continue;
            }
            abort_if(count($input) >= 1000, 422, 'El máximo es de 1000 asignaturas por archivo.');
            $input[] = ['fila' => $line, 'values' => array_map(fn ($value) => trim($value ?? ''), $values)];
        }
        fclose($stream);
        abort_if($input === [], 422, 'El archivo no contiene asignaturas.');

        return DB::transaction(function () use ($request, $access, $malla, $input): JsonResponse {
            $curriculum = $access->curricula($request->user())->lockForUpdate()->findOrFail($malla);
            $existing = $curriculum->asignaturas()->get()->keyBy(fn ($subject) => mb_strtoupper($subject->codigo_asignatura));
            $seen = [];
            $rows = [];
            $new = [];
            foreach ($input as $entry) {
                $values = $entry['values'];
                $data = count($values) === 4 ? array_combine(self::HEADERS, $values) : [];
                $code = mb_strtoupper($data['codigo_asignatura'] ?? '');
                $data['codigo_asignatura'] = $code;
                $data['nivel_ciclo'] = AcademicLevel::normalize($data['nivel_ciclo'] ?? '');
                $rules = (new StoreSubjectRequest)->rules();
                $rules['nivel_ciclo'] = [...$rules['nivel_ciclo'], 'integer', 'max:'.($curriculum->carrera?->numero_ciclos ?? 10)];
                $validator = Validator::make($data, $rules);
                $errors = count($values) !== 4 ? ['La fila debe tener exactamente cuatro columnas.'] : $validator->errors()->all();
                if (isset($seen[$code])) {
                    $errors[] = 'El código se repite dentro del archivo.';
                }
                $seen[$code] = true;
                $subject = $existing->get($code);
                if ($subject && $errors === [] && ($subject->nombre_asignatura !== $data['nombre_asignatura'] || $subject->numero_creditos != $data['numero_creditos'] || (string) $subject->nivel_ciclo !== $data['nivel_ciclo'])) {
                    $errors[] = 'El código ya existe con otros datos. No se sobrescribe.';
                }
                $status = $errors !== [] ? 'error' : ($subject ? 'existente' : 'nuevo');
                $rows[] = ['fila' => $entry['fila'], 'codigo' => $code, 'nombre' => $data['nombre_asignatura'] ?? '', 'estado' => $status, 'detalle' => implode(' ', $errors) ?: ($subject ? 'Ya registrada; se conserva.' : 'Datos válidos.')];
                if ($status === 'nuevo') {
                    $new[] = $data;
                }
            }
            $errors = count(array_filter($rows, fn ($row) => $row['estado'] === 'error'));
            $confirmed = $request->boolean('confirmar');
            abort_if($confirmed && $errors > 0, 422, 'Corrige las filas con errores y vuelve a validar. No se importó ninguna asignatura.');
            if ($confirmed) {
                foreach ($new as $data) {
                    $curriculum->asignaturas()->create($data);
                }
            }

            return response()->json(['success' => true, 'data' => ['filas' => $rows, 'nuevos' => count($new), 'existentes' => count($rows) - count($new) - $errors, 'errores' => $errors, 'confirmado' => $confirmed], 'message' => $confirmed ? 'Asignaturas importadas correctamente.' : 'Archivo validado. Revisa antes de confirmar.']);
        });
    }
}
