<?php

namespace App\Http\Controllers\Api\Secretary;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Secretary\StartSolicitudRequest;
use App\Http\Requests\Api\Secretary\StudentRegisterFilterRequest;
use App\Http\Resources\Api\SolicitudResource;
use App\Models\AntecedenteAcademico;
use App\Models\Carrera;
use App\Models\CoordinadorCarrera;
use App\Models\Facultad;
use App\Models\StudentRegister;
use App\Models\TramiteProceso;
use App\Models\User;
use App\Services\DecanatoWorkflowService;
use App\Services\SecretaryService;
use App\Services\SolicitudWorkflowService;
use App\Services\StudentSolicitudService;
use App\Services\UserService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WorkflowController extends Controller
{
    public function catalog(Request $r, SecretaryService $s): JsonResponse
    {
        $ids = $s->careerIds($r->user());

        return response()->json(['data' => [
            'carreras' => Carrera::with(['modalidades', 'facultad'])->whereIn('id', $ids)->where('activa', true)->whereHas('facultad', fn ($f) => $f->where('activa', true))->get(),
            'facultades' => Facultad::whereIn('id', Carrera::whereIn('id', $ids)->select('facultad_id'))->where('activa', true)->orderBy('nombre')->get(['id', 'nombre']),
            'coordinaciones' => CoordinadorCarrera::with(['coordinador', 'carrera'])->whereIn('carrera_id', $ids)->whereHas('coordinador', fn ($q) => $q->where('cuenta_activa', true)->role('coordinador'))->get()->map(fn ($a) => ['id' => $a->id, 'carrera_id' => $a->carrera_id, 'coordinador' => $a->coordinador->nombres_completos]),
            'carreras_origen' => Carrera::where('activa', true)->where(fn ($q) => $q->whereNull('facultad_id')->orWhereHas('facultad', fn ($f) => $f->where('activa', true)))->get(['id', 'nombre']),
            'tramites' => TramiteProceso::with(['tipoTramite', 'tipoProceso'])->whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'homologacion'))->get()->map(fn ($p) => ['id' => $p->id, 'tipo_tramite' => $p->tipoTramite->nombre, 'tipo_proceso' => $p->tipoProceso->nombre]),
            'universidad_interna' => AntecedenteAcademico::UEB_NAME,
        ]]);
    }

    public function students(StudentRegisterFilterRequest $r, SecretaryService $s): JsonResponse
    {
        $data = $r->validated();
        $q = $this->studentQuery($r, $s)->with('account:id,creador_id,cuenta_activa');
        $q->when($data['ciclo'] ?? null, fn ($q, $cycle) => $q->where('ciclo_academico', $cycle));
        if ($r->boolean('sin_ciclo')) {
            $q->whereNull('ciclo_academico');
        }

        return response()->json($q->orderBy('apellidos')->paginate(20)->through(fn (StudentRegister $student): array => [...$student->makeHidden('account')->toArray(), 'puede_reenviar_credenciales' => $student->account?->creador_id === $r->user()->id && $student->account?->cuenta_activa]));
    }

    private function studentQuery(StudentRegisterFilterRequest $r, SecretaryService $s): Builder
    {
        $data = $r->validated();
        $q = StudentRegister::query()->whereIn('carrera_id', $s->careerIds($r->user()));
        $q->when($data['facultad_id'] ?? null, fn ($q, $faculty) => $q->whereHas('carrera', fn ($c) => $c->where('facultad_id', $faculty)));
        $q->when($data['carrera_id'] ?? null, fn ($q, $career) => $q->where('carrera_id', $career));
        if ($term = $data['search'] ?? null) {
            $q->where(fn ($q) => $q->whereLike('nombres', '%'.$term.'%')->orWhereLike('apellidos', '%'.$term.'%')->orWhereLike('cedula', '%'.$term.'%')->orWhereLike('email', '%'.$term.'%'));
        }

        return $q;
    }

    public function cycleSummary(StudentRegisterFilterRequest $r, SecretaryService $s): JsonResponse
    {
        $groups = $this->studentQuery($r, $s)->select('ciclo_academico')->selectRaw('COUNT(*) AS total')->groupBy('ciclo_academico')->orderBy('ciclo_academico')->get();
        $total = (int) $groups->sum('total');
        $unknown = (int) ($groups->firstWhere('ciclo_academico', null)?->total ?? 0);

        return response()->json(['data' => ['total' => $total, 'con_ciclo' => $total - $unknown, 'sin_ciclo' => $unknown, 'ciclos' => $groups->whereNotNull('ciclo_academico')->map(fn ($group) => ['ciclo' => (int) $group->ciclo_academico, 'total' => (int) $group->total])->values()]]);
    }

    public function credentials(Request $r, int $registro, SecretaryService $s, UserService $users): JsonResponse
    {
        $record = StudentRegister::whereIn('carrera_id', $s->careerIds($r->user()))->findOrFail($registro);
        abort_unless($record->user_id, 409, 'El estudiante todavía no tiene cuenta. Inicie su trámite primero.');
        $sent = $users->resendCredentials(User::findOrFail($record->user_id), $r->user());

        return response()->json(['message' => $sent ? 'Credenciales reenviadas al correo del estudiante.' : 'No se pudo enviar el correo. Revise la configuración de envío.', 'credentials_email_sent' => $sent]);
    }

    public function index(Request $r, SecretaryService $s): JsonResponse
    {
        $data = $r->validate(['search' => ['nullable', 'string', 'max:120'], 'estado' => ['nullable', 'string', 'max:40'], 'page' => ['nullable', 'integer', 'min:1']]);
        $q = $s->solicitudes($r->user())->with(['estudiante', 'carrera', 'coordinador', 'ultimoHistorialEstado.estadoSolicitud']);
        if ($term = $data['search'] ?? null) {
            $q->whereHas('estudiante', fn ($q) => $q->whereLike('nombres_completos', '%'.$term.'%')->orWhereLike('cedula', '%'.$term.'%'));
        }
        if ($state = $data['estado'] ?? null) {
            $q->whereHas('ultimoHistorialEstado.estadoSolicitud', fn ($q) => $q->where('nombre', $state));
        }

        return response()->json($q->latest('id')->paginate(20));
    }

    public function show(Request $r, int $solicitud, SecretaryService $s, StudentSolicitudService $students): JsonResponse
    {
        $record = $s->solicitud($r->user(), $solicitud)->load([...$students->relations(), 'documentos.verificaciones', 'historialEstados.usuarioResponsable']);

        return response()->json(['data' => SolicitudResource::make($record), 'movimientos' => DB::table('movimientos_expediente')->join('users', 'users.id', '=', 'movimientos_expediente.usuario_id')->where('solicitud_id', $solicitud)->select('movimientos_expediente.*', 'users.nombres_completos as responsable')->orderBy('movimientos_expediente.id')->get()->map(function ($movement) {
            $movement->created_at = Carbon::parse($movement->created_at)->toISOString();

            return $movement;
        })]);
    }

    public function store(StartSolicitudRequest $r, SecretaryService $s): JsonResponse
    {
        try {
            return response()->json(['data' => ['id' => $s->start($r->user(), $r->validated())->id]], 201);
        } catch (QueryException $e) {
            if (in_array((string) $e->getCode(), ['23505', '23000'], true)) {
                abort(409, 'Los datos cambiaron durante el registro. Actualice el padrón antes de intentarlo nuevamente.');
            }
            throw $e;
        }
    }

    public function receiveAll(Request $r, int $solicitud, SecretaryService $s): JsonResponse
    {
        $count = $s->receiveAll($r->user(), $solicitud);

        return response()->json(['success' => true, 'message' => $count.' documento(s) recibido(s). Pendientes de validación por Coordinación.']);
    }

    public function receive(Request $r, int $solicitud, int $document, SecretaryService $s): JsonResponse
    {
        $s->receive($r->user(), $solicitud, $document);

        return response()->json(['message' => 'Recepción registrada. La validación corresponde al coordinador.']);
    }

    public function remit(Request $r, int $solicitud, SecretaryService $s): JsonResponse
    {
        $s->remit($r->user(), $solicitud);

        return response()->json(['message' => 'Expediente remitido a Coordinación.']);
    }

    public function close(Request $r, int $solicitud, SecretaryService $s): JsonResponse
    {
        $data = $r->validate(['documento_entregado' => ['required', 'in:informe,resolucion'], 'medio' => ['required', 'in:presencial,correo'], 'referencia' => ['required', 'string', 'max:255'], 'observacion' => ['required', 'string', 'max:2000']]);
        $s->close($r->user(), $solicitud, $data);

        return response()->json(['message' => 'Entrega registrada y expediente cerrado.']);
    }

    public function resolution(Request $r, int $solicitud, SecretaryService $s, SolicitudWorkflowService $workflow): JsonResponse
    {
        $data = $r->validate(['numero_resolucion' => ['required', 'string', 'max:100'], 'fecha_aprobacion' => ['required', 'date', 'before_or_equal:today'], 'archivo' => ['required', 'file', 'mimes:pdf', 'max:10240']]);
        $record = $s->solicitud($r->user(), $solicitud);
        $path = null;
        try {
            DB::transaction(function () use ($r, $solicitud, $s, $workflow, $data, &$path) {
                $record = $s->solicitud($r->user(), $solicitud, true);
                abort_unless($workflow->currentState($record) === 'pendiente_entrega', 409, 'La evaluación aún no ha finalizado.');
                abort_if($record->resolucion()->exists(), 409, 'Ya existe una resolución.');
                $path = $r->file('archivo')->store('resoluciones', 'local');
                $record->resolucion()->create(['numero_resolucion' => $data['numero_resolucion'], 'fecha_aprobacion' => $data['fecha_aprobacion'], 'ruta_archivo' => $path, 'coordinador_id' => $record->coordinador_id, 'registrado_por_id' => $r->user()->id]);
                $s->movement($record, $r->user(), 'resolucion', 'Resolución oficial incorporada: '.$data['numero_resolucion']);
            });
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }throw $e;
        }

        return response()->json(['message' => 'Resolución incorporada. Pendiente de entrega.']);
    }

    public function download(Request $r, int $solicitud, string $kind, SecretaryService $s): StreamedResponse
    {
        $record = $s->solicitud($r->user(), $solicitud);
        abort_unless(in_array($kind, ['informe', 'resolucion'], true), 404);
        $path = $kind === 'informe' ? $record->resultado?->ruta_informe_tecnico : $record->resolucion?->ruta_archivo;
        if ($kind === 'informe' && $record->circuito_electronico) {
            $expediente = $record->decanatoExpediente;
            abort_unless($expediente && $expediente->informe_enviado_at, 409, 'El informe firmado todavía no ha sido remitido a Secretaría.');
            $workflow = app(DecanatoWorkflowService::class);
            $document = $workflow->latest($expediente, 'informe');
            abort_unless($document->remitido_at, 409, 'El informe firmado todavía no ha sido remitido a Secretaría.');
            $path = $workflow->signedPath($document);
        }
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path, $kind.'-'.$solicitud.'.pdf', ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store']);
    }
}
