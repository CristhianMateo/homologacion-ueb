<?php

namespace App\Services;

use App\Models\AcademicGradeSheet;
use App\Models\MallaCurricular;
use App\Models\Solicitud;
use App\Models\StudentRegister;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AcademicGradesService
{
    public function record(User $actor, int $id, bool $lock = false): StudentRegister
    {
        abort_unless($actor->hasRole('coordinador'), 403);

        return StudentRegister::whereIn('carrera_id', app(CoordinatorAccessService::class)->careerIds($actor))->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($id);
    }

    public function curriculum(User $actor, StudentRegister $record, int $id): MallaCurricular
    {
        $malla = MallaCurricular::with('asignaturas')->findOrFail($id);
        abort_unless($malla->tipo === 'institucional' || ($record->user_id && $malla->estudiante_id === $record->user_id), 404);
        abort_unless($malla->activa && ($malla->carrera_id === $record->carrera_id || ($malla->tipo === 'origen' && $malla->carrera_id === null && $malla->estudiante_id === $record->user_id)) && $record->carrera->activa && (! $record->carrera->facultad_id || $record->carrera->facultad?->activa), 422, 'Seleccione una malla activa de la carrera del estudiante.');
        abort_if($record->modalidad_id && $malla->modalidad_id && $record->modalidad_id !== $malla->modalidad_id, 422, 'La malla debe corresponder a la modalidad del estudiante.');

        return $malla;
    }

    public function save(User $actor, int $id, array $data): AcademicGradeSheet
    {
        return DB::transaction(function () use ($actor, $id, $data): AcademicGradeSheet {
            $record = $this->record($actor, $id, true);
            $requests = Solicitud::where('estudiante_id', $record->user_id)->where('carrera_id', $record->carrera_id)->whereHas('tramiteProceso.tipoTramite', fn ($q) => $q->where('nombre', 'reconocimiento'))->orderBy('id')->lockForUpdate()->get();
            $malla = $this->curriculum($actor, $record, $data['malla_id']);
            $subjects = $malla->asignaturas()->where('nivel_ciclo', (string) $data['ciclo'])->orderBy('id')->lockForUpdate()->get();
            abort_if($subjects->isEmpty(), 422, 'Esta malla no tiene asignaturas en el ciclo seleccionado.');
            $notes = $data['notas'];
            foreach (array_keys($notes) as $key) {
                abort_unless(preg_match('/\A[1-9][0-9]*\z/', (string) $key), 422, 'Una asignatura del registro no es válida.');
            }
            $ids = array_map('intval', array_keys($notes));
            abort_if(array_diff($ids, $subjects->modelKeys()), 422, 'Solo se pueden registrar notas de las asignaturas del ciclo seleccionado.');
            if ($data['completar'] && count($ids) !== $subjects->count()) {
                throw ValidationException::withMessages(['notas' => 'Registre todas las notas del ciclo antes de marcarlo como completado.']);
            }
            $sheet = AcademicGradeSheet::where('student_register_id', $id)->where('malla_curricular_id', $malla->id)->where('ciclo', $data['ciclo'])->lockForUpdate()->first();
            abort_unless(($sheet?->version ?? 0) === (int) $data['version'], 409, 'Las notas cambiaron. Vuelva a abrir el registro antes de guardar.');
            abort_if($sheet?->completado_at && ! filled($data['motivo'] ?? null), 422, 'Indique el motivo de la corrección del registro completado.');
            $notes = collect($notes)->map(fn ($value) => round((float) $value, 2))->all();
            $sheet = AcademicGradeSheet::updateOrCreate(['student_register_id' => $id, 'malla_curricular_id' => $malla->id, 'ciclo' => $data['ciclo']], ['notas' => $notes, 'version' => ($sheet?->version ?? 0) + 1, 'registrado_por_id' => $actor->id, 'completado_at' => $data['completar'] ? now() : null]);
            DB::table('academic_grade_revisions')->insert(['academic_grade_sheet_id' => $sheet->id, 'usuario_id' => $actor->id, 'version' => $sheet->version, 'notas' => json_encode($notes, JSON_THROW_ON_ERROR), 'completado' => $data['completar'], 'motivo' => $data['motivo'] ?? null, 'created_at' => now()]);
            $grades = $this->notes($record, $malla->id);
            foreach ($requests as $request) {
                if (app(SolicitudWorkflowService::class)->currentState($request) !== 'en_proceso') {
                    continue;
                }
                foreach ($request->comparacionesAsignaturas()->with(['asignaturaOrigen', 'asignaturasOrigen'])->get() as $comparison) {
                    $sources = $comparison->asignaturasOrigen->isNotEmpty() ? $comparison->asignaturasOrigen : collect([$comparison->asignaturaOrigen]);
                    if ($sources->first()->malla_curricular_id !== $malla->id) {
                        continue;
                    }
                    $values = $sources->mapWithKeys(fn ($source) => [$source->id => $grades[$source->id] ?? null])->all();
                    $complete = ! in_array(null, $values, true);
                    $mean = $complete ? round(array_sum($values) / count($values), 2) : null;
                    $comparison->update(['calificaciones_origen' => $complete ? $values : null, 'calificacion_origen' => $mean, 'calificacion_destino' => $mean]);
                }
                if ($request->comparacionesAsignaturas()->exists()) {
                    app(AcademicAnalysisService::class)->recalculate($request, $request->coordinador);
                }
            }

            return $sheet;
        });
    }

    public function notes(StudentRegister $record, int $curriculumId): array
    {
        return AcademicGradeSheet::where('student_register_id', $record->id)->where('malla_curricular_id', $curriculumId)->whereNotNull('completado_at')->get()->flatMap(fn ($sheet) => collect($sheet->notas)->map(fn ($grade, $id) => ['id' => $id, 'grade' => $grade]))->mapWithKeys(fn ($row) => [$row['id'] => $row['grade']])->all();
    }
}
