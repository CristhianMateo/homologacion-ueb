<?php

namespace Tests\Feature\Coordinator;

use App\Models\EstadoDocumento;
use App\Models\User;

class DocumentReviewTest extends CoordinatorWorkflowTestCase
{
    public function test_checklist_validates_unreceived_documents_together_and_advances_automatically(): void
    {
        $c = $this->scenario();
        $first = $c['solicitud']->documentos()->firstOrFail();
        $first->update(['recibido_at' => null, 'estado_documento_id' => EstadoDocumento::where('nombre', 'pendiente')->firstOrFail()->id]);
        $requirement = $first->documentoRequerido->replicate();
        $requirement->nombre_documento = 'Segundo requisito';
        $requirement->save();
        $second = $c['solicitud']->documentos()->create(['documento_requerido_proceso_id' => $requirement->id,
            'estado_documento_id' => $first->estado_documento_id]);

        $this->postJson('/api/v1/coordinator/solicitudes/'.$c['solicitud']->id.'/documents/validate', ['documentos_ids' => [$first->id, $second->id]])->assertOk();

        $this->assertTrue($first->fresh()->validez);
        $this->assertTrue($second->fresh()->validez);
        $this->assertNotNull($first->fresh()->recibido_at);
        $this->assertSame('en_proceso', $c['solicitud']->fresh()->ultimoHistorialEstado->estadoSolicitud->nombre);
    }

    public function test_bulk_validation_rejects_observed_or_foreign_documents_without_partial_writes(): void
    {
        $c = $this->scenario();
        $document = $c['solicitud']->documentos()->firstOrFail();
        $foreign = $c['otherSolicitud']->documentos()->firstOrFail();
        $url = '/api/v1/coordinator/solicitudes/'.$c['solicitud']->id.'/documents/validate';
        $this->postJson($url, ['documentos_ids' => [$document->id, $foreign->id]])->assertNotFound();
        $this->assertFalse($document->fresh()->validez);
        $this->patchJson('/api/v1/coordinator/documents/'.$document->id.'/review', ['estado' => 'observado', 'observacion' => 'Falta firma.'])->assertOk();
        $this->postJson($url, ['documentos_ids' => [$document->id]])->assertStatus(409);
        $this->assertFalse($document->fresh()->validez);
        $this->patchJson('/api/v1/coordinator/documents/'.$document->id.'/review', ['estado' => 'aprobado'])->assertOk();
        $this->assertTrue($document->fresh()->validez);
    }

    public function test_accounts_with_process_history_are_not_deletable_and_can_be_deactivated(): void
    {
        $c = $this->scenario('terminado');
        $admin = User::factory()->create();
        $admin->assignRole('administrador');
        $this->asUser($admin);
        $url = '/api/v1/admin/users/'.$c['student']->id;
        $this->getJson($url)->assertOk()->assertJsonPath('data.puede_eliminar', false);
        $this->getJson('/api/v1/admin/users?search='.$c['student']->email)->assertOk()->assertJsonPath('data.0.puede_eliminar', false);
        $this->deleteJson($url)->assertStatus(409);
        $this->patchJson($url.'/status', ['cuenta_activa' => false])->assertOk();
        $this->assertDatabaseHas('solicitudes', ['id' => $c['solicitud']->id, 'estudiante_id' => $c['student']->id]);
        $this->assertFalse($c['student']->fresh()->cuenta_activa);
        $clean = User::factory()->create();
        $clean->assignRole('estudiante');
        $this->getJson('/api/v1/admin/users/'.$clean->id)->assertOk()->assertJsonPath('data.puede_eliminar', true);
        $this->deleteJson('/api/v1/admin/users/'.$clean->id)->assertOk();
        $this->assertDatabaseMissing('users', ['id' => $clean->id]);
    }

    public function test_presential_validation_atomically_verifies_and_advances_to_processing(): void
    {
        $context = $this->scenario();
        $document = $context['solicitud']->documentos()->firstOrFail();

        $this->patchJson('/api/v1/coordinator/documents/'.$document->id.'/review', ['estado' => 'aprobado'])
            ->assertOk()->assertJsonPath('data.estado', 'aprobado')->assertJsonPath('data.validez', true);
        $this->postJson('/api/v1/coordinator/documents/'.$document->id.'/verification', ['estado' => true])
            ->assertStatus(410);

        $this->assertDatabaseHas('verificaciones_documento', [
            'solicitud_documento_id' => $document->id,
            'coordinador_id' => $context['coordinator']->id,
            'estado' => true,
        ]);
        $this->assertSame('en_proceso', $context['solicitud']->fresh()->ultimoHistorialEstado->estadoSolicitud->nombre);
        $this->assertSame($context['coordinator']->id, $context['solicitud']->fresh()->ultimoHistorialEstado->usuario_responsable_id);
    }

    public function test_observation_is_required_persisted_notified_and_visible_after_student_correction(): void
    {
        $context = $this->scenario();
        $document = $context['solicitud']->documentos()->firstOrFail();
        $url = '/api/v1/coordinator/documents/'.$document->id.'/review';
        $this->patchJson($url, ['estado' => 'observado'])->assertUnprocessable()->assertJsonValidationErrors('observacion');
        $this->patchJson($url, ['estado' => 'observado', 'observacion' => 'El documento no es legible.'])->assertOk();
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $context['student']->id]);
        $this->patchJson($url, ['estado' => 'presentado'])->assertOk();
        $this->asUser($context['student']);
        $this->getJson('/api/v1/student/solicitudes/'.$context['solicitud']->id)->assertOk()->assertJsonPath('data.estado_actual', 'en_revision')->assertJsonPath('data.documentos.0.observaciones.0.observacion', 'El documento no es legible.');
    }

    public function test_document_access_is_scoped_to_coordinator_careers_for_read_review_and_download(): void
    {
        $context = $this->scenario();
        $document = $context['otherSolicitud']->documentos()->firstOrFail();

        $this->getJson('/api/v1/coordinator/documents/'.$document->id)->assertNotFound();
        $this->getJson('/api/v1/coordinator/documents/'.$document->id.'/download')->assertNotFound();
        $this->patchJson('/api/v1/coordinator/documents/'.$document->id.'/review', ['estado' => 'aprobado'])->assertNotFound();
        $this->postJson('/api/v1/coordinator/documents/'.$document->id.'/verification', ['estado' => true])->assertNotFound();

        $this->assertFalse($document->fresh()->validez);
    }
}
