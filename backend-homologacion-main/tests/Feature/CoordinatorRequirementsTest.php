<?php

namespace Tests\Feature;

use App\Models\DocumentoRequeridoProceso;
use App\Models\Facultad;
use App\Models\TramiteProceso;
use App\Models\User;
use App\Services\StudentSolicitudService;
use Tests\Feature\Coordinator\CoordinatorWorkflowTestCase;

class CoordinatorRequirementsTest extends CoordinatorWorkflowTestCase
{
    public function test_coordinator_can_consult_homologation_but_cannot_configure_any_procedure(): void
    {
        $context = $this->scenario();
        foreach (TramiteProceso::all() as $process) {
            $this->postJson('/api/v1/coordinator/requirements', $this->payload($context, ['tramite_proceso_id' => $process->id]))->assertForbidden();
        }
        $this->getJson('/api/v1/coordinator/requirements')->assertOk()->assertJsonMissing(['tipo_tramite' => 'reconocimiento']);
    }

    public function test_other_careers_and_global_requirements_cannot_be_modified(): void
    {
        $context = $this->scenario();
        $other = DocumentoRequeridoProceso::query()->create([
            'nombre_documento' => 'Documento ajeno', 'carrera_id' => $context['otherCareer']->id,
            'tramite_proceso_id' => TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'homologacion'))->firstOrFail()->id,
        ]);
        $global = DocumentoRequeridoProceso::query()->create([
            'nombre_documento' => 'Documento institucional', 'tramite_proceso_id' => TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'homologacion'))->firstOrFail()->id,
        ]);
        $this->postJson('/api/v1/coordinator/requirements', $this->payload($context, ['carrera_id' => $context['otherCareer']->id]))->assertForbidden();
        foreach ([$other, $global] as $record) {
            $this->putJson('/api/v1/coordinator/requirements/'.$record->id, $this->payload($context))->assertForbidden();
            $this->deleteJson('/api/v1/coordinator/requirements/'.$record->id)->assertForbidden();
            $this->assertModelExists($record);
        }
        $response = $this->getJson('/api/v1/coordinator/requirements')->assertOk();
        $this->assertNotContains($other->id, array_column($response->json('data.requisitos'), 'id'));
        $this->assertContains($global->id, array_column($response->json('data.generales'), 'id'));
    }

    public function test_repeated_names_and_invalid_fields_are_rejected(): void
    {
        $context = $this->scenario();
        $this->admin();
        $payload = $this->payload($context);
        $id = $this->postJson('/api/v1/admin/catalogs/requisitos', $payload)->assertCreated()->json('data.id');
        $this->postJson('/api/v1/admin/catalogs/requisitos', [...$payload, 'nombre' => '  CERTIFICADO DE PRUEBA  '])
            ->assertUnprocessable()->assertJsonValidationErrors('nombre');
        $this->putJson('/api/v1/admin/catalogs/requisitos/'.$id, [...$payload, 'descripcion' => 'Indicaciones actualizadas'])
            ->assertOk()->assertJsonPath('data.descripcion', 'Indicaciones actualizadas');
        DocumentoRequeridoProceso::query()->create([
            'nombre_documento' => 'Documento general repetido', 'tramite_proceso_id' => $payload['tramite_proceso_id'],
        ]);
        $this->postJson('/api/v1/admin/catalogs/requisitos', [...$payload, 'nombre' => 'Documento general repetido'])
            ->assertCreated();
        $this->postJson('/api/v1/admin/catalogs/requisitos', [...$payload, 'nombre' => '', 'carrera_id' => null,
            'tramite_proceso_id' => 999999, 'descripcion' => str_repeat('x', 2001), 'obligatorio' => 'incorrecto',
        ])->assertUnprocessable()->assertJsonValidationErrors(['nombre', 'carrera_id', 'tramite_proceso_id', 'descripcion', 'obligatorio']);
    }

    public function test_unused_requirement_can_be_deleted(): void
    {
        $context = $this->scenario();
        $this->admin();
        $id = $this->postJson('/api/v1/admin/catalogs/requisitos', $this->payload($context))->assertCreated()->json('data.id');
        $this->deleteJson('/api/v1/admin/catalogs/requisitos/'.$id)->assertOk();
        $this->assertDatabaseMissing('documentos_requeridos_proceso', ['id' => $id]);
    }

    public function test_student_preview_and_new_request_use_requirements_while_old_checklist_is_preserved(): void
    {
        $context = $this->scenario();
        $this->admin();
        $payload = $this->payload($context);
        $faculty = Facultad::create(['nombre' => 'Facultad para checklist', 'activa' => true]);
        $context['career']->update(['facultad_id' => $faculty->id]);
        $secretary = User::factory()->create();
        $secretary->assignRole('secretaria');
        $secretary->carrerasSecretaria()->attach($context['career']);
        $payload['tramite_proceso_id'] = TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'homologacion'))->whereHas('tipoProceso', fn ($q) => $q->where('nombre', 'otra_universidad'))->value('id');
        $id = $this->postJson('/api/v1/admin/catalogs/requisitos', $payload)->assertCreated()->json('data.id');
        $other = DocumentoRequeridoProceso::query()->create([
            'carrera_id' => $context['otherCareer']->id, 'tramite_proceso_id' => $payload['tramite_proceso_id'], 'nombre_documento' => 'No mostrar',
        ]);
        $student = $this->student($context);
        $this->asUser($student);
        $catalog = $this->getJson('/api/v1/student/catalogo')->assertOk()->assertJsonPath('data.procedencia_configurada', true)
            ->assertJsonPath('data.procedencia_estudios', 'Universidad de Cuenca');
        $this->assertContains($id, array_column($catalog->json('data.requisitos'), 'id'));
        $this->assertNotContains($other->id, array_column($catalog->json('data.requisitos'), 'id'));
        $requestId = app(StudentSolicitudService::class)->create($student, [
            'coordinador_carrera_id' => $context['assignment']->id, 'tramite_proceso_id' => $payload['tramite_proceso_id'],
        ], $secretary)->id;
        $this->getJson('/api/v1/student/solicitudes/'.$requestId)->assertOk()->assertJsonPath('data.procedencia_estudios', 'Universidad de Cuenca')
            ->assertJsonPath('data.puede_editar_procedencia', false);
        $this->patchJson('/api/v1/student/solicitudes/'.$requestId, ['procedencia_estudios' => 'Otra institución'])
            ->assertForbidden();
        $this->assertDatabaseHas('solicitudes', ['id' => $requestId, 'procedencia_estudios' => 'Universidad de Cuenca']);
        $this->admin();
        $this->putJson('/api/v1/admin/catalogs/requisitos/'.$id, [...$payload, 'nombre' => 'Nuevo nombre', 'descripcion' => 'Nueva indicación', 'obligatorio' => false, 'activa' => false])->assertOk();
        $this->assertDatabaseHas('solicitud_documentos', [
            'solicitud_id' => $requestId, 'documento_requerido_proceso_id' => $id,
            'requisito_nombre' => 'Certificado de prueba', 'requisito_descripcion' => 'Presentar copia certificada.', 'obligatorio' => true,
        ]);
        $this->deleteJson('/api/v1/admin/catalogs/requisitos/'.$id)->assertStatus(409);
        $this->assertDatabaseHas('documentos_requeridos_proceso', ['id' => $id, 'activo' => false]);
        $this->asUser($student);
        $catalog = $this->getJson('/api/v1/student/catalogo')->assertOk();
        $this->assertNotContains($id, array_column($catalog->json('data.requisitos'), 'id'));
    }

    public function test_used_requirements_cannot_be_moved_to_another_procedure(): void
    {
        $context = $this->scenario();
        $this->admin();
        $requirement = $context['solicitud']->documentos()->firstOrFail()->documentoRequerido;
        $requirement->update(['tramite_proceso_id' => $this->payload($context)['tramite_proceso_id']]);
        $other = TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'homologacion'))->whereKeyNot($requirement->tramite_proceso_id)->firstOrFail();
        $this->putJson('/api/v1/admin/catalogs/requisitos/'.$requirement->id, $this->payload($context, ['tramite_proceso_id' => $other->id]))
            ->assertStatus(409);
        $this->assertDatabaseHas('documentos_requeridos_proceso', ['id' => $requirement->id, 'tramite_proceso_id' => $requirement->tramite_proceso_id]);
    }

    public function test_requirement_routes_require_authentication_and_coordinator_role(): void
    {
        $this->getJson('/api/v1/coordinator/requirements')->assertUnauthorized();
        $context = $this->scenario();
        foreach (['administrador', 'estudiante'] as $role) {
            $user = User::factory()->create();
            $user->assignRole($role);
            $this->asUser($user);
            $this->getJson('/api/v1/coordinator/requirements')->assertForbidden();
            $this->postJson('/api/v1/coordinator/requirements', $this->payload($context))->assertForbidden();
        }
    }

    public function test_admin_assigns_independent_requirements_and_coordinator_only_consults(): void
    {
        $context = $this->scenario();
        $admin = User::factory()->create();
        $admin->assignRole('administrador');
        $this->asUser($admin);
        $payload = $this->payload($context, ['nombre' => 'Requisito asignado']);
        unset($payload['carrera_id']);
        $payload['carrera_ids'] = [$context['career']->id, $context['otherCareer']->id];
        $records = $this->postJson('/api/v1/admin/catalogs/requisitos', $payload)->assertCreated()
            ->assertJsonCount(2, 'data')->assertJsonPath('data.0.origen_configuracion', 'administrador')->json('data');
        $this->asUser($context['coordinator']);
        $this->getJson('/api/v1/coordinator/requirements')->assertOk();
        $this->putJson('/api/v1/coordinator/requirements/'.$records[0]['id'], $this->payload($context, ['nombre' => 'Requisito ajustado']))->assertForbidden();
        $this->assertDatabaseHas('documentos_requeridos_proceso', ['id' => $records[0]['id'], 'nombre_documento' => 'Requisito asignado']);
        $this->assertDatabaseHas('documentos_requeridos_proceso', ['id' => $records[1]['id'], 'nombre_documento' => 'Requisito asignado']);
        $this->putJson('/api/v1/coordinator/requirements/'.$records[1]['id'], $this->payload($context))->assertForbidden();
    }

    public function test_admin_requires_careers_and_multi_assignment_is_atomic_on_duplicate(): void
    {
        $context = $this->scenario();
        $admin = User::factory()->create();
        $admin->assignRole('administrador');
        $this->asUser($admin);
        $payload = $this->payload($context);
        $this->postJson('/api/v1/admin/catalogs/requisitos', [...$payload, 'carrera_id' => null])
            ->assertUnprocessable()->assertJsonValidationErrors('carrera_id');
        $this->postJson('/api/v1/admin/catalogs/requisitos', $payload)->assertCreated();
        unset($payload['carrera_id']);
        $this->postJson('/api/v1/admin/catalogs/requisitos', [...$payload, 'carrera_ids' => [$context['otherCareer']->id, $context['career']->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('nombre');
        $this->assertDatabaseMissing('documentos_requeridos_proceso', ['carrera_id' => $context['otherCareer']->id, 'nombre_documento' => $payload['nombre']]);
    }

    private function admin(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('administrador');
        $this->asUser($admin);
    }

    /** @param array<string, mixed> $context @param array<string, mixed> $overrides @return array<string, mixed> */
    private function payload(array $context, array $overrides = []): array
    {
        return [...[
            'nombre' => 'Certificado de prueba', 'descripcion' => 'Presentar copia certificada.',
            'carrera_id' => $context['career']->id, 'tramite_proceso_id' => TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'homologacion'))->firstOrFail()->id,
            'activa' => true, 'obligatorio' => true,
        ], ...$overrides];
    }

    /** @param array<string, mixed> $context */
    private function student(array $context): User
    {
        $student = User::factory()->create();
        $student->assignRole('estudiante');
        $context['assignment']->estudiantes()->create(['estudiante_id' => $student->id]);
        $student->antecedentesAcademicos()->create([
            'procedencia' => 'externa', 'universidad_origen' => 'Universidad de Cuenca', 'carrera_origen' => 'Software',
            'tipo_institucion' => 'publica', 'periodo_cursado' => 'Primer ciclo / semestre',
        ]);

        return $student;
    }
}
