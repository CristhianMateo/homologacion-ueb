<?php

namespace App\Services;

use App\Models\AsignaturaCredito;
use App\Models\ComparacionAsignatura;
use App\Models\MallaCurricular;
use App\Models\ResultadoSolicitud;
use App\Models\Solicitud;
use App\Models\StudentRegister;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AcademicAnalysisService
{
    public function __construct(
        private CoordinatorAccessService $access,
        private SolicitudWorkflowService $workflow,
    ) {}

    /** @return Collection<int, ComparacionAsignatura> */
    public function createCycleComparisons(User $coordinator, Solicitud $solicitud, array $data): Collection
    {
        return DB::transaction(function () use ($coordinator, $solicitud, $data): Collection {
            $locked = $this->access->solicitud($coordinator, $solicitud->id, true);
            $created = collect();
            foreach ($data['equivalencias'] as $index => $row) {
                $source = AsignaturaCredito::findOrFail($row['asignatura_origen_id']);
                $target = AsignaturaCredito::findOrFail($row['asignatura_destino_id']);
                if ($source->malla_curricular_id !== (int) $data['malla_origen_id'] || $target->malla_curricular_id !== (int) $data['malla_destino_id'] || (string) $source->nivel_ciclo !== $data['ciclo_origen'] || (string) $target->nivel_ciclo !== $data['ciclo_destino']) {
                    throw ValidationException::withMessages(['equivalencias.'.$index => 'Las materias deben pertenecer a las mallas y ciclos seleccionados.']);
                }
                if ($source->numero_creditos < $target->numero_creditos) {
                    throw ValidationException::withMessages(['equivalencias.'.$index => 'Los créditos de origen son insuficientes. Revise esta materia individualmente.']);
                }
                $created->push($this->createComparison($coordinator, $locked, [
                    ...$row,
                    'calificaciones_origen' => [$source->id => $row['calificacion_origen'] ?? null],
                ]));
            }

            return $created;
        });
    }

    /** @param array{asignatura_origen_id: int, asignatura_destino_id: int, porcentaje_coincidencia?: float|int|string|null, observacion?: string|null} $data */
    public function createComparison(User $coordinator, Solicitud $solicitud, array $data): ComparacionAsignatura
    {
        return DB::transaction(function () use ($coordinator, $solicitud, $data): ComparacionAsignatura {
            $locked = $this->access->solicitud($coordinator, $solicitud->id, true);
            $data['porcentaje_coincidencia'] = $locked->isRecognition() ? null : ($data['porcentaje_coincidencia'] ?? null);
            $this->validateSimilarity($locked, $data['porcentaje_coincidencia']);
            abort_unless($this->workflow->currentState($locked) === 'en_proceso', 409, 'La solicitud no está en etapa de análisis académico.');
            [$origins, $destination] = $this->validatedGroup($locked, $data);
            [$originGrades, $calculatedGrade] = $this->originGrades($data, $origins, $locked);
            $origin = $origins->first();
            abort_if($locked->comparacionesAsignaturas()->where([
                'asignatura_origen_id' => $origin->id,
                'asignatura_destino_id' => $destination->id,
            ])->exists(), 409, 'La comparación ya está registrada.');

            $comparison = $locked->comparacionesAsignaturas()->create([
                'asignatura_origen_id' => $origin->id,
                'asignatura_destino_id' => $destination->id,
                'porcentaje_coincidencia' => $data['porcentaje_coincidencia'],
                'observacion' => $data['observacion'] ?? null,
                'calificacion_origen' => $calculatedGrade ?? ($data['calificacion_origen'] ?? null),
                'calificacion_destino' => $calculatedGrade ?? ($locked->isRecognition() ? ($data['calificacion_origen'] ?? null) : ($data['calificacion_destino'] ?? null)),
                'calificaciones_origen' => $originGrades,
            ]);
            $comparison->asignaturasOrigen()->sync($origins->modelKeys());
            $this->recalculate($locked, $coordinator);

            return $comparison;
        })->fresh(['asignaturaOrigen.mallaCurricular', 'asignaturasOrigen.mallaCurricular', 'asignaturaDestino.mallaCurricular']);
    }

    /** @param array{asignatura_origen_id: int, asignatura_destino_id: int, porcentaje_coincidencia?: float|int|string|null, observacion?: string|null} $data */
    public function updateComparison(User $coordinator, int $id, array $data): ComparacionAsignatura
    {
        return DB::transaction(function () use ($coordinator, $id, $data): ComparacionAsignatura {
            $comparison = $this->access->comparison($coordinator, $id);
            $solicitud = $this->access->solicitud($coordinator, $comparison->solicitud_id, true);
            $data['porcentaje_coincidencia'] = $solicitud->isRecognition() ? null : ($data['porcentaje_coincidencia'] ?? null);
            $this->validateSimilarity($solicitud, $data['porcentaje_coincidencia']);
            abort_unless($this->workflow->currentState($solicitud) === 'en_proceso', 409, 'La solicitud no está en etapa de análisis académico.');
            [$origins, $destination] = $this->validatedGroup($solicitud, $data, $comparison->id);
            [$originGrades, $calculatedGrade] = $this->originGrades($data, $origins, $solicitud);
            $sameOrigins = $origins->modelKeys() === $comparison->asignaturasOrigen()->pluck('asignaturas_creditos.id')->all();
            $comparison->update([
                'asignatura_origen_id' => $origins->first()->id,
                'asignatura_destino_id' => $destination->id,
                'porcentaje_coincidencia' => $data['porcentaje_coincidencia'],
                'observacion' => $data['observacion'] ?? null,
                'calificacion_origen' => $calculatedGrade ?? (array_key_exists('calificacion_origen', $data) ? $data['calificacion_origen'] : ($sameOrigins ? $comparison->calificacion_origen : null)),
                'calificacion_destino' => $calculatedGrade ?? ($solicitud->isRecognition() && array_key_exists('calificacion_origen', $data) ? $data['calificacion_origen'] : (array_key_exists('calificacion_destino', $data) && ! $solicitud->isRecognition() ? $data['calificacion_destino'] : ($sameOrigins ? $comparison->calificacion_destino : null))),
                'calificaciones_origen' => $originGrades ?? ($sameOrigins ? $comparison->calificaciones_origen : null),
            ]);
            $comparison->asignaturasOrigen()->sync($origins->modelKeys());
            $this->recalculate($solicitud, $coordinator);

            return $comparison;
        })->fresh(['asignaturaOrigen.mallaCurricular', 'asignaturasOrigen.mallaCurricular', 'asignaturaDestino.mallaCurricular']);
    }

    /** @param array{conclusion_general?: string, total_creditos_reconocidos?: int} $data Datos antiguos ignorados; el resultado se calcula en el servidor. */
    public function createResult(User $coordinator, Solicitud $solicitud, array $data): ResultadoSolicitud
    {
        return DB::transaction(function () use ($coordinator, $solicitud): ResultadoSolicitud {
            $locked = $this->access->solicitud($coordinator, $solicitud->id, true);
            abort_unless($this->workflow->currentState($locked) === 'en_proceso', 409, 'La solicitud no está en etapa de análisis académico.');
            abort_unless($this->workflow->requirementsApproved($locked), 409, 'Los requisitos previos no están aprobados.');
            abort_unless($locked->comparacionesAsignaturas()->exists(), 409, 'Debe registrar al menos una comparación académica.');
            // El cliente no decide ni la conclusión ni los créditos.
            $this->refreshRegisteredGrades($locked);
            $this->assertValidSimilarities($locked);
            $result = $this->recalculate($locked, $coordinator);
            $this->workflow->transition($locked, 'revisado', $coordinator, 'Equivalencias revisadas manualmente. Créditos y cobertura calculados con las materias seleccionadas.');

            return $result;
        });
    }

    /** @param array{malla_origen_id: int, malla_destino_id: int, observacion?: string|null} $data */
    public function compareCurricula(User $coordinator, Solicitud $solicitud, array $data): ResultadoSolicitud
    {
        return DB::transaction(function () use ($coordinator, $solicitud, $data): ResultadoSolicitud {
            $locked = $this->access->solicitud($coordinator, $solicitud->id, true);
            abort_unless($this->workflow->currentState($locked) === 'en_proceso' && $this->workflow->requirementsApproved($locked), 409, 'Apruebe los requisitos documentales antes de comparar las mallas.');
            $origin = MallaCurricular::query()->findOrFail($data['malla_origen_id']);
            $destination = $this->access->curriculum($coordinator, $data['malla_destino_id']);
            abort_if($origin->tipo === 'origen' && $origin->estudiante_id !== $locked->estudiante_id, 404);
            abort_unless($this->isValidOrigin($locked, $origin), 422, 'La malla de origen no corresponde a esta solicitud.');
            abort_unless($destination->tipo === 'institucional' && $destination->carrera_id === $locked->carrera_id, 422, 'Seleccione la malla institucional de la carrera de destino.');
            abort_unless($origin->activa && $destination->activa, 422, 'Las dos mallas deben estar activas.');
            $originSubjects = $origin->asignaturas()->orderBy('id')->lockForUpdate()->get();
            $destinationSubjects = $destination->asignaturas()->orderBy('id')->lockForUpdate()->get();
            abort_if($originSubjects->isEmpty() || $destinationSubjects->isEmpty() || $destinationSubjects->sum('numero_creditos') <= 0, 422, 'Las mallas deben tener asignaturas y la de destino debe tener créditos positivos.');
            abort_unless($locked->comparacionesAsignaturas()->exists() || filled($data['observacion'] ?? null), 422, 'Registre equivalencias manuales o indique por qué no existen equivalencias antes de finalizar.');
            $this->refreshRegisteredGrades($locked);
            $this->assertValidSimilarities($locked);
            $result = $this->recalculate($locked, $coordinator, $origin, $destination, $data['observacion'] ?? null);
            $this->workflow->transition($locked, 'revisado', $coordinator, 'Comparación manual de mallas completada: '.$result->total_creditos_reconocidos.' créditos reconocidos; cobertura '.$result->porcentaje_cobertura.'%.');

            return $result;
        });
    }

    /** Recalcula el borrador con créditos de destino únicos; conserva una instantánea auditable. */
    public function recalculate(Solicitud $solicitud, User $coordinator, ?MallaCurricular $origin = null, ?MallaCurricular $destination = null, ?string $observation = null): ResultadoSolicitud
    {
        $comparisons = $solicitud->comparacionesAsignaturas()->with(['asignaturaOrigen.mallaCurricular', 'asignaturasOrigen.mallaCurricular', 'asignaturaDestino.mallaCurricular'])->orderByDesc('porcentaje_coincidencia')->orderBy('id')->get();
        $origin ??= $comparisons->first()?->asignaturaOrigen->mallaCurricular;
        $destination ??= $comparisons->first()?->asignaturaDestino->mallaCurricular;
        $existing = $solicitud->resultado()->first();
        if (! $destination && $existing?->malla_destino_id) {
            $destination = MallaCurricular::find($existing->malla_destino_id);
            $origin = MallaCurricular::find($existing->malla_origen_id);
        }
        abort_unless($destination && $origin, 422, 'Seleccione las mallas que se compararán.');
        abort_if($comparisons->contains(fn ($comparison): bool => $comparison->asignaturaDestino->malla_curricular_id !== $destination->id || $comparison->asignaturaOrigen->malla_curricular_id !== $origin->id), 422, 'Todas las comparaciones deben corresponder al mismo par de mallas.');
        $subjects = $destination->asignaturas()->orderBy('id')->get();
        $total = (int) $subjects->sum('numero_creditos');
        abort_unless($total > 0, 422, 'La malla de destino debe tener créditos positivos.');
        $usedOrigins = $recognized = [];
        foreach ($comparisons as $comparison) {
            $sources = $comparison->asignaturasOrigen->isNotEmpty() ? $comparison->asignaturasOrigen : collect([$comparison->asignaturaOrigen]);
            if ($sources->sum('numero_creditos') < $comparison->asignaturaDestino->numero_creditos || $sources->contains(fn ($subject) => isset($usedOrigins[$subject->id])) || ! $solicitud->acceptsSimilarity((float) $comparison->porcentaje_coincidencia) || isset($usedOrigins[$comparison->asignatura_origen_id]) || isset($recognized[$comparison->asignatura_destino_id])) {
                continue;
            }
            $recognized[$comparison->asignatura_destino_id] = $comparison;
            foreach ($sources as $source) {
                $usedOrigins[$source->id] = true;
            }
        }
        $credits = (int) $subjects->whereIn('id', array_keys($recognized))->sum('numero_creditos');
        $coverage = 100 * $credits / $total;
        $conclusion = $coverage >= config('homologacion.cobertura_total_minima') && count($recognized) === $subjects->count() ? 'total'
            : ($credits > 0 && $coverage >= config('homologacion.cobertura_parcial_minima') ? 'parcial' : 'rechazada');

        return $solicitud->resultado()->updateOrCreate([], [
            'coordinador_id' => $coordinator->id, 'malla_origen_id' => $origin->id, 'malla_destino_id' => $destination->id,
            'total_creditos_reconocidos' => $credits, 'total_creditos_destino' => $total,
            'porcentaje_cobertura' => round($coverage, 2), 'conclusion_general' => $conclusion, 'observacion' => $observation ?? $existing?->observacion,
            'criterios_aplicados' => [
                ...config('homologacion'), 'coincidencia_minima' => $solicitud->isRecognition() ? null : $solicitud->minimumSimilarity(), 'requiere_similitud' => ! $solicitud->isRecognition(), 'minimo_inclusivo' => true, 'metodo' => 'Equivalencias seleccionadas manualmente por el coordinador; suma de créditos de origen y destino reconocido una sola vez.',
                'malla_origen' => $origin->nombre, 'malla_destino' => $destination->nombre,
                'asignaturas' => $subjects->map(function ($subject) use ($recognized): array {
                    $comparison = $recognized[$subject->id] ?? null;

                    return ['ciclo' => $subject->nivel_ciclo, 'destino' => $subject->codigo_asignatura.' · '.$subject->nombre_asignatura, 'creditos_destino' => $subject->numero_creditos,
                        'origen' => $comparison ? ($comparison->asignaturasOrigen->isNotEmpty() ? $comparison->asignaturasOrigen : collect([$comparison->asignaturaOrigen]))->map(fn ($source) => $source->codigo_asignatura.' · '.$source->nombre_asignatura)->implode(' + ') : 'Sin equivalencia',
                        'creditos_origen' => $comparison ? ($comparison->asignaturasOrigen->isNotEmpty() ? $comparison->asignaturasOrigen->sum('numero_creditos') : $comparison->asignaturaOrigen->numero_creditos) : 0,
                        'coincidencia' => $comparison?->porcentaje_coincidencia === null ? null : (float) $comparison->porcentaje_coincidencia,
                        'calificacion_origen' => $comparison?->calificacion_origen,
                        'calificacion_destino' => $comparison?->calificacion_destino,
                        'ciclo_origen' => $comparison ? ($comparison->asignaturasOrigen->isNotEmpty() ? $comparison->asignaturasOrigen : collect([$comparison->asignaturaOrigen]))->pluck('nivel_ciclo')->implode(' / ') : null,
                        'creditos_reconocidos' => $comparison ? $subject->numero_creditos : 0];
                })->all(),
            ],
        ]);
    }

    /** @return array{Collection<int, AsignaturaCredito>, AsignaturaCredito} */
    private function validatedGroup(Solicitud $solicitud, array $data, ?int $excluded = null): array
    {
        $ids = $data['asignaturas_origen_ids'] ?? [$data['asignatura_origen_id']];
        abort_unless(count($ids) >= 1 && count($ids) <= 2, 422, 'Seleccione una o dos asignaturas de origen por equivalencia.');
        $origins = AsignaturaCredito::query()->with('mallaCurricular')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
        abort_unless($origins->count() === count($ids), 422, 'Seleccione materias de origen existentes y sin repetir.');
        $destination = null;
        foreach ($origins as $origin) {
            [, $destination] = $this->validatedSubjects($solicitud, $origin->id, $data['asignatura_destino_id']);
        }
        abort_unless($origins->pluck('malla_curricular_id')->unique()->count() === 1, 422, 'Las materias de origen deben pertenecer a la misma malla del estudiante.');
        $others = $solicitud->comparacionesAsignaturas()->when($excluded, fn ($query) => $query->where('id', '!=', $excluded));
        abort_if((clone $others)->where('asignatura_destino_id', $destination->id)->exists(), 409, 'Esta materia de destino ya tiene una equivalencia. Edite la equivalencia existente.');
        abort_if((clone $others)->where(fn ($query) => $query->whereIn('asignatura_origen_id', $ids)->orWhereHas('asignaturasOrigen', fn ($sources) => $sources->whereIn('asignaturas_creditos.id', $ids)))->exists(), 409, 'Una materia de origen ya está utilizada en otra equivalencia. No puede reconocer sus créditos dos veces.');

        return [$origins, $destination];
    }

    private function refreshRegisteredGrades(Solicitud $request): void
    {
        if (! $request->isRecognition() || ! $request->circuito_electronico) {
            return;
        }
        foreach ($request->comparacionesAsignaturas()->with(['asignaturaOrigen', 'asignaturasOrigen'])->get() as $comparison) {
            $sources = $comparison->asignaturasOrigen->isNotEmpty() ? $comparison->asignaturasOrigen : collect([$comparison->asignaturaOrigen]);
            [$grades, $mean] = $this->originGrades(['calificaciones_origen' => $comparison->calificaciones_origen ?? []], $sources, $request);
            $comparison->update(['calificaciones_origen' => $grades, 'calificacion_origen' => $mean, 'calificacion_destino' => $mean]);
        }
    }

    /**
     * @param  Collection<int, AsignaturaCredito>  $origins
     * @return array{array<string, float>|null, float|null}
     */
    private function originGrades(array $data, Collection $origins, ?Solicitud $request = null): array
    {
        if ($request?->isRecognition() && $request->circuito_electronico) {
            $record = StudentRegister::where('user_id', $request->estudiante_id)->where('carrera_id', $request->carrera_id)->first();
            $notes = $record ? app(AcademicGradesService::class)->notes($record, $origins->first()->malla_curricular_id) : [];
            $provided = $data['calificaciones_origen'] ?? [];
            $merged = [];
            foreach ($origins as $source) {
                // La nota registrada antes del proceso prevalece; si no existe, se usa la ingresada en este momento.
                if (array_key_exists($source->id, $notes)) {
                    $merged[$source->id] = $notes[$source->id];
                } elseif (isset($provided[$source->id]) && $provided[$source->id] !== '') {
                    $merged[$source->id] = $provided[$source->id];
                } else {
                    throw ValidationException::withMessages(['calificaciones_origen' => 'Registre la nota de cada asignatura de origen o complétela en el Registro de Notas.']);
                }
            }
            $data['calificaciones_origen'] = $merged;
        }
        if (! array_key_exists('calificaciones_origen', $data)) {
            return [null, null];
        }

        $grades = $data['calificaciones_origen'];
        $expected = $origins->modelKeys();
        $received = array_map('intval', array_keys($grades));
        sort($received);
        if ($received !== $expected) {
            throw ValidationException::withMessages(['calificaciones_origen' => 'Registre una nota para cada materia de origen seleccionada.']);
        }

        $normalized = [];
        foreach ($origins as $origin) {
            if ($grades[$origin->id] === null || $grades[$origin->id] === '') {
                throw ValidationException::withMessages(['calificaciones_origen' => 'Registre una nota para cada materia de origen seleccionada.']);
            }
            $normalized[(string) $origin->id] = round((float) $grades[$origin->id], 2);
        }

        return [$normalized, round(array_sum($normalized) / count($normalized), 2)];
    }

    private function validateSimilarity(Solicitud $solicitud, float|int|string|null $percentage): void
    {
        if ($solicitud->isRecognition()) {
            return;
        }
        if ($percentage === null || ! $solicitud->acceptsSimilarity((float) $percentage)) {
            $condition = 'al menos ';
            throw ValidationException::withMessages(['porcentaje_coincidencia' => 'La coincidencia debe ser '.$condition.$solicitud->minimumSimilarity().' % y no superar 100 %.']);
        }
    }

    private function assertValidSimilarities(Solicitud $solicitud): void
    {
        foreach ($solicitud->comparacionesAsignaturas()->get() as $comparison) {
            $this->validateSimilarity($solicitud, $comparison->porcentaje_coincidencia);
        }
    }

    /** @return array{AsignaturaCredito, AsignaturaCredito} */
    private function validatedSubjects(Solicitud $solicitud, int $originId, int $destinationId): array
    {
        abort_if($originId === $destinationId, 422, 'Las asignaturas de origen y destino deben ser diferentes.');
        $origin = AsignaturaCredito::query()->with('mallaCurricular')->findOrFail($originId);
        $destination = AsignaturaCredito::query()->with('mallaCurricular')->findOrFail($destinationId);
        abort_unless($this->isValidOrigin($solicitud, $origin->mallaCurricular), 422, 'La asignatura de origen no corresponde al estudiante de la solicitud.');
        abort_unless($destination->mallaCurricular->tipo === 'institucional', 422, 'La asignatura de destino debe pertenecer a una malla institucional.');
        abort_unless($destination->mallaCurricular->carrera_id === $solicitud->carrera_id, 403, 'La asignatura de destino no corresponde a la carrera autorizada.');

        abort_unless($origin->mallaCurricular->activa && $destination->mallaCurricular->activa, 422, 'Las mallas de origen y destino deben estar activas.');

        return [$origin, $destination];
    }

    public function isValidOrigin(Solicitud $solicitud, MallaCurricular $curriculum): bool
    {
        if ($curriculum->tipo === 'origen') {
            return $curriculum->estudiante_id === $solicitud->estudiante_id;
        }

        return $curriculum->tipo === 'institucional'
            && $solicitud->procedencia_origen === 'interna'
            && filled($solicitud->carrera_origen)
            && $curriculum->carrera()->where('nombre', $solicitud->carrera_origen)->exists();
    }
}
