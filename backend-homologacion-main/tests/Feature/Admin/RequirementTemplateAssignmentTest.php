<?php

namespace Tests\Feature\Admin;

use App\Models\DocumentoRequeridoProceso;
use App\Models\RequirementTemplate;
use App\Models\TramiteProceso;
use App\Models\User;
use Tests\Feature\Coordinator\CoordinatorWorkflowTestCase;

class RequirementTemplateAssignmentTest extends CoordinatorWorkflowTestCase
{
    protected function scenario(string $state = 'en_revision'): array
    {
        $c = parent::scenario($state);
        $process = TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'homologacion'))->firstOrFail();
        $c['solicitud']->update(['tramite_proceso_id' => $process->id]);
        $c['solicitud']->documentos()->firstOrFail()->documentoRequerido->update(['tramite_proceso_id' => $process->id]);

        return $c;
    }

    public function test_library_is_preloaded_and_batch_assignment_preserves_existing_adjustments(): void
    {
        $c = $this->scenario();
        RequirementTemplate::query()->update(['tipo_tramite' => $c['solicitud']->tramiteProceso->tipoTramite->nombre]);
        $admin = User::factory()->create();
        $admin->assignRole('Administrador');
        $this->asUser($admin);
        $this->getJson('/api/v1/admin/requirement-templates')->assertOk()->assertJsonCount(6, 'data');
        $templates = RequirementTemplate::query()->orderBy('id')->limit(2)->pluck('id')->all();
        $body = ['carrera_ids' => [$c['career']->id, $c['otherCareer']->id], 'template_ids' => $templates, 'tramite_proceso_id' => $c['solicitud']->tramite_proceso_id];
        $url = '/api/v1/admin/requirement-templates/assign';
        $this->postJson($url, $body)->assertOk()->assertJsonPath('data.asignados', 4)->assertJsonPath('data.existentes', 0);
        $record = DocumentoRequeridoProceso::query()->where('carrera_id', $c['career']->id)->where('nombre_documento', RequirementTemplate::findOrFail($templates[0])->nombre)->firstOrFail();
        $record->update(['descripcion' => 'Ajuste del coordinador', 'activo' => false, 'obligatorio' => false, 'origen_configuracion' => 'coordinador']);
        $this->postJson($url, $body)->assertOk()->assertJsonPath('data.asignados', 0)->assertJsonPath('data.existentes', 4);
        $this->assertDatabaseHas('documentos_requeridos_proceso', ['id' => $record->id, 'descripcion' => 'Ajuste del coordinador', 'activo' => false, 'obligatorio' => false]);
        $this->asUser($c['coordinator']);
        $this->getJson('/api/v1/coordinator/requirements')->assertOk()->assertJsonFragment(['nombre' => RequirementTemplate::findOrFail($templates[1])->nombre]);
        $this->postJson($url, $body)->assertForbidden();
        $this->getJson('/api/v1/admin/requirement-templates')->assertForbidden();
    }

    public function test_deleting_library_template_preserves_assigned_requirements_and_is_admin_only(): void
    {
        $c = $this->scenario();
        RequirementTemplate::query()->update(['tipo_tramite' => $c['solicitud']->tramiteProceso->tipoTramite->nombre]);
        $admin = User::factory()->create();
        $admin->assignRole('Administrador');
        $template = RequirementTemplate::query()->firstOrFail();
        $url = '/api/v1/admin/requirement-templates/'.$template->id;
        $this->deleteJson($url)->assertForbidden();
        $this->asUser($admin);
        $this->postJson('/api/v1/admin/requirement-templates/assign', ['carrera_ids' => [$c['career']->id], 'template_ids' => [$template->id], 'tramite_proceso_id' => $c['solicitud']->tramite_proceso_id])->assertOk();
        $this->deleteJson($url)->assertOk();
        $this->assertDatabaseMissing('requirement_templates', ['id' => $template->id]);
        $this->assertDatabaseHas('documentos_requeridos_proceso', ['carrera_id' => $c['career']->id, 'nombre_documento' => $template->nombre]);
        $this->deleteJson($url)->assertNotFound();
    }

    public function test_preparing_preloaded_requirements_creates_separate_process_copies_without_duplicates(): void
    {
        $c = $this->scenario();
        $url = '/api/v1/admin/requirement-templates/prepare';
        $this->postJson($url, ['tipo_tramite' => 'homologacion'])->assertForbidden();
        $admin = User::factory()->create();
        $admin->assignRole('Administrador');
        $this->asUser($admin);
        $ids = $this->postJson($url, ['tipo_tramite' => 'homologacion'])->assertOk()->assertJsonCount(6, 'data')->json('data');
        $this->assertCount(6, RequirementTemplate::query()->whereNull('tipo_tramite')->get());
        $first = RequirementTemplate::findOrFail($ids[0]['id']);
        $first->update(['descripcion' => 'Personalizado']);
        $this->postJson($url, ['tipo_tramite' => 'homologacion'])->assertOk()->assertJsonCount(6, 'data');
        $this->assertSame('Personalizado', $first->fresh()->descripcion);
        $this->postJson($url, ['tipo_tramite' => 'reconocimiento'])->assertUnprocessable();
        $this->assertSame(12, RequirementTemplate::query()->count());
        $this->postJson($url, ['tipo_tramite' => 'invalido'])->assertUnprocessable();
    }

    public function test_templates_of_another_process_or_unclassified_cannot_be_assigned(): void
    {
        $c = $this->scenario();
        $admin = User::factory()->create();
        $admin->assignRole('Administrador');
        $this->asUser($admin);
        $template = RequirementTemplate::query()->firstOrFail();
        $body = ['carrera_ids' => [$c['career']->id], 'template_ids' => [$template->id], 'tramite_proceso_id' => $c['solicitud']->tramite_proceso_id];
        $this->postJson('/api/v1/admin/requirement-templates/assign', $body)->assertUnprocessable()->assertJsonValidationErrors('template_ids');
        $otherType = $c['solicitud']->tramiteProceso->tipoTramite->nombre === 'homologacion' ? 'reconocimiento' : 'homologacion';
        $template->update(['tipo_tramite' => $otherType]);
        $this->postJson('/api/v1/admin/requirement-templates/assign', $body)->assertUnprocessable()->assertJsonValidationErrors('template_ids');
        $this->postJson('/api/v1/admin/requirement-templates', ['nombre' => 'Nuevo', 'obligatorio' => true])->assertUnprocessable()->assertJsonValidationErrors('tipo_tramite');
    }

    public function test_invalid_selection_is_atomic_and_library_can_be_edited(): void
    {
        $c = $this->scenario();
        RequirementTemplate::query()->update(['tipo_tramite' => $c['solicitud']->tramiteProceso->tipoTramite->nombre]);
        $admin = User::factory()->create();
        $admin->assignRole('Administrador');
        $this->asUser($admin);
        $templateId = $this->postJson('/api/v1/admin/requirement-templates', ['tipo_tramite' => $c['solicitud']->tramiteProceso->tipoTramite->nombre, 'nombre' => 'Requisito adicional', 'descripcion' => 'Indicación presencial', 'obligatorio' => true])->assertCreated()->json('data.id');
        $body = ['carrera_ids' => [$c['career']->id, $c['otherCareer']->id], 'template_ids' => [$templateId], 'tramite_proceso_id' => $c['solicitud']->tramite_proceso_id];
        $c['otherCareer']->update(['activa' => false]);
        $this->postJson('/api/v1/admin/requirement-templates/assign', $body)->assertUnprocessable()->assertJsonValidationErrors('carrera_ids');
        $this->assertDatabaseMissing('documentos_requeridos_proceso', ['nombre_documento' => 'Requisito adicional']);
        $c['otherCareer']->update(['activa' => true]);
        $this->putJson('/api/v1/admin/requirement-templates/'.$templateId, ['tipo_tramite' => $c['solicitud']->tramiteProceso->tipoTramite->nombre, 'nombre' => 'Requisito adicional', 'descripcion' => 'Actualizado', 'obligatorio' => false, 'activo' => false])->assertOk();
        $this->postJson('/api/v1/admin/requirement-templates/assign', $body)->assertUnprocessable()->assertJsonValidationErrors('template_ids');
        $this->postJson('/api/v1/admin/requirement-templates/assign', [...$body, 'template_ids' => []])->assertUnprocessable()->assertJsonValidationErrors('template_ids');
    }
}
