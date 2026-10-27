<?php

namespace App\Http\Controllers\Api\Coordinator;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Coordinator\SaveStudentRequest;
use App\Http\Requests\Api\Coordinator\StoreStudentSolicitudRequest;
use App\Http\Requests\Api\Coordinator\StudentIndexRequest;
use App\Http\Requests\Api\Coordinator\ValidateStudentIdentityRequest;
use App\Http\Resources\Api\StudentResource;
use App\Models\CoordinadorCarrera;
use App\Services\CoordinatorAccessService;
use App\Services\CoordinatorStudentService;
use App\Services\StudentSolicitudService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class StudentController extends Controller
{
    public function validateIdentity(ValidateStudentIdentityRequest $request): JsonResponse
    {
        return response()->json(['success' => true, 'message' => 'Los datos del estudiante están disponibles.']);
    }

    public function newSolicitud(StoreStudentSolicitudRequest $request, int $student, CoordinatorAccessService $access, StudentSolicitudService $service): JsonResponse
    {
        $record = $access->student($request->user(), $student);
        $data = $request->validated();
        $assignment = CoordinadorCarrera::query()->where('coordinador_id', $request->user()->id)->where('carrera_id', $data['carrera_id'])->firstOrFail();
        $solicitud = $service->create($record, ['coordinador_carrera_id' => $assignment->id, 'tramite_proceso_id' => $data['tramite_proceso_id']], $request->user());

        return response()->json(['success' => true, 'message' => 'Nuevo proceso registrado. Los procesos anteriores se conservan.', 'data' => ['id' => $solicitud->id]], 201);
    }

    public function store(SaveStudentRequest $request, CoordinatorStudentService $service): JsonResponse
    {
        $student = $service->save($request->user(), $request->validated());

        return response()->json(['success' => true, 'message' => $student->credentialsEmailSent ? 'Estudiante registrado. Enlace para establecer contrase?a enviado.' : 'Estudiante registrado, pero no se pudo enviar el correo. Puede ingresar con su correo y número de identificación; deberá cambiar la contraseña.', 'credentials_email_sent' => $student->credentialsEmailSent, 'data' => StudentResource::make($student)], 201);
    }

    public function update(SaveStudentRequest $request, int $student, CoordinatorStudentService $service): JsonResponse
    {
        return response()->json(['success' => true, 'data' => StudentResource::make($service->save($request->user(), $request->validated(), $student))]);
    }

    public function destroy(Request $request, int $student, CoordinatorStudentService $service): JsonResponse
    {
        $service->status($request->user(), $student, false);

        return response()->json(['success' => true, 'message' => 'Cuenta desactivada. Se conserva su historial.']);
    }

    public function status(Request $request, int $student, CoordinatorStudentService $service): JsonResponse
    {
        $data = $request->validate(['cuenta_activa' => ['required', 'boolean']]);

        return response()->json(['success' => true, 'data' => StudentResource::make($service->status($request->user(), $student, $data['cuenta_activa']))]);
    }

    public function index(StudentIndexRequest $request, CoordinatorAccessService $access): AnonymousResourceCollection
    {
        $filters = $request->validated();
        if (isset($filters['carrera'])) {
            $access->ensureCareer($request->user(), (int) $filters['carrera']);
        }

        $students = $access->students($request->user())
            ->with('antecedentesAcademicos')
            ->when($filters['tipo_identificacion'] ?? null, fn (Builder $query, string $type) => $query->where('tipo_identificacion', $type))
            ->when($filters['search'] ?? null, fn (Builder $query, string $search) => $query
                ->where(fn (Builder $searchQuery) => $searchQuery
                    ->where('nombres_completos', 'like', "%{$search}%")
                    ->orWhere('cedula', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")))
            ->when(array_key_exists('cuenta_activa', $filters), fn (Builder $query) => $query->where('cuenta_activa', $filters['cuenta_activa']))
            ->when($filters['carrera'] ?? null, fn (Builder $query, int $careerId) => $query
                ->whereHas('carrerasComoEstudiante.coordinadorCarrera', fn (Builder $assignment) => $assignment->where('carrera_id', $careerId)))
            ->when($filters['procedencia'] ?? null, fn (Builder $query, string $provenance) => $query->whereHas('ultimoAntecedenteAcademico', fn (Builder $background) => $background->where('procedencia', $provenance)))
            ->withCount(['solicitudesComoEstudiante as procesos_registrados_count', 'solicitudesComoEstudiante as procesos_finalizados_count' => fn (Builder $query) => $query->whereHas('ultimoHistorialEstado.estadoSolicitud', fn (Builder $state) => $state->whereIn('nombre', ['listo', 'terminado', 'rechazado', 'cerrado']))])
            ->orderBy($filters['sort'] ?? 'apellidos')->orderBy('nombres_completos')->orderBy('id')->paginate($filters['per_page'] ?? 15)->withQueryString();

        return StudentResource::collection($students)->additional(['success' => true]);
    }

    public function show(Request $request, int $student, CoordinatorAccessService $access): JsonResponse
    {
        $record = $access->student($request->user(), $student);
        $coordinatorId = $request->user()->id;
        $record->loadCount('solicitudesComoEstudiante as procesos_registrados_count');
        $record->load([
            'antecedentesAcademicos', 'carrerasComoEstudiante.modalidad',
            'carrerasComoEstudiante' => fn ($query) => $query->whereHas('coordinadorCarrera', fn ($assignment) => $assignment->where('coordinador_id', $coordinatorId)),
            'carrerasComoEstudiante.coordinadorCarrera.carrera',
            'carrerasComoEstudiante.coordinadorCarrera.coordinador',
            'solicitudesComoEstudiante' => fn ($query) => $query->where('coordinador_id', $coordinatorId),
            'solicitudesComoEstudiante.carrera', 'solicitudesComoEstudiante.tramiteProceso.tipoTramite',
            'solicitudesComoEstudiante.tramiteProceso.tipoProceso', 'solicitudesComoEstudiante.ultimoHistorialEstado.estadoSolicitud',
        ]);

        return response()->json(['success' => true, 'data' => StudentResource::make($record)]);
    }
}
