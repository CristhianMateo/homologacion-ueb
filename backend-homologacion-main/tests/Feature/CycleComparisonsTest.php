<?php

namespace Tests\Feature;

use App\Models\AsignaturaCredito;
use App\Models\MallaCurricular;
use App\Models\TramiteProceso;
use Tests\Feature\Coordinator\CoordinatorWorkflowTestCase;

class CycleComparisonsTest extends CoordinatorWorkflowTestCase
{
    public function test_cycle_creates_independent_equivalences_each_keeping_its_own_grade(): void
    {
        $c = $this->scenario('en_proceso');
        [$origin, $destination, $targets, $sources] = $this->cycles($c);

        $this->postJson($this->url($c), $this->body($origin, $destination, [
            ['asignatura_origen_id' => $sources[0]->id, 'asignatura_destino_id' => $targets[0]->id, 'calificacion_origen' => 8.5, 'porcentaje_coincidencia' => 90],
            ['asignatura_origen_id' => $sources[1]->id, 'asignatura_destino_id' => $targets[1]->id, 'calificacion_origen' => 7, 'porcentaje_coincidencia' => 85],
        ]))->assertCreated()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.calificacion_destino', '8.50')
            ->assertJsonPath('data.1.calificacion_destino', '7.00');

        $this->assertSame(2, $c['solicitud']->comparacionesAsignaturas()->count());
    }

    public function test_cycle_does_not_pair_by_position_or_cycle_size(): void
    {
        $c = $this->scenario('en_proceso');
        [$origin, $destination, $targets, $sources] = $this->cycles($c);

        // El ciclo nuevo pertenece a otra malla: no se acepta una pareja ajena a los ciclos elegidos.
        $this->postJson($this->url($c), $this->body($origin, $destination, [
            ['asignatura_origen_id' => $sources[2]->id, 'asignatura_destino_id' => $targets[0]->id, 'calificacion_origen' => 8, 'porcentaje_coincidencia' => 90],
        ]))->assertUnprocessable()->assertJsonValidationErrors('equivalencias.0');

        $this->assertSame(0, $c['solicitud']->comparacionesAsignaturas()->count());
    }

    public function test_cycle_rejects_insufficient_credits_and_rolls_back_the_whole_batch(): void
    {
        $c = $this->scenario('en_proceso');
        [$origin, $destination, $targets, $sources] = $this->cycles($c);

        $this->postJson($this->url($c), $this->body($origin, $destination, [
            ['asignatura_origen_id' => $sources[0]->id, 'asignatura_destino_id' => $targets[0]->id, 'calificacion_origen' => 8, 'porcentaje_coincidencia' => 90],
            ['asignatura_origen_id' => $sources[3]->id, 'asignatura_destino_id' => $targets[1]->id, 'calificacion_origen' => 8, 'porcentaje_coincidencia' => 90],
        ]))->assertUnprocessable()->assertJsonValidationErrors('equivalencias.1');

        $this->assertSame(0, $c['solicitud']->comparacionesAsignaturas()->count());
    }

    public function test_cycle_requires_grade_and_valid_similarity_for_homologation_and_rejects_reused_subjects(): void
    {
        $c = $this->scenario('en_proceso');
        $c['solicitud']->update(['tramite_proceso_id' => TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'homologacion'))->firstOrFail()->id]);
        [$origin, $destination, $targets, $sources] = $this->cycles($c);
        $row = ['asignatura_origen_id' => $sources[0]->id, 'asignatura_destino_id' => $targets[0]->id, 'calificacion_origen' => 8, 'porcentaje_coincidencia' => 90];

        $this->postJson($this->url($c), $this->body($origin, $destination, [[...$row, 'porcentaje_coincidencia' => 79]]))
            ->assertUnprocessable()->assertJsonValidationErrors('equivalencias.0.porcentaje_coincidencia');
        $this->postJson($this->url($c), $this->body($origin, $destination, [[...$row, 'calificacion_origen' => null]]))
            ->assertUnprocessable()->assertJsonValidationErrors('equivalencias.0.calificacion_origen');

        $this->postJson($this->url($c), $this->body($origin, $destination, [$row]))->assertCreated();
        $this->postJson($this->url($c), $this->body($origin, $destination, [
            ['asignatura_origen_id' => $sources[0]->id, 'asignatura_destino_id' => $targets[1]->id, 'calificacion_origen' => 8, 'porcentaje_coincidencia' => 90],
        ]))->assertConflict();
        $this->assertSame(1, $c['solicitud']->comparacionesAsignaturas()->count());
    }

    /** @return array{MallaCurricular, MallaCurricular, array<int, AsignaturaCredito>, array<int, AsignaturaCredito>} */
    private function cycles(array $c): array
    {
        $origin = MallaCurricular::query()->create(['nombre' => 'Software 2020', 'tipo' => 'origen', 'carrera_id' => $c['career']->id, 'estudiante_id' => $c['student']->id, 'creador_id' => $c['coordinator']->id]);
        $destination = MallaCurricular::query()->create(['nombre' => 'Software 2026', 'tipo' => 'institucional', 'carrera_id' => $c['career']->id, 'creador_id' => $c['coordinator']->id]);
        $targets = [
            $destination->asignaturas()->create(['codigo_asignatura' => 'DES-1', 'nombre_asignatura' => 'Matemática I', 'numero_creditos' => 4, 'nivel_ciclo' => 'primero']),
            $destination->asignaturas()->create(['codigo_asignatura' => 'DES-2', 'nombre_asignatura' => 'Fundamentos de Programación', 'numero_creditos' => 4, 'nivel_ciclo' => 'primero']),
        ];
        $sources = [
            $origin->asignaturas()->create(['codigo_asignatura' => 'ORI-1', 'nombre_asignatura' => 'Matemática I', 'numero_creditos' => 4, 'nivel_ciclo' => 'primero']),
            $origin->asignaturas()->create(['codigo_asignatura' => 'ORI-2', 'nombre_asignatura' => 'Programación I', 'numero_creditos' => 4, 'nivel_ciclo' => 'primero']),
            $origin->asignaturas()->create(['codigo_asignatura' => 'ORI-3', 'nombre_asignatura' => 'Otro ciclo', 'numero_creditos' => 4, 'nivel_ciclo' => 'segundo']),
            $origin->asignaturas()->create(['codigo_asignatura' => 'ORI-4', 'nombre_asignatura' => 'Legislación', 'numero_creditos' => 2, 'nivel_ciclo' => 'primero']),
        ];

        return [$origin, $destination, $targets, $sources];
    }

    /** @param array<int, array<string, mixed>> $rows */
    private function body(MallaCurricular $origin, MallaCurricular $destination, array $rows): array
    {
        return ['malla_origen_id' => $origin->id, 'malla_destino_id' => $destination->id, 'ciclo_origen' => '1', 'ciclo_destino' => '1', 'equivalencias' => $rows];
    }

    private function url(array $c): string
    {
        return '/api/v1/coordinator/solicitudes/'.$c['solicitud']->id.'/comparisons/cycle';
    }
}
