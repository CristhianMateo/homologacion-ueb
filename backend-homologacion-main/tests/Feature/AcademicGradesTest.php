<?php

namespace Tests\Feature;

use App\Models\AntecedenteAcademico;
use App\Models\MallaCurricular;
use App\Models\StudentRegister;
use App\Models\TramiteProceso;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Coordinator\CoordinatorWorkflowTestCase;

class AcademicGradesTest extends CoordinatorWorkflowTestCase
{
    private function gradeCase(): array
    {
        $c = $this->scenario('en_proceso');
        $record = StudentRegister::create(['tipo_identificacion' => 'pasaporte', 'cedula' => 'GRADE001', 'nombres' => 'Estudiante', 'apellidos' => 'Notas', 'carrera_id' => $c['career']->id, 'user_id' => $c['student']->id, 'ciclo_academico' => 1, 'importado_por_id' => $c['coordinator']->id]);
        $malla = MallaCurricular::create(['nombre' => 'Antigua', 'tipo' => 'institucional', 'carrera_id' => $c['career']->id, 'creador_id' => $c['coordinator']->id, 'activa' => true]);
        $first = $malla->asignaturas()->create(['codigo_asignatura' => 'A1', 'nombre_asignatura' => 'Primera', 'numero_creditos' => 2, 'nivel_ciclo' => '1']);
        $second = $malla->asignaturas()->create(['codigo_asignatura' => 'A2', 'nombre_asignatura' => 'Segunda', 'numero_creditos' => 2, 'nivel_ciclo' => '1']);
        $other = $malla->asignaturas()->create(['codigo_asignatura' => 'A3', 'nombre_asignatura' => 'Otro ciclo', 'numero_creditos' => 4, 'nivel_ciclo' => '2']);
        $body = ['malla_id' => $malla->id, 'ciclo' => 1, 'version' => 0, 'completar' => true, 'notas' => [$first->id => 8.5, $second->id => 9]];
        $url = '/api/v1/coordinator/academic-grades/'.$record->id;
        $list = '/api/v1/coordinator/academic-grades?carrera_id='.$c['career']->id.'&ciclo=1&malla_id='.$malla->id;

        return [...$c, ...compact('record', 'malla', 'first', 'second', 'other', 'body', 'url', 'list')];
    }

    public function test_completed_students_leave_pending_list_and_corrections_are_versioned(): void
    {
        $c = $this->gradeCase();
        $this->getJson($c['list'])->assertOk()->assertJsonCount(1, 'data');
        $this->getJson($c['url'].'?malla_id='.$c['malla']->id.'&ciclo=1')->assertOk()->assertJsonCount(2, 'data.asignaturas');
        $this->putJson($c['url'], $c['body'])->assertOk()->assertJsonPath('data.version', 1);
        $this->getJson($c['list'])->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($c['list'].'&estado=completados')->assertOk()->assertJsonCount(1, 'data');
        $this->putJson($c['url'], $c['body'])->assertConflict();
        $this->putJson($c['url'], [...$c['body'], 'version' => 1])->assertUnprocessable();
        $this->putJson($c['url'], [...$c['body'], 'version' => 1, 'motivo' => 'Corrección certificada'])->assertOk()->assertJsonPath('data.version', 2);
        $this->assertSame(2, DB::table('academic_grade_revisions')->count());
    }

    public function test_grades_enforce_cycle_scope_valid_values_and_authorization(): void
    {
        $c = $this->gradeCase();
        $this->putJson($c['url'], [...$c['body'], 'notas' => [$c['first']->id => 8]])->assertUnprocessable();
        $this->putJson($c['url'], [...$c['body'], 'notas' => [$c['other']->id => 8]])->assertUnprocessable();
        $this->putJson($c['url'], [...$c['body'], 'notas' => [$c['first']->id => 10.01]])->assertUnprocessable();
        $this->putJson($c['url'], [...$c['body'], 'completar' => false, 'notas' => [$c['first']->id => 0]])->assertOk();
        $this->getJson($c['list'])->assertOk()->assertJsonCount(1, 'data');
        $this->asUser($c['otherCoordinator']);
        $this->putJson($c['url'], $c['body'])->assertNotFound();
        $this->getJson($c['list'])->assertNotFound();
        $this->asUser($c['student']);
        $this->putJson($c['url'], $c['body'])->assertForbidden();
    }

    public function test_personal_old_curricula_are_listed_only_for_their_student_and_authorized_career(): void
    {
        $c = $this->gradeCase();
        $personal = MallaCurricular::create(['nombre' => 'Malla individual antigua', 'tipo' => 'origen', 'estudiante_id' => $c['student']->id, 'creador_id' => $c['coordinator']->id, 'activa' => true]);
        $source = $personal->asignaturas()->create(['codigo_asignatura' => 'P1', 'nombre_asignatura' => 'Materia individual', 'numero_creditos' => 4, 'nivel_ciclo' => '1']);
        $this->getJson('/api/v1/coordinator/academic-grades/curricula?carrera_id='.$c['career']->id)->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/coordinator/academic-grades?carrera_id='.$c['career']->id.'&ciclo=1&malla_id='.$personal->id)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $c['record']->id);
        $this->putJson($c['url'], [...$c['body'], 'malla_id' => $personal->id, 'notas' => [$source->id => 9]])->assertOk();
        $personal->update(['estudiante_id' => $c['otherStudent']->id]);
        $this->getJson('/api/v1/coordinator/academic-grades/curricula?carrera_id='.$c['career']->id)->assertOk()->assertJsonCount(1, 'data');
        $this->getJson($c['url'].'?ciclo=1&malla_id='.$personal->id)->assertNotFound();
    }

