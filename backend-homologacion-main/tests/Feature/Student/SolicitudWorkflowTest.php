<?php

namespace Tests\Feature\Student;

use App\Models\AntecedenteAcademico;
use App\Models\Carrera;
use App\Models\DocumentoRequeridoProceso;
use App\Models\User;
use App\Services\StudentSolicitudService;
use Symfony\Component\HttpKernel\Exception\HttpException;

class SolicitudWorkflowTest extends StudentWorkflowTestCase
{
    public function test_recognition_snapshots_career_omits_requirements_and_ignores_privileged_fields(): void
    {
        $context = $this->scenario();
        $global = DocumentoRequeridoProceso::query()->create([
            'tramite_proceso_id' => $context['process']->id, 'nombre_documento' => 'Identidad',
        ]);
        $otherCareer = Carrera::query()->create(['nombre' => 'Otra']);
        DocumentoRequeridoProceso::query()->create([
            'tramite_proceso_id' => $context['process']->id, 'carrera_id' => $otherCareer->id, 'nombre_documento' => 'Ajeno',
        ]);

        $context['student']->antecedentesAcademicos()->create(['procedencia' => 'interna', 'carrera_origen_id' => $context['career']->id, 'carrera_origen' => $context['career']->nombre, 'universidad_origen' => AntecedenteAcademico::UEB_NAME, 'tipo_institucion' => 'publica', 'periodo_cursado' => '3']);
        $created = app(StudentSolicitudService::class)->create($context['student'], [
            ...$this->payload($context), 'estudiante_id' => $context['coordinator']->id,
            'coordinador_id' => $context['student']->id, 'carrera_id' => $otherCareer->id, 'estado' => 'listo',
        ], $context['coordinator']);
        $response = $this->getJson('/api/v1/student/solicitudes/'.$created->id)->assertOk()->assertJsonPath('data.estado_actual', 'en_proceso')
            ->assertJsonCount(0, 'data.documentos')->assertJsonPath('data.carrera.id', $context['career']->id)
            ->assertJsonMissingPath('data.documentos.0.requisito.ruta_ejemplo');

        $this->assertDatabaseHas('solicitudes', ['id' => $response->json('data.id'),
            'estudiante_id' => $context['student']->id, 'coordinador_id' => $context['coordinator']->id]);
        $this->assertDatabaseMissing('solicitud_documentos', ['solicitud_id' => $response->json('data.id'), 'documento_requerido_proceso_id' => $global->id]);
        $this->assertDatabaseCount('historial_estados_solicitud', 1);
    }

    public function test_creation_rejects_duplicate_active_requests_without_partial_records(): void
    {
        $context = $this->scenario();
        $this->draft($context);
        try {
            app(StudentSolicitudService::class)->create($context['student'], $this->payload($context), $context['coordinator']);
            $this->fail('No debe crearse una segunda solicitud activa.');
        } catch (HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }

        $this->postJson('/api/v1/student/solicitudes', $this->payload($context))
            ->assertForbidden()->assertJsonPath('success', false);

        $this->assertDatabaseCount('solicitudes', 1);
        $this->assertDatabaseCount('solicitud_documentos', 1);
    }

    public function test_student_cannot_use_another_students_assignment(): void
    {
        $context = $this->scenario();
        $other = User::factory()->create();
        $other->assignRole('Estudiante');
        $this->asUser($other);

        $this->postJson('/api/v1/student/solicitudes', $this->payload($context))->assertForbidden();

        $this->assertDatabaseCount('solicitudes', 0);
    }

    public function test_inactive_coordinator_blocks_creation_and_recognition_can_start_without_requirements(): void
    {
        $context = $this->scenario();
        $context['coordinator']->update(['cuenta_activa' => false]);
        $this->assertCoordinatorCreationConflict($context);
        $this->postJson('/api/v1/student/solicitudes', $this->payload($context))->assertForbidden();
        $context['coordinator']->update(['cuenta_activa' => true]);
        $context['requirement']->delete();
        $created = $this->draft($context);
        $this->assertSame('en_proceso', $created->ultimoHistorialEstado->estadoSolicitud->nombre);

        $this->postJson('/api/v1/student/solicitudes', $this->payload($context))->assertForbidden();

        $this->assertDatabaseCount('solicitudes', 1);
        $this->assertDatabaseCount('historial_estados_solicitud', 1);
    }

    public function test_student_creation_is_forbidden_even_with_empty_payload_or_unknown_process(): void
    {
        $context = $this->scenario();

        $this->postJson('/api/v1/student/solicitudes', [])->assertForbidden();
        $this->postJson('/api/v1/student/solicitudes', [...$this->payload($context), 'tramite_proceso_id' => 999999])
            ->assertForbidden();

        $this->assertDatabaseCount('solicitudes', 0);
    }

    public function test_student_cannot_edit_metadata_career_or_coordinator_even_before_review(): void
    {
        $context = $this->scenario();
        $solicitud = $this->draft($context);

        $this->patchJson("/api/v1/student/solicitudes/{$solicitud->id}", [
            'procedencia_estudios' => 'Corregida', 'carrera_id' => 99999, 'coordinador_id' => null,
        ])->assertForbidden();
        $this->assertSame($context['career']->id, $solicitud->fresh()->carrera_id);
        $this->state($solicitud, 'en_revision');
        $this->patchJson("/api/v1/student/solicitudes/{$solicitud->id}", ['procedencia_estudios' => 'No permitido'])->assertForbidden();
        $this->assertSame('Universidad de origen', $solicitud->fresh()->procedencia_estudios);
    }

