<?php

namespace App\Http\Controllers\Api\Coordinator;

use App\Http\Controllers\Controller;
use App\Models\AcademicGradeSheet;
use App\Models\MallaCurricular;
use App\Models\StudentRegister;
use App\Services\AcademicAnalysisService;
use App\Services\AcademicGradesService;
use App\Services\CoordinatorAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AcademicGradesController extends Controller
{
    public function curricula(Request $request, CoordinatorAccessService $access): JsonResponse
    {
        $data = $request->validate(['carrera_id' => ['required', 'integer']]);
        abort_unless(in_array((int) $data['carrera_id'], $access->careerIds($request->user())), 404);
        $students = StudentRegister::where('carrera_id', $data['carrera_id'])->whereNotNull('user_id')->select('user_id');
        $plans = MallaCurricular::with('estudiante:id,nombres_completos')->where('activa', true)->where(fn ($q) => $q->where(fn ($q) => $q->where('tipo', 'institucional')->where('carrera_id', $data['carrera_id']))->orWhere(fn ($q) => $q->where('tipo', 'origen')->whereIn('estudiante_id', $students)->where(fn ($q) => $q->whereNull('carrera_id')->orWhere('carrera_id', $data['carrera_id']))))->orderBy('nombre')->orderBy('id')->get();

        return response()->json(['data' => $plans->map(fn ($malla) => ['id' => $malla->id, 'nombre' => $malla->nombre, 'tipo' => $malla->tipo, 'activa' => $malla->activa, 'carrera' => ['id' => (int) $data['carrera_id']], 'estudiante' => $malla->estudiante?->nombres_completos])]);
    }

    public function index(Request $request, CoordinatorAccessService $access): JsonResponse
    {
        $data = $request->validate(['carrera_id' => ['required', 'integer'], 'ciclo' => ['required', 'integer', 'between:1,10'], 'malla_id' => ['required', 'integer'], 'estado' => ['nullable', Rule::in(['pendientes', 'completados'])], 'search' => ['nullable', 'string', 'max:120'], 'page' => ['nullable', 'integer', 'min:1']]);
        abort_unless(in_array((int) $data['carrera_id'], $access->careerIds($request->user())), 404);
        $curriculum = MallaCurricular::where('activa', true)->findOrFail($data['malla_id']);
        abort_unless(($curriculum->tipo === 'institucional' && $curriculum->carrera_id === (int) $data['carrera_id']) || ($curriculum->tipo === 'origen' && ($curriculum->carrera_id === null || $curriculum->carrera_id === (int) $data['carrera_id']) && StudentRegister::where('carrera_id', $data['carrera_id'])->where('user_id', $curriculum->estudiante_id)->exists()), 404);
        $completed = AcademicGradeSheet::where('malla_curricular_id', $curriculum->id)->where('ciclo', $data['ciclo'])->whereNotNull('completado_at')->select('student_register_id');
        $query = StudentRegister::where('carrera_id', $data['carrera_id'])->where('ciclo_academico', $data['ciclo'])->when($curriculum->modalidad_id, fn ($q) => $q->where(fn ($q) => $q->whereNull('modalidad_id')->orWhere('modalidad_id', $curriculum->modalidad_id)));
        if ($curriculum->tipo === 'origen') {
            $query->where('user_id', $curriculum->estudiante_id);
        }
        ($data['estado'] ?? 'pendientes') === 'completados' ? $query->whereIn('id', $completed) : $query->whereNotIn('id', $completed);
        $query->when($data['search'] ?? null, fn ($q, $term) => $q->where(fn ($q) => $q->whereLike('nombres', '%'.$term.'%')->orWhereLike('apellidos', '%'.$term.'%')->orWhereLike('cedula', '%'.$term.'%')));

        return response()->json($query->orderBy('apellidos')->orderBy('nombres')->orderBy('id')->paginate(20));
    }

    public function show(Request $request, int $student, AcademicGradesService $service): JsonResponse
    {
        $data = $request->validate(['malla_id' => ['required', 'integer'], 'ciclo' => ['required', 'integer', 'between:1,10']]);
        $record = $service->record($request->user(), $student);
        $malla = $service->curriculum($request->user(), $record, $data['malla_id']);
        $sheet = AcademicGradeSheet::where('student_register_id', $student)->where('malla_curricular_id', $malla->id)->where('ciclo', $data['ciclo'])->first();

        return response()->json(['data' => ['estudiante' => $record, 'asignaturas' => $malla->asignaturas->where('nivel_ciclo', (string) $data['ciclo'])->values(), 'registro' => $sheet, 'historial' => $sheet ? DB::table('academic_grade_revisions')->where('academic_grade_sheet_id', $sheet->id)->orderByDesc('version')->get() : []]]);
    }

    public function store(Request $request, int $student, AcademicGradesService $service): JsonResponse
    {
        $data = $request->validate(['malla_id' => ['required', 'integer'], 'ciclo' => ['required', 'integer', 'between:1,10'], 'version' => ['required', 'integer', 'min:0'], 'completar' => ['required', 'boolean'], 'notas' => ['required', 'array', 'min:1'], 'notas.*' => ['required', 'numeric', 'between:0,10', 'decimal:0,2'], 'motivo' => ['nullable', 'string', 'max:1000']]);

        return response()->json(['data' => $service->save($request->user(), $student, $data), 'message' => 'Notas guardadas. Los reconocimientos en análisis se actualizaron; los finalizados conservan su versión.']);
    }

    public function recognition(Request $request, int $solicitud, CoordinatorAccessService $access, AcademicGradesService $service): JsonResponse
    {
        $data = $request->validate(['malla_id' => ['required', 'integer']]);
        $s = $access->solicitud($request->user(), $solicitud);
        $record = StudentRegister::where('user_id', $s->estudiante_id)->where('carrera_id', $s->carrera_id)->first();
        $malla = MallaCurricular::findOrFail($data['malla_id']);
        abort_unless(app(AcademicAnalysisService::class)->isValidOrigin($s, $malla), 422);

        return response()->json(['data' => $record ? (object) $service->notes($record, $malla->id) : (object) []]);
    }
}
