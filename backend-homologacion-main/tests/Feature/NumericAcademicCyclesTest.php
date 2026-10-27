<?php

namespace Tests\Feature;

use App\Models\MallaCurricular;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Coordinator\CoordinatorWorkflowTestCase;

class NumericAcademicCyclesTest extends CoordinatorWorkflowTestCase
{
    public function test_career_cycle_count_limits_new_subjects_and_preserves_used_cycles(): void
    {
        $c = $this->scenario();
        $c['career']->update(['numero_ciclos' => 8]);
        $malla = MallaCurricular::create(['nombre' => 'Malla de ocho ciclos', 'tipo' => 'institucional', 'carrera_id' => $c['career']->id, 'creador_id' => $c['coordinator']->id]);
        $url = '/api/v1/coordinator/curricula/'.$malla->id.'/subjects';
        $this->postJson($url, ['codigo_asignatura' => 'OCT8', 'nombre_asignatura' => 'Materia octavo', 'numero_creditos' => 4, 'nivel_ciclo' => 8])->assertCreated();
        $this->postJson($url, ['codigo_asignatura' => 'NOV9', 'nombre_asignatura' => 'Materia inválida', 'numero_creditos' => 4, 'nivel_ciclo' => 9])->assertUnprocessable()->assertJsonValidationErrors('nivel_ciclo');
        try {
            $c['career']->update(['numero_ciclos' => 7]);
            $this->fail('No se debe retirar un ciclo utilizado.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('numero_ciclos', $exception->errors());
        }
        $this->assertEquals(8, $c['career']->fresh()->numero_ciclos);
        $this->assertDatabaseHas('asignaturas_creditos', ['codigo_asignatura' => 'OCT8', 'nivel_ciclo' => 8]);
    }

    public function test_subjects_accept_numbers_preserve_legacy_input_and_reject_unknown_cycles(): void
    {
        $c = $this->scenario();
        $malla = MallaCurricular::create(['nombre' => 'Malla numérica', 'tipo' => 'institucional', 'carrera_id' => $c['career']->id, 'creador_id' => $c['coordinator']->id]);
        $url = '/api/v1/coordinator/curricula/'.$malla->id.'/subjects';
        $base = ['nombre_asignatura' => 'Matemática', 'numero_creditos' => 4];
        $this->postJson($url, [...$base, 'codigo_asignatura' => 'NUM1', 'nivel_ciclo' => 3])->assertCreated()->assertJsonPath('data.nivel_ciclo', 3);
        $this->postJson($url, [...$base, 'codigo_asignatura' => 'LEG1', 'nivel_ciclo' => 'octavo'])->assertCreated()->assertJsonPath('data.nivel_ciclo', 8);
        $this->assertDatabaseHas('asignaturas_creditos', ['codigo_asignatura' => 'LEG1', 'nivel_ciclo' => 8]);
        $this->postJson($url, [...$base, 'codigo_asignatura' => 'BAD1', 'nivel_ciclo' => 11])->assertUnprocessable()->assertJsonValidationErrors('nivel_ciclo');
    }

    public function test_period_years_are_not_reinterpreted_as_cycles(): void
    {
        $student = User::factory()->create();
        $base = ['universidad_origen' => 'Otra universidad', 'carrera_origen' => 'Software', 'tipo_institucion' => 'publica'];
        $historic = $student->antecedentesAcademicos()->create([...$base, 'periodo_cursado' => '2025-2026']);
        $known = $student->antecedentesAcademicos()->create([...$base, 'periodo_cursado' => 'Séptimo ciclo / semestre']);
        $numeric = $student->antecedentesAcademicos()->create([...$base, 'periodo_cursado' => '4']);
        $this->assertNull($historic->fresh()->ciclo_academico);
        $this->assertSame('2025-2026', $historic->fresh()->periodo_cursado);
        $this->assertEquals(7, $known->fresh()->ciclo_academico);
        $this->assertEquals(4, $numeric->fresh()->ciclo_academico);
    }
}
