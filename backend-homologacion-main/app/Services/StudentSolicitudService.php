<?php

namespace App\Services;

use App\Models\AntecedenteAcademico;
use App\Models\DocumentoRequeridoProceso;
use App\Models\EstadoDocumento;
use App\Models\EstadoSolicitud;
use App\Models\Solicitud;
use App\Models\SolicitudDocumento;
use App\Models\TramiteProceso;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class StudentSolicitudService
{
    public function __construct(private SolicitudWorkflowService $workflow) {}

    /** @return list<string> */
    public function relations(): array
    {
        return ['carrera', 'coordinador', 'estudiante.antecedentesAcademicos', 'tramiteProceso.tipoTramite', 'tramiteProceso.tipoProceso',
            'ultimoHistorialEstado.estadoSolicitud', 'documentos.documentoRequerido',
            'documentos.estadoDocumento', 'documentos.observaciones', 'historialEstados.estadoSolicitud',
            'resolucion', 'resultado'];
    }

    public function owned(User $student, int $id, bool $lock = false): Solicitud
    {
        return $student->solicitudesComoEstudiante()->when($lock, fn (Builder $query): Builder => $query->lockForUpdate())->findOrFail($id);
    }

    public function state(Solicitud $solicitud): ?string
    {
        return $this->workflow->currentState($solicitud);
    }

    /** @param array{coordinador_carrera_id: int, tramite_proceso_id: int, procedencia_estudios?: string|null} $data */
    public function create(User $student, array $data, User $actor): Solicitud
    {
        return DB::transaction(function () use ($student, $data, $actor): Solicitud {
            abort_unless($actor->hasRole(['coordinador', 'secretaria']), 403, 'Solo el coordinador puede registrar solicitudes.');
            $process = TramiteProceso::query()->with(['tipoTramite', 'tipoProceso'])->findOrFail($data['tramite_proceso_id']);
            $recognition = $process->tipoTramite->nombre === 'reconocimiento';
            abort_unless($recognition ? $actor->hasRole('coordinador') : $actor->hasRole('secretaria'), 403, $recognition ? 'Reconocimiento solo puede iniciarlo el Coordinador.' : 'Homologación debe iniciarla Secretaría del Decanato.');
            abort_unless($student->cuenta_activa, 409, 'Reactive la cuenta del estudiante antes de registrar otro proceso.');
            User::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();
            $enrollment = $student->carrerasComoEstudiante()
                ->where('coordinador_carrera_id', $data['coordinador_carrera_id'])->firstOrFail();
            $assignment = $enrollment->coordinadorCarrera()->lockForUpdate()->firstOrFail();
            $coordinator = $assignment->coordinador;
            abort_if(! $recognition && (! $assignment->carrera->facultad_id || ! $assignment->carrera->facultad?->activa), 409, 'Configure una facultad activa para la carrera antes de iniciar Homologación.');
            abort_unless(($actor->hasRole('coordinador') && $coordinator?->id === $actor->id) || ($actor->hasRole('secretaria') && in_array($assignment->carrera_id, app(SecretaryService::class)->careerIds($actor))), 403, 'La asignación no pertenece a este coordinador.');
            abort_unless($assignment->carrera->activa && (! $assignment->carrera->facultad_id || $assignment->carrera->facultad->activa), 409, 'La carrera no está disponible.');
            abort_if($enrollment->modalidad_id && ! $enrollment->modalidad->activa, 409, 'La modalidad está inactiva.');
            abort_unless($coordinator?->cuenta_activa && $coordinator->hasRole('coordinador'), 409, 'La carrera no tiene un coordinador activo.');

            $existing = $student->solicitudesComoEstudiante()->where('carrera_id', $assignment->carrera_id)
                ->where('coordinador_id', $coordinator->id)
                ->where('tramite_proceso_id', $data['tramite_proceso_id'])
                ->whereHas('ultimoHistorialEstado.estadoSolicitud', fn (Builder $query): Builder => $query->whereNotIn('nombre', ['listo', 'rechazado', 'terminado', 'cerrado']))
                ->exists();
            abort_if($existing, 409, 'Ya tiene una solicitud activa para esta carrera y trámite.');

            $requirements = DocumentoRequeridoProceso::query()->where('activo', true)->where('tramite_proceso_id', $data['tramite_proceso_id'])
                ->where(fn (Builder $query): Builder => $query->whereNull('carrera_id')->orWhere('carrera_id', $assignment->carrera_id))
                ->when($recognition, fn ($query) => $query->whereRaw('1 = 0'))->orderBy('id')->lockForUpdate()->get();
            abort_if(! $recognition && ($requirements->isEmpty() || ! $requirements->contains('obligatorio', true)), 409, 'No hay documentos requeridos configurados para esta carrera y trámite.');

            $background = $student->antecedentesAcademicos()->latest('id')->first();
            if ($recognition) {
                app(RecognitionScopeService::class)->validate($coordinator, $background?->procedencia, $background?->carrera_origen_id);
                if ($background?->universidad_origen !== AntecedenteAcademico::UEB_NAME) {
                    throw ValidationException::withMessages(['procedencia' => 'Reconocimiento requiere un antecedente académico interno de la UEB. Revisa los datos de origen.']);
                }
            }
            $expectedOrigin = match ($process->tipoProceso->nombre) {
                'otra_universidad' => 'externa',
                'carreras_facultad' => 'interna',
                default => null,
            };
            if ($expectedOrigin !== null && $background?->procedencia !== $expectedOrigin) {
                throw ValidationException::withMessages(['procedencia' => $expectedOrigin === 'externa'
                    ? 'La homologación desde otra institución requiere estudios de origen fuera de la UEB. Revise el trámite elegido.'
                    : 'La homologación entre carreras de la UEB requiere estudios de origen en la UEB. Revise el trámite elegido.']);
            }
            $solicitud = $student->solicitudesComoEstudiante()->create([
                'secretaria_id' => ! $recognition ? $actor->id : null,
                'circuito_electronico' => ! $recognition,
                'documentacion_versionada' => true,
                'ciclo_academico' => $background?->ciclo_academico,
                'coordinador_id' => $coordinator->id, 'carrera_id' => $assignment->carrera_id,
                'tramite_proceso_id' => $data['tramite_proceso_id'],
                'procedencia_estudios' => $background?->universidad_origen ?? ($data['procedencia_estudios'] ?? ''),
                'carrera_origen' => $background?->carrera_origen,
                'procedencia_origen' => $background?->procedencia,
            ]);
            $pendingDocument = EstadoDocumento::query()->where('nombre', 'pendiente')->firstOrFail();
            foreach ($requirements as $requirement) {
                $solicitud->documentos()->create([
                    'documento_requerido_proceso_id' => $requirement->id,
                    'obligatorio' => $requirement->obligatorio, 'requisito_nombre' => $requirement->nombre_documento, 'requisito_descripcion' => $requirement->descripcion,
                    'estado_documento_id' => $pendingDocument->id,
                ]);
            }
            $initialState = ! $recognition ? 'en_recepcion' : 'en_proceso';
            $this->recordState($solicitud, $initialState, $recognition ? 'Reconocimiento iniciado por Coordinación desde un estudiante registrado.' : 'Homologación iniciada por Secretaría del Decanato. Pendiente de recepción documental.', $actor);

            return $solicitud;
        });
    }

    /** @param array{procedencia_estudios?: string} $data */
    public function update(User $student, int $id, array $data): Solicitud
    {
        return DB::transaction(function () use ($student, $id, $data): Solicitud {
            $solicitud = $this->owned($student, $id, true);
            abort_unless($this->state($solicitud) === 'pendiente', 409, 'Solo puede editar una solicitud pendiente.');
            $background = $student->antecedentesAcademicos()->latest('id')->first();
            if ($background?->procedencia !== null && isset($data['procedencia_estudios']) && $data['procedencia_estudios'] !== $solicitud->procedencia_estudios) {
                throw ValidationException::withMessages(['procedencia_estudios' => 'La institución de origen está registrada por su coordinador. Solicite su revisión en coordinación.']);
            }
            $solicitud->update($data);

            return $solicitud;
        });
    }

    public function submit(User $student, int $id): Solicitud
    {
        return DB::transaction(function () use ($student, $id): Solicitud {
            $solicitud = $this->owned($student, $id, true);
            abort_unless(in_array($this->state($solicitud), ['pendiente', 'observado'], true), 409, 'La solicitud no permite un envío a revisión en su estado actual.');
            $coordinator = $solicitud->coordinador;
            abort_unless($coordinator?->cuenta_activa && $coordinator->hasRole('coordinador'), 409, 'La solicitud no tiene un coordinador activo.');
            if (! $student->antecedentesAcademicos()->exists()) {
                throw ValidationException::withMessages(['antecedentes' => 'Registre sus antecedentes académicos antes de enviar la solicitud.']);
            }
            $documents = $solicitud->documentos()->with('estadoDocumento')->get();
            $missing = $documents->filter(fn (SolicitudDocumento $document): bool => ! $document->ruta_documento_oficio
                || ! in_array($document->estadoDocumento->nombre, ['presentado', 'aprobado'], true)
                || ($document->estadoDocumento->nombre === 'aprobado' && ! $document->validez)
                || ! Storage::disk('local')->exists($document->ruta_documento_oficio));
            if ($documents->isEmpty() || $missing->isNotEmpty()) {
                throw ValidationException::withMessages(['documentos' => 'Complete o corrija todos los documentos requeridos antes de enviar.']);
            }
            $this->workflow->transition($solicitud, 'en_revision', $student, 'Documentación enviada a revisión por el estudiante.');

            return $solicitud;
        });
    }

    private function recordState(Solicitud $solicitud, string $state, string $message, User $actor): void
    {
        $solicitud->historialEstados()->create([
            'estado_solicitud_id' => EstadoSolicitud::query()->where('nombre', $state)->firstOrFail()->id,
            'usuario_responsable_id' => $actor->id,
            'observacion' => $message,
        ]);
    }
}
