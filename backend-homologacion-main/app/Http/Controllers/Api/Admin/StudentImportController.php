<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\ImportStudentsRequest;
use App\Models\StudentImport;
use App\Models\StudentRegister;
use App\Services\StudentImportService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class StudentImportController extends Controller
{
    public function template(): Response
    {
        return response("\xEF\xBB\xBF".implode(',', StudentImportService::HEADERS)."\r\npasaporte,AB12345,Nombres,Apellidos,estudiante@example.test,,NOMBRE EXACTO DE LA CARRERA\r\n", 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="plantilla-estudiantes.csv"', 'Cache-Control' => 'private, no-store']);
    }

    public function preview(ImportStudentsRequest $r, StudentImportService $s): JsonResponse
    {
        return response()->json(['data' => $s->preview($r->file('archivo'), $r->filled('carrera_id') ? (int) $r->validated('carrera_id') : null, $r->user())], 201);
    }

    public function confirm(Request $r, int $import, StudentImportService $s): JsonResponse
    {
        try {
            return response()->json(['data' => $s->confirm($import, $r->user())]);
        } catch (QueryException $e) {
            if (in_array((string) $e->getCode(), ['23505', '23000'], true)) {
                abort(409, 'Los datos cambiaron durante la importación. Cargue nuevamente el archivo; no se guardaron cambios parciales.');
            } throw $e;
        }
    }

    public function index(Request $r): JsonResponse
    {
        $data = $r->validate(['search' => ['nullable', 'string', 'max:120'], 'page' => ['nullable', 'integer', 'min:1']]);
        $q = StudentRegister::query()->when($data['search'] ?? null, fn ($q, $v) => $q->where(fn ($q) => $q->whereLike('nombres', '%'.$v.'%')->orWhereLike('apellidos', '%'.$v.'%')->orWhereLike('cedula', '%'.$v.'%')->orWhereLike('email', '%'.$v.'%')));
        if (! $r->user()->hasRole('administrador')) {
            $q->whereIn('carrera_id', $r->user()->carrerasCoordinadas()->pluck('carreras.id'));
        }
        $q->with('carrera:id,nombre');

        return response()->json($q->orderBy('apellidos')->paginate(20));
    }

    public function errors(Request $r, int $import): Response
    {
        $batch = StudentImport::where('usuario_id', $r->user()->id)->findOrFail($import);
        $h = fopen('php://temp', 'r+');
        fwrite($h, "\xEF\xBB\xBF");
        fputcsv($h, ['fila', 'estado', 'detalle'], ',', '"', '');
        foreach ($batch->filas as $row) {
            if ($row['estado'] === 'error') {
                fputcsv($h, [$row['fila'], 'error', implode(' | ', $row['errores'])], ',', '"', '');
            }
        }
        rewind($h);
        $csv = stream_get_contents($h);
        fclose($h);

        return response($csv, 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="errores-importacion.csv"', 'Cache-Control' => 'private, no-store']);
    }
}
