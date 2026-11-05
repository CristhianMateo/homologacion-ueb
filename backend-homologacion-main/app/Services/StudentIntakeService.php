<?php

namespace App\Services;

use App\Models\AntecedenteAcademico;
use App\Models\Carrera;
use App\Models\CoordinadorCarrera;
use App\Models\Role;
use App\Models\Solicitud;
use App\Models\StudentRegister;
use App\Models\TramiteProceso;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StudentIntakeService
{
    public function __construct(private StudentSolicitudService $students, private UserService $users) {}

    public function start(User $actor, array $data): Solicitud
    {
        abort_unless($actor->hasRole(['secretaria', 'coordinador']), 403);

        return DB::transaction(function () use ($actor, $data) {
            $process = TramiteProceso::with('tipoTramite')->findOrFail($data['tramite_proceso_id']);
            $recognition = $process->tipoTramite->nombre === 'reconocimiento';
            abort_unless($recognition ? $actor->hasRole('coordinador') : $actor->hasRole('secretaria'), 403, $recognition ? 'Reconocimiento solo puede iniciarlo el Coordinador.' : 'Homologación debe iniciarla Secretaría del Decanato.');
            if ($recognition) {
                app(RecognitionScopeService::class)->validate($actor, $data['procedencia'], isset($data['carrera_origen_id']) ? (int) $data['carrera_origen_id'] : null);
            }
            $record = StudentRegister::whereIn('carrera_id', ($recognition ? app(CoordinatorAccessService::class)->careerIds($actor) : app(SecretaryService::class)->careerIds($actor)))->lockForUpdate()->findOrFail($data['registro_id']);
            if (! $record->email) {
                $email = strtolower(trim($data['email'] ?? ''));
                if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    throw ValidationException::withMessages(['email' => 'Complete un correo válido antes de crear la cuenta e iniciar el trámite.']);
                }
                if (StudentRegister::where('email', $email)->whereKeyNot($record->id)->exists() || User::where('email', $email)->where('cedula', '!=', $record->cedula)->exists()) {
                    throw ValidationException::withMessages(['email' => 'El correo ya pertenece a otro estudiante o cuenta.']);
                }
                $record->update(['email' => $email]);
            }
            $assignment = CoordinadorCarrera::with(['carrera.facultad', 'coordinador'])->lockForUpdate()->findOrFail($data['coordinador_carrera_id']);
            abort_if(isset($data['facultad_id']) && $assignment->carrera->facultad_id !== (int) $data['facultad_id'], 422, 'La carrera no pertenece a la facultad seleccionada.');
            abort_if($recognition && $assignment->coordinador_id !== $actor->id, 403, 'Seleccione su propia coordinación.');
            abort_unless($assignment->carrera_id === $record->carrera_id, 422, 'La coordinación debe pertenecer a la carrera del estudiante.');
            if ($record->modalidad_id !== null && (int) $record->modalidad_id !== (int) $data['modalidad_id']) {
                throw ValidationException::withMessages(['modalidad_id' => 'La modalidad debe coincidir con la registrada en el padrón por Administración.']);
            }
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
            $record->update(['user_id' => $student->id, 'ciclo_academico' => AntecedenteAcademico::cycleFromPeriod($data['periodo_cursado']) ?? $record->ciclo_academico]);
            abort_if($student->solicitudesComoEstudiante()->whereHas('ultimoHistorialEstado.estadoSolicitud', fn ($q) => $q->whereNotIn('nombre', ['listo', 'rechazado', 'terminado', 'cerrado']))->exists(), 409, 'El estudiante ya tiene un proceso activo. Finalícelo antes de iniciar otro.');
            $student->antecedentesAcademicos()->create(['procedencia' => $data['procedencia'], 'universidad_origen' => $university, 'carrera_origen' => $origin?->nombre ?? trim($data['carrera_origen']), 'carrera_origen_id' => $origin?->id, 'tipo_institucion' => $origin ? 'publica' : $data['tipo_institucion'], 'periodo_cursado' => $data['periodo_cursado']]);
            $student->carrerasComoEstudiante()->updateOrCreate(['coordinador_carrera_id' => $assignment->id], ['modalidad_id' => $data['modalidad_id']]);
            $solicitud = $this->students->create($student, ['coordinador_carrera_id' => $assignment->id, 'tramite_proceso_id' => $data['tramite_proceso_id']], $actor);
            DB::table('movimientos_expediente')->insert(['solicitud_id' => $solicitud->id, 'usuario_id' => $actor->id, 'tipo' => 'apertura', 'observacion' => 'Solicitud registrada desde el padrón de estudiantes.', 'created_at' => now(), 'updated_at' => now()]);

            return $solicitud;
        });
    }
}
