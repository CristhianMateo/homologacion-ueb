<?php

namespace Tests\Feature;

use App\Models\AntecedenteAcademico;
use App\Models\ComparacionAsignatura;
use App\Models\MallaCurricular;
use App\Models\Solicitud;
use App\Models\TramiteProceso;
use Tests\Feature\Coordinator\CoordinatorWorkflowTestCase;

class ManualAcademicAnalysisTest extends CoordinatorWorkflowTestCase
{
    public function test_individual_origin_grades_copy_or_average_into_one_destination(): void
    {
        $context = $this->scenario('en_proceso');
        [, $destination, $first, $second, $target] = $this->pair($context);
        $url = '/api/v1/coordinator/solicitudes/'.$context['solicitud']->id.'/comparisons';
        $base = ['asignatura_destino_id' => $target->id, 'porcentaje_coincidencia' => 90];

        $firstResponse = $this->postJson($url, [...$base, 'asignaturas_origen_ids' => [$first->id], 'calificaciones_origen' => [$first->id => 8.25]])
            ->assertCreated()->assertJsonPath('data.calificacion_destino', '8.25');
        $this->assertSame(8.25, $firstResponse->json('data.calificaciones_origen')[$first->id] ?? null);

        $otherTarget = $destination->asignaturas()->create(['codigo_asignatura' => 'DES-2', 'nombre_asignatura' => 'Otra materia', 'numero_creditos' => 4, 'nivel_ciclo' => 'segundo']);
        $this->postJson($url, ['asignaturas_origen_ids' => [$second->id], 'asignatura_destino_id' => $otherTarget->id, 'porcentaje_coincidencia' => 90, 'calificaciones_origen' => []])
            ->assertUnprocessable()->assertJsonValidationErrors('calificaciones_origen');
        $this->postJson($url, ['asignaturas_origen_ids' => [$second->id], 'asignatura_destino_id' => $otherTarget->id, 'porcentaje_coincidencia' => 90, 'calificaciones_origen' => [$first->id => 8]])
            ->assertUnprocessable()->assertJsonValidationErrors('calificaciones_origen');

        $id = $context['solicitud']->comparacionesAsignaturas()->firstOrFail()->id;
        $body = [...$base, 'asignaturas_origen_ids' => [$first->id, $second->id], 'calificaciones_origen' => [$first->id => 8.25, $second->id => 9.5]];
        $this->putJson('/api/v1/coordinator/comparisons/'.$id, $body)
            ->assertOk()->assertJsonPath('data.calificacion_origen', '8.88')->assertJsonPath('data.calificacion_destino', '8.88')
            ->assertJsonPath('data.calificaciones_origen.'.$second->id, 9.5);
        $this->getJson($url)->assertOk()->assertJsonPath('data.0.calificaciones_origen.'.$first->id, 8.25);
        $this->assertEquals(8.88, $context['solicitud']->fresh()->resultado->criterios_aplicados['asignaturas'][0]['calificacion_destino']);
    }

    public function test_only_homologation_uses_similarity_thresholds(): void
    {
        $this->scenario();
        foreach (['homologacion', 'reconocimiento'] as $procedure) {
            $process = TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', $procedure))->firstOrFail();
            $request = new Solicitud(['tramite_proceso_id' => $process->id]);
            $this->assertSame(80.0, $request->minimumSimilarity());
            foreach ([80, 82.5, 85, 90, 95, 100] as $percentage) {
                $this->assertTrue($request->acceptsSimilarity($percentage));
            }
            foreach ([75, 79.99, 100.01] as $percentage) {
                $this->assertSame($procedure === 'reconocimiento', $request->acceptsSimilarity($percentage));
            }
        }
    }

