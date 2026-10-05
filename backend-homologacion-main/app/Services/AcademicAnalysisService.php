<?php

namespace App\Services;

use App\Models\AsignaturaCredito;
use App\Models\ComparacionAsignatura;
use App\Models\MallaCurricular;
use App\Models\ResultadoSolicitud;
use App\Models\Solicitud;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AcademicAnalysisService
{
    public function __construct(
        private CoordinatorAccessService $access,
        private SolicitudWorkflowService $workflow,
    ) {}

    /** @param array{asignatura_origen_id: int, asignatura_destino_id: int, porcentaje_coincidencia: float|int|string, observacion?: string|null} $data */
    public function createComparison(User $coordinator, Solicitud $solicitud, array $data): ComparacionAsignatura
    {
        return DB::transaction(function () use ($coordinator, $solicitud, $data): ComparacionAsignatura {
            $locked = $this->access->solicitud($coordinator, $solicitud->id, true);
            abort_unless($this->workflow->currentState($locked) === 'en_proceso', 409, 'La solicitud no está en etapa de análisis académico.');
            [$origin, $destination] = $this->validatedSubjects($locked, $data['asignatura_origen_id'], $data['asignatura_destino_id']);
            abort_if($locked->comparacionesAsignaturas()->where([
                'asignatura_origen_id' => $origin->id,
                'asignatura_destino_id' => $destination->id,
            ])->exists(), 409, 'La comparación ya está registrada.');

            $comparison = $locked->comparacionesAsignaturas()->create([
                'asignatura_origen_id' => $origin->id,
                'asignatura_destino_id' => $destination->id,
                'porcentaje_coincidencia' => $data['porcentaje_coincidencia'],
                'observacion' => $data['observacion'] ?? null,
            ]);
            $this->recalculate($locked, $coordinator);

            return $comparison;
        })->load(['asignaturaOrigen.mallaCurricular', 'asignaturaDestino.mallaCurricular']);
    }

    /** @param array{asignatura_origen_id: int, asignatura_destino_id: int, porcentaje_coincidencia: float|int|string, observacion?: string|null} $data */
    public function updateComparison(User $coordinator, int $id, array $data): ComparacionAsignatura
    {
        return DB::transaction(function () use ($coordinator, $id, $data): ComparacionAsignatura {
            $comparison = $this->access->comparison($coordinator, $id);
            $solicitud = $this->access->solicitud($coordinator, $comparison->solicitud_id, true);
            abort_unless($this->workflow->currentState($solicitud) === 'en_proceso', 409, 'La solicitud no está en etapa de análisis académico.');
            $this->validatedSubjects($solicitud, $data['asignatura_origen_id'], $data['asignatura_destino_id']);
            abort_if($solicitud->comparacionesAsignaturas()
                ->where('asignatura_origen_id', $data['asignatura_origen_id'])
                ->where('asignatura_destino_id', $data['asignatura_destino_id'])
                ->where('id', '!=', $comparison->id)
                ->exists(), 409, 'La comparación ya está registrada.');
            $comparison->update($data);
            $this->recalculate($solicitud, $coordinator);

            return $comparison;
        })->load(['asignaturaOrigen.mallaCurricular', 'asignaturaDestino.mallaCurricular']);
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
            $result = $this->recalculate($locked, $coordinator);
            $this->workflow->transition($locked, 'revisado', $coordinator, 'Comparación académica completada. Créditos y resultado calculados automáticamente.');

            return $result;
        });
    }

    /** @param array{malla_origen_id: int, malla_destino_id: int, observacion?: string|null} $data */
    public function compareCurricula(User $coordinator, Solicitud $solicitud, array $data): ResultadoSolicitud
    {
        return DB::transaction(function () use ($coordinator, $solicitud, $data): ResultadoSolicitud {
            $locked = $this->access->solicitud($coordinator, $solicitud->id, true);
            abort_unless($this->workflow->currentState($locked) === 'en_proceso' && $this->workflow->requirementsApproved($locked), 409, 'Apruebe los requisitos documentales antes de comparar las mallas.');
            $origin = $this->access->curriculum($coordinator, $data['malla_origen_id']);
            $destination = $this->access->curriculum($coordinator, $data['malla_destino_id']);
            abort_unless($origin->tipo === 'origen' && $origin->estudiante_id === $locked->estudiante_id, 422, 'La malla de origen debe corresponder al estudiante de esta solicitud.');
            abort_unless($destination->tipo === 'institucional' && $destination->carrera_id === $locked->carrera_id, 422, 'Seleccione la malla institucional de la carrera de destino.');
            abort_unless($origin->activa && $destination->activa, 422, 'Las dos mallas deben estar activas.');
            $originSubjects = $origin->asignaturas()->orderBy('id')->lockForUpdate()->get();
            $destinationSubjects = $destination->asignaturas()->orderBy('id')->lockForUpdate()->get();
            abort_if($originSubjects->isEmpty() || $destinationSubjects->isEmpty() || $destinationSubjects->sum('numero_creditos') <= 0, 422, 'Las mallas deben tener asignaturas y la de destino debe tener créditos positivos.');
            $candidates = [];
            foreach ($originSubjects as $source) {
                foreach ($destinationSubjects as $target) {
                    $score = $this->similarity($source->nombre_asignatura, $target->nombre_asignatura);
                    if ($score >= config('homologacion.coincidencia_minima')) {
                        $candidates[] = ['origin' => $source->id, 'destination' => $target->id, 'score' => $score];
                    }
                }
            }
            usort($candidates, fn (array $a, array $b): int => ($b['score'] <=> $a['score']) ?: ($a['origin'] <=> $b['origin']) ?: ($a['destination'] <=> $b['destination']));
            $locked->comparacionesAsignaturas()->delete();
            $usedOrigins = $usedDestinations = [];
            foreach ($candidates as $candidate) {
                // Emparejamiento uno a uno: evita reconocer dos veces una asignatura.
                if (isset($usedOrigins[$candidate['origin']]) || isset($usedDestinations[$candidate['destination']])) {
                    continue;
                }
                $locked->comparacionesAsignaturas()->create([
                    'asignatura_origen_id' => $candidate['origin'], 'asignatura_destino_id' => $candidate['destination'],
                    'porcentaje_coincidencia' => $candidate['score'], 'observacion' => 'Coincidencia automática por nombre normalizado.',
                ]);
                $usedOrigins[$candidate['origin']] = $usedDestinations[$candidate['destination']] = true;
            }
            $result = $this->recalculate($locked, $coordinator, $origin, $destination, $data['observacion'] ?? null);
            $this->workflow->transition($locked, 'revisado', $coordinator, 'Comparación de mallas completada automáticamente: '.$result->total_creditos_reconocidos.' créditos reconocidos; cobertura '.$result->porcentaje_cobertura.'%.');

            return $result;
        });
    }

    /** Recalcula el borrador con créditos de destino únicos; conserva una instantánea auditable. */
    public function recalculate(Solicitud $solicitud, User $coordinator, ?MallaCurricular $origin = null, ?MallaCurricular $destination = null, ?string $observation = null): ResultadoSolicitud
    {
        $comparisons = $solicitud->comparacionesAsignaturas()->with(['asignaturaOrigen', 'asignaturaDestino'])->orderByDesc('porcentaje_coincidencia')->orderBy('id')->get();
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
            if ((float) $comparison->porcentaje_coincidencia < config('homologacion.coincidencia_minima') || isset($usedOrigins[$comparison->asignatura_origen_id]) || isset($recognized[$comparison->asignatura_destino_id])) {
                continue;
            }
            $recognized[$comparison->asignatura_destino_id] = $comparison;
            $usedOrigins[$comparison->asignatura_origen_id] = true;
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
                ...config('homologacion'), 'metodo' => 'Nombre normalizado y similitud; emparejamiento único por mejor coincidencia.',
                'malla_origen' => $origin->nombre, 'malla_destino' => $destination->nombre,
                'asignaturas' => $subjects->map(function ($subject) use ($recognized): array {
                    $comparison = $recognized[$subject->id] ?? null;

                    return ['destino' => $subject->codigo_asignatura.' · '.$subject->nombre_asignatura, 'creditos_destino' => $subject->numero_creditos,
                        'origen' => $comparison ? $comparison->asignaturaOrigen->codigo_asignatura.' · '.$comparison->asignaturaOrigen->nombre_asignatura : 'Sin equivalencia',
                        'creditos_origen' => $comparison?->asignaturaOrigen->numero_creditos ?? 0,
                        'coincidencia' => $comparison ? (float) $comparison->porcentaje_coincidencia : 0,
                        'creditos_reconocidos' => $comparison ? $subject->numero_creditos : 0];
                })->all(),
            ],
        ]);
    }

    private function similarity(string $origin, string $destination): float
    {
        $normalize = fn (string $text): string => trim(preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($text))));
        $a = $normalize($origin);
        $b = $normalize($destination);
        if ($a === '' || $b === '') {
            return 0;
        }
        if ($a === $b) {
            return 100;
        }
        // Niveles distintos (Matemática I / II o 1 / 2) no son una equivalencia automática.
        preg_match_all('/\b(?:[0-9]+|i{1,3}|iv|v|vi{1,3}|ix|x)\b/', $a, $originLevels);
        preg_match_all('/\b(?:[0-9]+|i{1,3}|iv|v|vi{1,3}|ix|x)\b/', $b, $destinationLevels);
        if ($originLevels[0] !== $destinationLevels[0]) {
            return 0;
        }
        similar_text($a, $b, $percentage);

        return round($percentage, 2);
    }

    /** @return array{AsignaturaCredito, AsignaturaCredito} */
    private function validatedSubjects(Solicitud $solicitud, int $originId, int $destinationId): array
    {
        abort_if($originId === $destinationId, 422, 'Las asignaturas de origen y destino deben ser diferentes.');
        $origin = AsignaturaCredito::query()->with('mallaCurricular')->findOrFail($originId);
        $destination = AsignaturaCredito::query()->with('mallaCurricular')->findOrFail($destinationId);
        abort_unless($origin->mallaCurricular->tipo === 'origen' && $origin->mallaCurricular->estudiante_id === $solicitud->estudiante_id, 422, 'La asignatura de origen no corresponde al estudiante de la solicitud.');
        abort_unless($destination->mallaCurricular->tipo === 'institucional', 422, 'La asignatura de destino debe pertenecer a una malla institucional.');
        abort_unless($destination->mallaCurricular->carrera_id === $solicitud->carrera_id, 403, 'La asignatura de destino no corresponde a la carrera autorizada.');

        return [$origin, $destination];
    }
}
