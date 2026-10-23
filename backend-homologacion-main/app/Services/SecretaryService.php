<?php

namespace App\Services;

use App\Models\AntecedenteAcademico;
use App\Models\Carrera;
use App\Models\CoordinadorCarrera;
use App\Models\EstadoDocumento;
use App\Models\Role;
use App\Models\Solicitud;
use App\Models\StudentRegister;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SecretaryService
{
    public function __construct(private StudentSolicitudService $students, private SolicitudWorkflowService $workflow, private UserService $users) {}

    public function careerIds(User $actor): array
    {
        return $actor->carrerasSecretaria()->where('activa', true)->where(fn ($q) => $q->whereNull('facultad_id')->orWhereHas('facultad', fn ($f) => $f->where('activa', true)))->pluck('carreras.id')->all();
    }

    public function solicitudes(User $actor): Builder
    {
        return Solicitud::whereNotNull('secretaria_id')->whereIn('carrera_id', $this->careerIds($actor));
    }

    public function solicitud(User $actor, int $id, bool $lock = false): Solicitud
    {
        return $this->solicitudes($actor)->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($id);
    }

    public function start(User $actor, array $data): Solicitud
    {
        return DB::transaction(function () use ($actor, $data) {
            $record = StudentRegister::whereIn('carrera_id', $this->careerIds($actor))->lockForUpdate()->findOrFail($data['registro_id']);
            $assignment = CoordinadorCarrera::with(['carrera.facultad', 'coordinador'])->lockForUpdate()->findOrFail($data['coordinador_carrera_id']);
            abort_unless($assignment->carrera_id === $record->carrera_id, 422, 'La coordinación debe pertenecer a la carrera del estudiante.');
            abort_unless($assignment->carrera->modalidades()->whereKey($data['modalidad_id'])->where('activa', true)->exists(), 422, 'La modalidad no está habilitada en esta carrera.');
            $origin = $data['procedencia'] === 'interna' ? Carrera::with('facultad')->findOrFail($data['carrera_origen_id']) : null;
            abort_if($origin && (! $origin->activa || ($origin->facultad && ! $origin->facultad->activa)), 422, 'La carrera de origen está inactiva.');
            $university = $origin ? AntecedenteAcademico::UEB_NAME : trim($data['universidad_origen']);
            if (! $origin && in_array(Str::lower(Str::ascii($university)), ['ueb', 'universidad estatal de bolivar'], true)) {
                throw ValidationException::withMessages(['universidad_origen' => 'Los estudios en la UEB deben registrarse como internos.']);
            }
            $student = $record->user_id ? User::lockForUpdate()->findOrFail($record->user_id) : User::where('cedula', $record->cedula)->lockForUpdate()->first();
            if ($student) {
                abort_unless($student->hasRole('estudiante') && $student->roles()->count() === 1 && $student->tipo_identificacion === $record->tipo_identificacion && $student->cuenta_activa && $student->cedula === $record->cedula && strtolower($student->email) === $record->email, 409, 'La cuenta existente no coincide o está desactivada. Solicite revisión al administrador.');
            } else {
                abort_if(User::where('email', $record->email)->exists(), 409, 'El correo ya pertenece a otra cuenta.');
                $student = $this->users->create(['nombres' => $record->nombres, 'apellidos' => $record->apellidos, 'nombres_completos' => trim($record->nombres.' '.$record->apellidos), 'tipo_identificacion' => $record->tipo_identificacion, 'cedula' => $record->cedula, 'email' => $record->email, 'numero_celular' => $record->numero_celular, 'rol_id' => Role::where('nombre', 'estudiante')->firstOrFail()->id], $actor, false);
                DB::afterCommit(fn () => $this->users->sendCredentials($student, $record->cedula));
            }
            $record->update(['user_id' => $student->id]);
            abort_if($student->solicitudesComoEstudiante()->whereHas('ultimoHistorialEstado.estadoSolicitud', fn ($q) => $q->whereNotIn('nombre', ['listo', 'rechazado', 'terminado', 'cerrado']))->exists(), 409, 'El estudiante ya tiene un proceso activo. Finalícelo antes de iniciar otro.');
            $student->antecedentesAcademicos()->create(['procedencia' => $data['procedencia'], 'universidad_origen' => $university, 'carrera_origen' => $origin?->nombre ?? trim($data['carrera_origen']), 'carrera_origen_id' => $origin?->id, 'tipo_institucion' => $origin ? 'publica' : $data['tipo_institucion'], 'periodo_cursado' => $data['periodo_cursado']]);
            $student->carrerasComoEstudiante()->updateOrCreate(['coordinador_carrera_id' => $assignment->id], ['modalidad_id' => $data['modalidad_id']]);
            $solicitud = $this->students->create($student, ['coordinador_carrera_id' => $assignment->id, 'tramite_proceso_id' => $data['tramite_proceso_id']], $actor);
            $this->movement($solicitud, $actor, 'apertura', 'Solicitud registrada desde el padrón de estudiantes.');

            return $solicitud;
        });
    }

    public function receive(User $actor, int $id, int $documentId): void
    {
        DB::transaction(function () use ($actor, $id, $documentId) {
            $s = $this->solicitud($actor, $id, true);
            $state = $this->workflow->currentState($s);
            abort_unless(in_array($state, ['en_recepcion', 'observado'], true), 409, 'La recepción no está disponible en esta etapa.');
            $doc = $s->documentos()->lockForUpdate()->findOrFail($documentId);
            abort_if($doc->validez, 409, 'El coordinador ya validó este documento.');
            if ($doc->recibido_at && $doc->estadoDocumento->nombre !== 'observado') {
                return;
            }
            $doc->update(['recibido_at' => now(), 'recibido_por_id' => $actor->id, 'validez' => false, 'estado_documento_id' => EstadoDocumento::where('nombre', 'presentado')->firstOrFail()->id]);
            $doc->historial()->create(['usuario_id' => $actor->id, 'estado' => 'presentado', 'observacion' => 'Recepción física por Secretaría; pendiente de validación del coordinador.']);
            $this->movement($s, $actor, 'recepcion', 'Documento recibido: '.($doc->requisito_nombre ?? $documentId));
        });
    }

    public function receiveAll(User $actor, int $id): int
    {
        return DB::transaction(function () use ($actor, $id): int {
            $s = $this->solicitud($actor, $id, true);
            abort_unless($this->workflow->currentState($s) === 'en_recepcion', 409, 'La recepción masiva solo está disponible antes de remitir el expediente.');
            $documents = $s->documentos()->whereNull('recibido_at')->where('validez', false)->whereHas('estadoDocumento', fn ($q) => $q->where('nombre', '!=', 'observado'))->lockForUpdate()->get();
            foreach ($documents as $document) {
                $this->receive($actor, $id, $document->id);
            }

            return $documents->count();
        });
    }

    public function remit(User $actor, int $id): void
    {
        DB::transaction(function () use ($actor, $id) {
            $s = $this->solicitud($actor, $id, true);
            abort_unless($this->workflow->currentState($s) === 'en_recepcion', 409, 'El expediente ya fue remitido o no está en recepción.');
            abort_if($s->documentos()->where('obligatorio', true)->whereNull('recibido_at')->exists(), 409, 'Reciba todos los documentos obligatorios antes de remitir.');
            abort_unless($s->coordinador?->cuenta_activa && $s->coordinador->hasRole('coordinador'), 409, 'El coordinador no está disponible.');
            $s->update(['remitido_at' => now()]);
            $this->workflow->transition($s, 'en_revision', $actor, 'Secretaría remitió el expediente a Coordinación.');
            $this->movement($s, $actor, 'remision', 'Expediente remitido al coordinador: '.$s->coordinador->nombres_completos);
        });
    }

    public function close(User $actor, int $id, array $data): void
    {
        DB::transaction(function () use ($actor, $id, $data) {
            $s = $this->solicitud($actor, $id, true);
            abort_unless($this->workflow->currentState($s) === 'pendiente_entrega', 409, 'El expediente aún no está disponible para entrega y cierre.');
            $path = $data['documento_entregado'] === 'resolucion' ? $s->resolucion?->ruta_archivo : $s->resultado?->ruta_informe_tecnico;
            abort_unless($path && Storage::disk('local')->exists($path), 409, 'El documento seleccionado no está disponible.');
            $this->movement($s, $actor, 'entrega_resultado', 'Documento: '.$data['documento_entregado'].'. Medio: '.$data['medio'].'. Referencia: '.$data['referencia'].'. '.$data['observacion']);
            $this->workflow->transition($s, 'cerrado', $actor, 'Secretaría registró la entrega del resultado y el cierre administrativo.');
            $s->update(['cerrado_at' => now()]);
        });
    }

    public function movement(Solicitud $s, User $actor, string $type, string $note): void
    {
        DB::table('movimientos_expediente')->insert(['solicitud_id' => $s->id, 'usuario_id' => $actor->id, 'tipo' => $type, 'observacion' => $note, 'created_at' => now(), 'updated_at' => now()]);
    }
}