    public function test_recognition_uses_registered_grades_and_updates_only_editable_comparisons(): void
    {
        $c = $this->gradeCase();
        $process = TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'reconocimiento'))->firstOrFail();
        $c['student']->antecedentesAcademicos()->create(['procedencia' => 'interna', 'universidad_origen' => AntecedenteAcademico::UEB_NAME, 'carrera_origen' => $c['career']->nombre, 'carrera_origen_id' => $c['career']->id, 'tipo_institucion' => 'publica', 'periodo_cursado' => '1']);
        $c['solicitud']->update(['tramite_proceso_id' => $process->id, 'circuito_electronico' => true, 'procedencia_origen' => 'interna', 'carrera_origen' => $c['career']->nombre]);
        $destination = MallaCurricular::create(['nombre' => 'Nueva', 'tipo' => 'institucional', 'carrera_id' => $c['career']->id, 'creador_id' => $c['coordinator']->id, 'activa' => true]);
        $target = $destination->asignaturas()->create(['codigo_asignatura' => 'D1', 'nombre_asignatura' => 'Destino', 'numero_creditos' => 4, 'nivel_ciclo' => '1']);
        $url = '/api/v1/coordinator/solicitudes/'.$c['solicitud']->id.'/comparisons';
        $body = ['asignaturas_origen_ids' => [$c['first']->id, $c['second']->id], 'asignatura_destino_id' => $target->id, 'calificaciones_origen' => [$c['first']->id => 1, $c['second']->id => 1]];
        $this->postJson($url, ['asignaturas_origen_ids' => $body['asignaturas_origen_ids'], 'asignatura_destino_id' => $target->id])->assertUnprocessable()->assertJsonValidationErrors('calificaciones_origen');
        $this->putJson($c['url'], $c['body'])->assertOk();
        $id = $this->postJson($url, $body)->assertCreated()->assertJsonPath('data.calificacion_destino', '8.75')->assertJsonPath('data.porcentaje_coincidencia', null)->json('data.id');
        $this->postJson($url, $body)->assertConflict();
        $this->putJson('/api/v1/coordinator/comparisons/'.$id, $body)->assertOk()->assertJsonPath('data.porcentaje_coincidencia', null);
        $this->assertSame(4, $c['solicitud']->fresh()->resultado->total_creditos_reconocidos);
        $changed = [...$c['body'], 'version' => 1, 'motivo' => 'Acta corregida', 'notas' => [$c['first']->id => 10, $c['second']->id => 9]];
        $this->putJson($c['url'], $changed)->assertOk();
        $this->assertDatabaseHas('comparaciones_asignatura', ['id' => $id, 'calificacion_destino' => 9.5]);
        $this->setState($c['solicitud'], 'revisado', $c['coordinator']);
        $this->putJson($c['url'], [...$changed, 'version' => 2, 'notas' => [$c['first']->id => 8, $c['second']->id => 8]])->assertOk();
        $this->assertDatabaseHas('comparaciones_asignatura', ['id' => $id, 'calificacion_destino' => 9.5]);
    }

    public function test_recognition_accepts_manual_grade_only_when_the_subject_has_no_registered_grade(): void
    {
        $c = $this->gradeCase();
        $process = TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'reconocimiento'))->firstOrFail();
        $c['student']->antecedentesAcademicos()->create(['procedencia' => 'interna', 'universidad_origen' => AntecedenteAcademico::UEB_NAME, 'carrera_origen' => $c['career']->nombre, 'carrera_origen_id' => $c['career']->id, 'tipo_institucion' => 'publica', 'periodo_cursado' => '2024']);
        $c['solicitud']->update(['tramite_proceso_id' => $process->id, 'circuito_electronico' => true, 'procedencia_origen' => 'interna', 'carrera_origen' => $c['career']->nombre]);
        $destination = MallaCurricular::create(['nombre' => 'Nueva', 'tipo' => 'institucional', 'carrera_id' => $c['career']->id, 'creador_id' => $c['coordinator']->id, 'activa' => true]);
        $target = $destination->asignaturas()->create(['codigo_asignatura' => 'D1', 'nombre_asignatura' => 'Destino', 'numero_creditos' => 4, 'nivel_ciclo' => '1']);
        $url = '/api/v1/coordinator/solicitudes/'.$c['solicitud']->id.'/comparisons';

        $this->postJson($url, ['asignaturas_origen_ids' => [$c['first']->id, $c['second']->id], 'asignatura_destino_id' => $target->id, 'calificaciones_origen' => [$c['first']->id => 8.33, $c['second']->id => 9]])
            ->assertCreated()->assertJsonPath('data.calificacion_destino', '8.67');
    }
}