    public function test_student_submission_endpoint_is_retired_regardless_of_background_or_files(): void
    {
        $context = $this->scenario();
        $solicitud = $this->draft($context);

        $this->postJson("/api/v1/student/solicitudes/{$solicitud->id}/enviar")
            ->assertForbidden();
        $this->upload($solicitud);
        $context['student']->antecedentesAcademicos()->delete();
        $this->postJson("/api/v1/student/solicitudes/{$solicitud->id}/enviar")
            ->assertForbidden();

        $this->assertDatabaseCount('historial_estados_solicitud', 1);
    }

    public function test_complete_request_enters_review_once_and_preserves_history(): void
    {
        $context = $this->scenario();
        $solicitud = $this->draft($context);
        $document = $solicitud->documentos()->firstOrFail();
        $this->asUser($context['coordinator']);
        $url = '/api/v1/coordinator/documents/'.$document->id.'/review';
        $this->patchJson($url, ['estado' => 'presentado'])->assertOk();
        $this->patchJson($url, ['estado' => 'presentado'])->assertOk();
        $this->assertSame('en_revision', $solicitud->refresh()->ultimoHistorialEstado->estadoSolicitud->nombre);
        $this->assertDatabaseCount('historial_estados_solicitud', 1);
        $this->assertDatabaseCount('historial_documentos', 1);
    }

    public function test_listing_and_filters_only_expose_own_requests(): void
    {
        $context = $this->scenario();
        $solicitud = $this->draft($context);
        $this->state($solicitud, 'en_revision');

        $this->getJson('/api/v1/student/solicitudes?estado=en_revision&per_page=1')
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $solicitud->id);
        $this->getJson('/api/v1/student/solicitudes?estado=pendiente')->assertOk()->assertJsonPath('meta.total', 0);
        $other = User::factory()->create();
        $other->assignRole('Estudiante');
        $this->asUser($other);
        $this->getJson('/api/v1/student/solicitudes')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/student/solicitudes/{$solicitud->id}")->assertNotFound();
        $this->patchJson("/api/v1/student/solicitudes/{$solicitud->id}", ['procedencia_estudios' => 'Ajena'])->assertNotFound();
        $this->postJson("/api/v1/student/solicitudes/{$solicitud->id}/enviar")->assertNotFound();
    }

    public function test_catalog_only_returns_assigned_careers(): void
    {
        $context = $this->scenario();

        $this->getJson('/api/v1/student/catalogo')->assertOk()->assertJsonCount(3, 'data.tramites')
            ->assertJsonPath('data.asignaciones.0.coordinador_carrera_id', $context['assignment']->id);
        $other = User::factory()->create();
        $other->assignRole('Estudiante');
        $this->asUser($other);
        $this->getJson('/api/v1/student/catalogo')->assertOk()->assertJsonCount(0, 'data.asignaciones');
    }

    public function test_new_requirements_do_not_change_an_existing_draft(): void
    {
        $context = $this->scenario();
        $solicitud = $this->draft($context);
        DocumentoRequeridoProceso::query()->create([
            'tramite_proceso_id' => $context['process']->id, 'nombre_documento' => 'Nuevo requisito',
        ]);
        $this->upload($solicitud);

        $this->getJson("/api/v1/student/solicitudes/{$solicitud->id}")
            ->assertOk()->assertJsonCount(1, 'data.documentos');
    }

    public function test_submission_is_blocked_if_assigned_coordinator_becomes_inactive(): void
    {
        $context = $this->scenario();
        $solicitud = $this->draft($context);
        $this->upload($solicitud);
        $context['coordinator']->update(['cuenta_activa' => false]);

        $this->postJson("/api/v1/student/solicitudes/{$solicitud->id}/enviar")->assertForbidden();

        $this->assertDatabaseCount('historial_estados_solicitud', 1);
    }

    public function test_admin_career_filter_uses_recorded_career_instead_of_current_enrollment(): void
    {
        $context = $this->scenario();
        $solicitud = $this->draft($context);
        $otherCareer = Carrera::query()->create(['nombre' => 'Telecomunicaciones']);
        $context['assignment']->update(['carrera_id' => $otherCareer->id]);
        $admin = User::factory()->create();
        $admin->assignRole('Administrador');
        $this->asUser($admin);

        $this->getJson('/api/v1/admin/solicitudes?carrera='.$otherCareer->id)
            ->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/admin/solicitudes?carrera='.$context['career']->id)
            ->assertOk()->assertJsonPath('data.0.id', $solicitud->id)
            ->assertJsonPath('data.0.carrera.id', $context['career']->id);
    }

    private function assertCoordinatorCreationConflict(array $context): void
    {
        try {
            app(StudentSolicitudService::class)->create($context['student'], $this->payload($context), $context['coordinator']);
            $this->fail('El coordinador no debe poder crear la solicitud sin cumplir las condiciones.');
        } catch (HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }
    }
}
