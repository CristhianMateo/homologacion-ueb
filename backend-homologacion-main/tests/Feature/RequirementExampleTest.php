<?php

namespace Tests\Feature;

use App\Models\TramiteProceso;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Coordinator\CoordinatorWorkflowTestCase;

class RequirementExampleTest extends CoordinatorWorkflowTestCase
{
    public function test_requirement_pdf_upload_is_rejected_without_writing_files(): void
    {
        $context = $this->scenario();
        $admin = User::factory()->create();
        $admin->assignRole('administrador');
        $this->asUser($admin);
        $this->post('/api/v1/admin/catalogs/requisitos', [
            'nombre' => 'Requisito presencial', 'carrera_id' => $context['career']->id,
            'tramite_proceso_id' => TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'homologacion'))->value('id'),
            'activa' => '1', 'obligatorio' => '1', 'ejemplo' => UploadedFile::fake()->create('ejemplo.pdf', 10, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('ejemplo');
        $this->assertDatabaseMissing('documentos_requeridos_proceso', ['nombre_documento' => 'Requisito presencial']);
        $this->assertSame([], Storage::disk('local')->allFiles('requisitos/ejemplos'));
    }

    public function test_existing_example_is_not_exposed_and_example_routes_are_removed(): void
    {
        $context = $this->scenario();
        $record = $context['solicitud']->documentos()->firstOrFail()->documentoRequerido;
        $record->update(['ruta_ejemplo' => 'requisitos/ejemplos/antiguo.pdf']);
        $this->getJson('/api/v1/coordinator/requirements')->assertOk()->assertJsonMissingPath('data.requisitos.0.ejemplo_download_url');
        $this->getJson('/api/v1/coordinator/requirements/'.$record->id.'/example')->assertNotFound();
        $this->asUser($context['student']);
        $this->getJson('/api/v1/student/requirements/'.$record->id.'/example')->assertNotFound();
        $this->assertModelExists($record);
    }
}