    public function test_recognition_copies_origin_grade_to_destination_when_created_updated_or_cleared(): void
    {
        $c = $this->scenario('en_proceso');
        $process = TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'reconocimiento'))->firstOrFail();
        $c['solicitud']->update(['tramite_proceso_id' => $process->id]);
        [, , $first, $second, $target] = $this->pair($c);
        $url = '/api/v1/coordinator/solicitudes/'.$c['solicitud']->id.'/comparisons';
        $body = ['asignaturas_origen_ids' => [$first->id, $second->id], 'asignatura_destino_id' => $target->id, 'porcentaje_coincidencia' => 90];
        $this->postJson($url, [...$body, 'calificacion_origen' => 10.01])->assertUnprocessable()->assertJsonValidationErrors('calificacion_origen');
        $id = $this->postJson($url, [...$body, 'calificacion_origen' => 0, 'calificacion_destino' => 9])->assertCreated()->assertJsonPath('data.calificacion_origen', '0.00')->assertJsonPath('data.calificacion_destino', '0.00')->json('data.id');
        $this->putJson('/api/v1/coordinator/comparisons/'.$id, [...$body, 'calificacion_origen' => 8.75])->assertOk()->assertJsonPath('data.calificacion_origen', '8.75')->assertJsonPath('data.calificacion_destino', '8.75');
        $comparison = $c['solicitud']->fresh()->resultado->criterios_aplicados['asignaturas'][0];
        $this->assertEquals(8.75, $comparison['calificacion_origen']);
        $this->assertEquals(8.75, $comparison['calificacion_destino']);
        $this->putJson('/api/v1/coordinator/comparisons/'.$id, [...$body, 'calificacion_origen' => null])->assertOk()->assertJsonPath('data.calificacion_origen', null)->assertJsonPath('data.calificacion_destino', null);
    }

    public function test_internal_origin_uses_preloaded_curricula_for_the_recorded_career(): void
    {
        $c = $this->scenario();
        $c['solicitud']->update(['procedencia_origen' => 'interna', 'carrera_origen' => $c['otherCareer']->nombre]);
        $this->patchJson('/api/v1/coordinator/documents/'.$c['solicitud']->documentos()->first()->id.'/review', ['estado' => 'aprobado'])->assertOk();
        [, $destination, , , $target] = $this->pair($c);
        $origin = MallaCurricular::query()->create(['nombre' => 'Plan anterior', 'tipo' => 'institucional', 'carrera_id' => $c['otherCareer']->id, 'creador_id' => $c['otherCoordinator']->id, 'activa' => true]);
        $subject = $origin->asignaturas()->create(['codigo_asignatura' => 'ORI-X', 'nombre_asignatura' => 'Materia de origen', 'numero_creditos' => 4, 'nivel_ciclo' => 'primero']);
        $url = '/api/v1/coordinator/solicitudes/'.$c['solicitud']->id;
        $this->getJson($url.'/origin-curricula')->assertOk()->assertJsonFragment(['id' => $origin->id, 'nombre' => 'Plan anterior']);
        $this->postJson($url.'/comparisons', ['asignaturas_origen_ids' => [$target->id], 'asignatura_destino_id' => $subject->id, 'porcentaje_coincidencia' => 90])->assertUnprocessable();
        $this->postJson($url.'/comparisons', ['asignaturas_origen_ids' => [$subject->id], 'asignatura_destino_id' => $target->id, 'porcentaje_coincidencia' => 90])->assertCreated();
        $this->postJson($url.'/compare-curricula', ['malla_origen_id' => $origin->id, 'malla_destino_id' => $destination->id])->assertCreated()->assertJsonPath('data.total_creditos_reconocidos', 4);
        $this->asUser($c['otherCoordinator']);
        $this->getJson($url.'/origin-curricula')->assertNotFound();
    }

    public function test_homologation_accepts_exactly_80_and_rejects_lower_on_create_and_update(): void
    {
        $c = $this->scenario('en_proceso');
        $process = TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'homologacion'))->firstOrFail();
        $c['solicitud']->update(['tramite_proceso_id' => $process->id]);
        [, , $first, $second, $target] = $this->pair($c);
        $body = ['asignaturas_origen_ids' => [$first->id, $second->id], 'asignatura_destino_id' => $target->id];
        $url = '/api/v1/coordinator/solicitudes/'.$c['solicitud']->id.'/comparisons';
        $this->postJson($url, $body)->assertUnprocessable()->assertJsonValidationErrors('porcentaje_coincidencia');
        $this->postJson($url, [...$body, 'porcentaje_coincidencia' => 79.99])->assertUnprocessable();
        $id = $this->postJson($url, [...$body, 'porcentaje_coincidencia' => 80])->assertCreated()->json('data.id');
        $this->assertSame(4, $c['solicitud']->fresh()->resultado->total_creditos_reconocidos);
        $this->putJson('/api/v1/coordinator/comparisons/'.$id, [...$body, 'porcentaje_coincidencia' => 79.99])->assertUnprocessable();
        $this->assertDatabaseHas('comparaciones_asignatura', ['id' => $id, 'porcentaje_coincidencia' => 80]);
    }

    public function test_legacy_low_similarity_cannot_be_used_to_finalize_the_analysis(): void
    {
        $c = $this->scenario();
        $c['solicitud']->update(['tramite_proceso_id' => TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'homologacion'))->firstOrFail()->id]);
        $document = $c['solicitud']->documentos()->firstOrFail();
        $this->patchJson('/api/v1/coordinator/documents/'.$document->id.'/review', ['estado' => 'aprobado'])->assertOk();
        [$origin, $destination, $first, $second, $target] = $this->pair($c);
        $id = $this->postJson('/api/v1/coordinator/solicitudes/'.$c['solicitud']->id.'/comparisons', [
            'asignaturas_origen_ids' => [$first->id, $second->id], 'asignatura_destino_id' => $target->id, 'porcentaje_coincidencia' => 90,
        ])->assertCreated()->json('data.id');
        ComparacionAsignatura::findOrFail($id)->update(['porcentaje_coincidencia' => 75]);
        $this->postJson('/api/v1/coordinator/solicitudes/'.$c['solicitud']->id.'/compare-curricula', [
            'malla_origen_id' => $origin->id, 'malla_destino_id' => $destination->id,
        ])->assertUnprocessable();
        $this->assertSame('en_proceso', $c['solicitud']->fresh()->ultimoHistorialEstado->estadoSolicitud->nombre);
    }

    public function test_similarity_minimum_is_80_inclusive_on_create_and_update(): void
    {
        $c = $this->scenario('en_proceso');
        $c['solicitud']->update(['tramite_proceso_id' => TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'homologacion'))->firstOrFail()->id]);
        [, , $first, $second, $target] = $this->pair($c);
        $url = '/api/v1/coordinator/solicitudes/'.$c['solicitud']->id.'/comparisons';
        $body = ['asignaturas_origen_ids' => [$first->id, $second->id], 'asignatura_destino_id' => $target->id];
        foreach ([0, 75, 79.99, 100.01] as $similarity) {
            $this->postJson($url, [...$body, 'porcentaje_coincidencia' => $similarity])->assertUnprocessable()->assertJsonValidationErrors('porcentaje_coincidencia');
        }
        $id = $this->postJson($url, [...$body, 'porcentaje_coincidencia' => 80])->assertCreated()->json('data.id');
        $this->assertSame(4, $c['solicitud']->fresh()->resultado->total_creditos_reconocidos);
        $this->putJson('/api/v1/coordinator/comparisons/'.$id, [...$body, 'porcentaje_coincidencia' => 75])->assertUnprocessable()->assertJsonValidationErrors('porcentaje_coincidencia');
        $this->assertDatabaseHas('comparaciones_asignatura', ['id' => $id, 'porcentaje_coincidencia' => 80]);
    }

    public function test_grouped_origins_sum_credits_and_recognize_destination_once(): void
    {
        $c = $this->scenario();
        $this->patchJson('/api/v1/coordinator/documents/'.$c['solicitud']->documentos()->first()->id.'/review', ['estado' => 'aprobado'])->assertOk();
        [$origin, $destination, $first, $second, $target] = $this->pair($c);
        $url = '/api/v1/coordinator/solicitudes/'.$c['solicitud']->id;
        $id = $this->postJson($url.'/comparisons', ['asignaturas_origen_ids' => [$first->id, $second->id], 'asignatura_destino_id' => $target->id, 'porcentaje_coincidencia' => 90, 'observacion' => 'Dos materias cubren los contenidos.'])
            ->assertCreated()->assertJsonCount(2, 'data.asignaturas_origen')->assertJsonPath('data.creditos_origen_total', 4)->json('data.id');
        $this->assertDatabaseHas('comparacion_asignatura_origen', ['comparacion_id' => $id, 'asignatura_id' => $second->id]);
        $this->assertSame(4, $c['solicitud']->fresh()->resultado->total_creditos_reconocidos);
        $this->assertSame('en_proceso', $c['solicitud']->fresh()->ultimoHistorialEstado->estadoSolicitud->nombre);
        $this->postJson($url.'/comparisons', ['asignaturas_origen_ids' => [$second->id], 'asignatura_destino_id' => $target->id, 'porcentaje_coincidencia' => 90])->assertStatus(409);
        $otherTarget = $destination->asignaturas()->create(['codigo_asignatura' => 'DES-2', 'nombre_asignatura' => 'Otra materia', 'numero_creditos' => 2, 'nivel_ciclo' => 'segundo']);
        $this->postJson($url.'/comparisons', ['asignaturas_origen_ids' => [$second->id], 'asignatura_destino_id' => $otherTarget->id, 'porcentaje_coincidencia' => 90])->assertStatus(409);
        $this->postJson($url.'/compare-curricula', ['malla_origen_id' => $origin->id, 'malla_destino_id' => $destination->id])->assertCreated()->assertJsonPath('data.total_creditos_reconocidos', 4)->assertJsonPath('data.criterios_aplicados.asignaturas.0.creditos_origen', 4);
        $this->putJson('/api/v1/coordinator/comparisons/'.$id, ['asignaturas_origen_ids' => [$first->id], 'asignatura_destino_id' => $target->id, 'porcentaje_coincidencia' => 90])->assertStatus(409);
    }

    public function test_insufficient_credits_are_not_recognized_and_editing_recalculates(): void
    {
        $c = $this->scenario('en_proceso');
        [, , $first, $second, $target] = $this->pair($c);
        $url = '/api/v1/coordinator/solicitudes/'.$c['solicitud']->id.'/comparisons';
        $id = $this->postJson($url, ['asignaturas_origen_ids' => [$first->id], 'asignatura_destino_id' => $target->id, 'porcentaje_coincidencia' => 100])->assertCreated()->json('data.id');
        $this->assertSame(0, $c['solicitud']->fresh()->resultado->total_creditos_reconocidos);
        $this->putJson('/api/v1/coordinator/comparisons/'.$id, ['asignaturas_origen_ids' => [$first->id, $second->id], 'asignatura_destino_id' => $target->id, 'porcentaje_coincidencia' => 100])->assertOk()->assertJsonPath('data.creditos_origen_total', 4);
        $this->assertSame(4, $c['solicitud']->fresh()->resultado->total_creditos_reconocidos);
        $this->deleteJson('/api/v1/coordinator/comparisons/'.$id)->assertOk();
        $this->assertSame(0, $c['solicitud']->fresh()->resultado->total_creditos_reconocidos);
        $this->assertDatabaseMissing('comparacion_asignatura_origen', ['comparacion_id' => $id]);
    }

    public function test_group_rejects_repeated_foreign_inactive_and_mixed_curriculum_sources(): void
    {
        $c = $this->scenario('en_proceso');
        [$origin, , $first, $second, $target] = $this->pair($c);
        $url = '/api/v1/coordinator/solicitudes/'.$c['solicitud']->id.'/comparisons';
        $base = ['asignatura_destino_id' => $target->id, 'porcentaje_coincidencia' => 90];
        $this->postJson($url, [...$base, 'asignaturas_origen_ids' => [$first->id, $first->id]])->assertUnprocessable()->assertJsonValidationErrors('asignaturas_origen_ids.0');
        $other = MallaCurricular::query()->create(['nombre' => 'Otra malla', 'tipo' => 'origen', 'estudiante_id' => $c['student']->id, 'creador_id' => $c['coordinator']->id]);
        $foreignSubject = $other->asignaturas()->create(['codigo_asignatura' => 'MIX', 'nombre_asignatura' => 'Materia', 'numero_creditos' => 2, 'nivel_ciclo' => 'primero']);
        $this->postJson($url, [...$base, 'asignaturas_origen_ids' => [$first->id, $foreignSubject->id]])->assertUnprocessable();
        $other->update(['estudiante_id' => $c['otherStudent']->id]);
        $this->postJson($url, [...$base, 'asignaturas_origen_ids' => [$foreignSubject->id]])->assertUnprocessable();
        $origin->update(['activa' => false]);
        $this->postJson($url, [...$base, 'asignaturas_origen_ids' => [$first->id, $second->id]])->assertUnprocessable();
        $this->assertSame(0, $c['solicitud']->comparacionesAsignaturas()->count());
        $this->asUser($c['student']);
        $this->postJson($url, [...$base, 'asignaturas_origen_ids' => [$first->id]])->assertForbidden();
    }

    public function test_repeated_process_preserves_previous_request_and_origin_snapshot(): void
    {
        $c = $this->scenario('terminado');
        $c['student']->antecedentesAcademicos()->create(['procedencia' => 'interna', 'carrera_origen_id' => $c['career']->id, 'universidad_origen' => AntecedenteAcademico::UEB_NAME, 'carrera_origen' => 'Software', 'tipo_institucion' => 'publica', 'periodo_cursado' => 'Primer ciclo / semestre']);
        $url = '/api/v1/coordinator/students/'.$c['student']->id.'/solicitudes';
        $body = ['carrera_id' => $c['career']->id, 'tramite_proceso_id' => $c['solicitud']->tramite_proceso_id];
        $id = $this->postJson($url, $body)->assertCreated()->json('data.id');
        $this->assertSame(2, $c['student']->solicitudesComoEstudiante()->count());
        $this->getJson('/api/v1/coordinator/solicitudes/'.$id)->assertOk()->assertJsonPath('data.estudiante.procesos_anteriores', 1)->assertJsonPath('data.carrera_origen', 'Software');
        $c['student']->antecedentesAcademicos()->first()->update(['carrera_origen' => 'Otra carrera']);
        $this->assertSame('Software', Solicitud::findOrFail($id)->carrera_origen);
        $this->postJson($url, $body)->assertStatus(409);
        $this->asUser($c['otherCoordinator']);
        $this->postJson($url, $body)->assertUnprocessable()->assertJsonValidationErrors('carrera_id');
    }

    public function test_student_filter_uses_latest_provenance_without_email_assumptions(): void
    {
        $c = $this->scenario();
        $c['student']->antecedentesAcademicos()->create(['procedencia' => 'externa', 'universidad_origen' => 'Otra U', 'carrera_origen' => 'Software', 'tipo_institucion' => 'publica', 'periodo_cursado' => 'Primer ciclo / semestre']);
        $this->getJson('/api/v1/coordinator/students?procedencia=interna')->assertOk()->assertJsonCount(0, 'data');
        $c['student']->antecedentesAcademicos()->create(['procedencia' => 'interna', 'universidad_origen' => 'Universidad Estatal de Bolívar', 'carrera_origen' => 'Software', 'tipo_institucion' => 'publica', 'periodo_cursado' => 'Primer ciclo / semestre']);
        $this->getJson('/api/v1/coordinator/students?procedencia=interna')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $c['student']->id)->assertJsonPath('data.0.procesos_registrados', 1);
        $this->getJson('/api/v1/coordinator/students?procedencia=externa')->assertOk()->assertJsonCount(0, 'data');
    }

    private function pair(array $c): array
    {
        $origin = MallaCurricular::query()->create(['nombre' => 'Software 2020', 'tipo' => 'origen', 'carrera_id' => $c['career']->id, 'estudiante_id' => $c['student']->id, 'creador_id' => $c['coordinator']->id]);
        $destination = MallaCurricular::query()->create(['nombre' => 'Software 2026', 'tipo' => 'institucional', 'carrera_id' => $c['career']->id, 'creador_id' => $c['coordinator']->id]);
        $first = $origin->asignaturas()->create(['codigo_asignatura' => 'ORI-1', 'nombre_asignatura' => 'Bases I', 'numero_creditos' => 2, 'nivel_ciclo' => 'primero']);
        $second = $origin->asignaturas()->create(['codigo_asignatura' => 'ORI-2', 'nombre_asignatura' => 'Bases II', 'numero_creditos' => 2, 'nivel_ciclo' => 'segundo']);
        $target = $destination->asignaturas()->create(['codigo_asignatura' => 'DES-1', 'nombre_asignatura' => 'Fundamentos', 'numero_creditos' => 4, 'nivel_ciclo' => 'primero']);

        return [$origin, $destination, $first, $second, $target];
    }
}
