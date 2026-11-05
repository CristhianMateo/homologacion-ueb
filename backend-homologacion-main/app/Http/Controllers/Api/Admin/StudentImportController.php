<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\ImportStudentsRequest;
use App\Http\Requests\Api\Admin\StoreStudentRegisterRequest;
use App\Models\StudentImport;
use App\Models\StudentRegister;
use App\Models\User;
use App\Services\StudentImportService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StudentImportController extends Controller
{
    public function history(Request $request): JsonResponse
    {
        $data = $request->validate(['page' => ['nullable', 'integer', 'min:1']]);

        return response()->json(StudentImport::query()->whereNotNull('confirmado_at')
            ->orderByDesc('confirmado_at')->orderByDesc('id')
            ->paginate(20, ['id', 'confirmado_at', 'resultado'], 'page', $data['page'] ?? 1));
    }

    public function store(StoreStudentRegisterRequest $request, StudentImportService $service): JsonResponse
    {
        try {
            $record = $service->registerManually($request->validated(), $request->user());
        } catch (QueryException $exception) {
            abort_if(in_array((string) $exception->getCode(), ['23505', '23000'], true), 409, 'La identificación o el correo se registró durante la operación. Actualiza el padrón; no se guardaron duplicados.');
            throw $exception;
        }

        return response()->json(['data' => $record->load('carrera:id,nombre,numero_ciclos'), 'message' => 'Estudiante añadido al padrón. Ya puedes seleccionarlo para iniciar su trámite.'], 201);
    }

    public function template(): Response
    {
        return response("\xEF\xBB\xBF".implode(',', StudentImportService::HEADERS_WITH_PARALLEL)."\r\n", 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="plantilla-estudiantes.csv"', 'Cache-Control' => 'private, no-store']);
    }

    public function preview(ImportStudentsRequest $r, StudentImportService $s): JsonResponse
    {
        $destination = $r->user()->hasRole('administrador') && $r->validated('modo') !== 'paralelos'
            ? $r->safe()->only(['facultad_id', 'carrera_id', 'modalidad_id']) : null;

        return response()->json(['data' => $s->preview($r->file('archivo'), $r->filled('carrera_id') ? (int) $r->validated('carrera_id') : null, $r->user(), $r->validated('modo') === 'paralelos', $destination)], 201);
    }

    public function confirm(Request $r, int $import, StudentImportService $s): JsonResponse
    {
        try {
            return response()->json(['data' => $s->confirm($import, $r->user(), $r->boolean('aceptar_advertencias'))]);
        } catch (QueryException $e) {
            if (in_array((string) $e->getCode(), ['23505', '23000'], true)) {
                abort(409, 'Los datos cambiaron durante la importación. Cargue nuevamente el archivo; no se guardaron cambios parciales.');
            } throw $e;
        }
    }

    public function index(Request $r): JsonResponse
    {
        $data = $r->validate(['facultad_id' => ['nullable', 'integer', 'exists:facultades,id'], 'paralelo' => ['nullable', 'string', 'regex:/\A[A-Z0-9]{1,10}\z/'], 'search' => ['nullable', 'string', 'max:120'], 'carrera_id' => ['nullable', 'integer', 'min:1'], 'page' => ['nullable', 'integer', 'min:1'], 'per_page' => ['nullable', 'integer', Rule::in([20, 50, 100])], 'ciclo' => ['nullable', 'integer', 'between:1,10'], 'sin_ciclo' => ['nullable', 'boolean'], 'registro' => ['nullable', 'integer']]);
        $q = $this->registerQuery($r, $data);
        $q->when($data['ciclo'] ?? null, fn ($q, $cycle) => $q->where('ciclo_academico', $cycle));
        if ($r->boolean('sin_ciclo')) {
            $q->whereNull('ciclo_academico');
        }
        $q->when($data['registro'] ?? null, fn ($q, $id) => $q->whereKey($id));
        $q->with(['carrera:id,nombre,numero_ciclos', 'modalidad:id,nombre']);
        $q->with(['account:id', 'account.solicitudesComoEstudiante' => fn ($query) => $query
            ->when(! $r->user()->hasRole('administrador'), fn ($query) => $query->where('coordinador_id', $r->user()->id))
            ->whereHas('tramiteProceso.tipoTramite', fn ($type) => $type->where('nombre', 'reconocimiento'))
            ->whereHas('ultimoHistorialEstado.estadoSolicitud', fn ($state) => $state->whereNotIn('nombre', ['terminado', 'listo', 'cerrado', 'rechazado']))
            ->latest('id')->select(['id', 'estudiante_id', 'carrera_id'])]);

        return response()->json($q->orderBy('apellidos')->orderBy('nombres')->orderBy('id')->paginate($data['per_page'] ?? 20)->through(function (StudentRegister $record): array {
            $active = $record->account?->solicitudesComoEstudiante->first(fn ($request) => $request->carrera_id === $record->carrera_id);

            return [...$record->makeHidden('account')->toArray(), 'reconocimiento_activo_id' => $active?->id];
        }));
    }

    private function registerQuery(Request $request, array $filters): Builder
    {
        abort_unless($request->user()->hasRole(['administrador', 'coordinador']), 403);
        $query = StudentRegister::query()->when($filters['search'] ?? null, fn ($q, $search) => $q->where(fn ($q) => $q->whereLike('nombres', '%'.$search.'%')->orWhereLike('apellidos', '%'.$search.'%')->orWhereLike('cedula', '%'.$search.'%')->orWhereLike('email', '%'.$search.'%')));
        if (! $request->user()->hasRole('administrador')) {
            $query->whereIn('carrera_id', $request->user()->carrerasCoordinadas()->pluck('carreras.id'));
        }

        return $query->when(isset($filters['paralelo']) && $filters['paralelo'] !== '', fn ($q) => $q->where('paralelo', $filters['paralelo']))->when($filters['facultad_id'] ?? null, fn ($q, $faculty) => $q->whereHas('carrera', fn ($c) => $c->where('facultad_id', $faculty)))->when($filters['carrera_id'] ?? null, fn ($q, $career) => $q->where('carrera_id', $career));
    }

    public function cycleSummary(Request $request): JsonResponse
    {
        $filters = $request->validate(['facultad_id' => ['nullable', 'integer', 'exists:facultades,id'], 'paralelo' => ['nullable', 'string', 'regex:/\A[A-Z0-9]{1,10}\z/'], 'search' => ['nullable', 'string', 'max:120'], 'carrera_id' => ['nullable', 'integer', 'min:1']]);
        $parallelFilters = $filters;
        unset($parallelFilters['paralelo']);
        $parallels = $this->registerQuery($request, $parallelFilters)->whereNotNull('paralelo')->where('paralelo', '!=', '')->distinct()->orderBy('paralelo')->pluck('paralelo');
        $groups = $this->registerQuery($request, $filters)->select('ciclo_academico')->selectRaw('COUNT(*) AS total')->groupBy('ciclo_academico')->orderBy('ciclo_academico')->get();
        $total = (int) $groups->sum('total');
        $unknown = (int) ($groups->firstWhere('ciclo_academico', null)?->total ?? 0);

        return response()->json(['data' => ['paralelos' => $parallels, 'total' => $total, 'con_ciclo' => $total - $unknown, 'sin_ciclo' => $unknown, 'ciclos' => $groups->whereNotNull('ciclo_academico')->map(fn ($group) => ['ciclo' => (int) $group->ciclo_academico, 'total' => (int) $group->total])->values()]]);
    }

    public function assignCycles(Request $request): JsonResponse
    {
        $data = $request->validate([
            'registros' => ['required', 'array', 'min:1', 'max:1000'],
            'registros.*.id' => ['required', 'integer', 'distinct', 'min:1'],
            'registros.*.ciclo_actual' => ['present', 'nullable', 'integer', 'between:1,10'],
            'ciclo_academico' => ['present', 'nullable', 'integer', 'between:1,10'],
            'confirmar' => ['required', 'accepted'],
        ]);
        $updated = DB::transaction(function () use ($request, $data): int {
            $expected = collect($data['registros'])->keyBy('id');
            $records = $this->registerQuery($request, [])->whereKey($expected->keys())->with('carrera.facultad')->orderBy('id')->lockForUpdate()->get();
            abort_unless($records->count() === $expected->count(), 404);
            $target = $data['ciclo_academico'] === null ? null : (int) $data['ciclo_academico'];
            foreach ($records as $record) {
                $current = $record->ciclo_academico === null ? null : (int) $record->ciclo_academico;
                $before = $expected[$record->id]['ciclo_actual'];
                abort_unless($current === ($before === null ? null : (int) $before), 409, 'El ciclo de un estudiante cambió mientras revisabas la selección. Actualiza la lista y vuelve a seleccionarlo. No se guardaron cambios parciales.');
                if (! $record->carrera->activa || ($record->carrera->facultad && ! $record->carrera->facultad->activa) || ($target !== null && $target > ($record->carrera->numero_ciclos ?? 10))) {
                    throw ValidationException::withMessages(['ciclo_academico' => 'El ciclo debe pertenecer a todas las carreras seleccionadas y las carreras deben estar activas.']);
                }
            }
            $ids = $records->filter(fn ($record) => ($record->ciclo_academico === null ? null : (int) $record->ciclo_academico) !== $target)->modelKeys();
            if (count($ids) > 0) {
                StudentRegister::whereKey($ids)->update(['ciclo_academico' => $target, 'updated_at' => now()]);
            }

            return count($ids);
        });

        return response()->json(['message' => 'Ciclo actualizado en '.$updated.' estudiante(s). Los trámites anteriores conservan su ciclo registrado.', 'data' => ['actualizados' => $updated]]);
    }

    public function update(Request $r, int $registro): JsonResponse
    {
        $q = StudentRegister::query();
        if (! $r->user()->hasRole('administrador')) {
            $q->whereIn('carrera_id', $r->user()->carrerasCoordinadas()->pluck('carreras.id'));
        }
        $record = $q->findOrFail($registro);
        foreach (['nombres', 'apellidos', 'email', 'paralelo'] as $field) {
            if (is_string($r->input($field))) {
                $value = trim($r->input($field));
                $r->merge([$field => match ($field) {
                    'email' => $value === '' ? null : strtolower($value),
                    'paralelo' => strtoupper($value),
                    default => $value,
                }]);
            }
        }
        $data = $r->validate([
            'nombres' => ['sometimes', 'required', 'string', 'max:120'],
            'apellidos' => ['sometimes', 'required', 'string', 'max:120'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'numero_celular' => ['sometimes', 'nullable', 'string', 'regex:/\A[0-9]{10}\z/'],
            'ciclo_academico' => ['sometimes', 'nullable', 'integer', 'between:1,'.($record->carrera->numero_ciclos ?? 10)],
            'paralelo' => ['sometimes', 'required', 'string', 'regex:/\A[A-Z0-9]{1,10}\z/'],
        ]);
        try {
            DB::transaction(function () use ($record, $data): void {
                $current = StudentRegister::whereKey($record->id)->lockForUpdate()->firstOrFail();
                $personalChange = array_key_exists('nombres', $data) || array_key_exists('apellidos', $data) || array_key_exists('email', $data);
                $account = $current->user_id ? User::whereKey($current->user_id)->lockForUpdate()->firstOrFail() : ($personalChange ? User::where('cedula', $current->cedula)->lockForUpdate()->first() : null);
                if ($personalChange && $account && ($account->cedula !== $current->cedula || $account->tipo_identificacion !== $current->tipo_identificacion || ! $account->hasRole('estudiante') || $account->roles()->count() !== 1)) {
                    throw ValidationException::withMessages(['registro' => 'La cuenta vinculada no coincide con este estudiante. Solicite revisión al administrador.']);
                }
                if (array_key_exists('email', $data)) {
                    if ($data['email'] === null && $account) {
                        throw ValidationException::withMessages(['email' => 'Una cuenta de estudiante necesita un correo para ingresar.']);
                    }
                    if ($data['email'] !== null && (StudentRegister::whereRaw('LOWER(email) = ?', [$data['email']])->whereKeyNot($current->id)->exists() || User::whereRaw('LOWER(email) = ?', [$data['email']])->when($account, fn ($query) => $query->whereKeyNot($account->id))->exists())) {
                        throw ValidationException::withMessages(['email' => 'El correo ya pertenece a otro estudiante o cuenta.']);
                    }
                }
                $current->update($data);
                if ($account) {
                    $accountData = collect($data)->only(['nombres', 'apellidos', 'email', 'numero_celular'])->all();
                    if (array_key_exists('nombres', $data) || array_key_exists('apellidos', $data)) {
                        $accountData['nombres_completos'] = trim($current->nombres.' '.$current->apellidos);
                        $accountData['nombres'] = $current->nombres;
                        $accountData['apellidos'] = $current->apellidos;
                    }
                    if (isset($data['email']) && $account->email !== $data['email']) {
                        $accountData['email_verified_at'] = null;
                    }
                    $account->forceFill($accountData)->save();
                }
            });
        } catch (QueryException $exception) {
            if (in_array((string) $exception->getCode(), ['23505', '23000'], true)) {
                throw ValidationException::withMessages(['email' => 'El correo ya pertenece a otro estudiante o cuenta.']);
            }
            throw $exception;
        }

        return response()->json(['message' => 'Datos del padrón actualizados. Los expedientes anteriores conservan su ciclo registrado.', 'data' => $record->refresh()]);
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
