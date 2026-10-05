<?php

namespace Tests\Feature;

use App\Models\DocumentoRequeridoProceso;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Feature\Coordinator\CoordinatorWorkflowTestCase;

class RequirementExampleTest extends CoordinatorWorkflowTestCase
{
    public function test_coordinator_creates_requirement_with_private_pdf_and_downloads_it(): void
    {
        $context = $this->scenario();
        $response = $this->post('/api/v1/coordinator/requirements', [...$this->payload($context), 'ejemplo' => $this->pdf()], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonMissingPath('data.ruta_ejemplo');
        $record = DocumentoRequeridoProceso::findOrFail($response->json('data.id'));
        Storage::disk('local')->assertExists($record->ruta_ejemplo);
        $url = '/api/v1/coordinator/requirements/'.$record->id.'/example';
        $response->assertJsonPath('data.ejemplo_download_url', $url);
        $download = $this->get($url)->assertOk()->assertDownload('ejemplo-requisito-'.$record->id.'.pdf')
            ->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('%PDF-', $download->streamedContent());
    }

    public function test_edit_without_file_preserves_example_and_multipart_replacement_removes_previous_file(): void
    {
        $context = $this->scenario();
        $record = $this->createWithExample($context);
        $oldPath = $record->ruta_ejemplo;
        $this->putJson('/api/v1/coordinator/requirements/'.$record->id, $this->payload($context, ['descripcion' => 'Nueva indicación']))->assertOk();
        $this->assertSame($oldPath, $record->fresh()->ruta_ejemplo);
        Storage::disk('local')->assertExists($oldPath);
        $this->post('/api/v1/coordinator/requirements/'.$record->id, [
            ...$this->payload($context), '_method' => 'PUT', 'ejemplo' => $this->pdf('nuevo.pdf'),
        ], ['Accept' => 'application/json'])->assertOk();
        $this->assertNotSame($oldPath, $record->fresh()->ruta_ejemplo);
        Storage::disk('local')->assertMissing($oldPath);
        Storage::disk('local')->assertExists($record->fresh()->ruta_ejemplo);
    }

    public function test_coordinator_can_remove_example_without_deleting_requirement(): void
    {
        $context = $this->scenario();
        $record = $this->createWithExample($context);
        $oldPath = $record->ruta_ejemplo;
        $this->putJson('/api/v1/coordinator/requirements/'.$record->id, $this->payload($context, ['eliminar_ejemplo' => true]))
            ->assertOk()->assertJsonPath('data.ejemplo_download_url', null);
        $this->assertNull($record->fresh()->ruta_ejemplo);
        Storage::disk('local')->assertMissing($oldPath);
        $this->getJson('/api/v1/coordinator/requirements/'.$record->id.'/example')->assertNotFound();
    }

    public function test_deleting_unused_requirement_removes_its_example_file(): void
    {
        $context = $this->scenario();
        $record = $this->createWithExample($context);
        $this->deleteJson('/api/v1/coordinator/requirements/'.$record->id)->assertOk();
        Storage::disk('local')->assertMissing($record->ruta_ejemplo);
        $this->assertModelMissing($record);
    }

    public function test_invalid_files_and_conflicting_actions_preserve_previous_example(): void
    {
        $context = $this->scenario();
        $record = $this->createWithExample($context);
        $oldPath = $record->ruta_ejemplo;
        foreach ([
            UploadedFile::fake()->create('texto.pdf', 10, 'text/plain'),
            $this->pdf('ejemplo.txt'),
            UploadedFile::fake()->create('grande.pdf', 2049, 'application/pdf'),
        ] as $file) {
            $this->post('/api/v1/coordinator/requirements/'.$record->id, [
                ...$this->payload($context), '_method' => 'PUT', 'ejemplo' => $file,
            ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('ejemplo');
        }
        $this->post('/api/v1/coordinator/requirements/'.$record->id, [
            ...$this->payload($context), '_method' => 'PUT', 'ejemplo' => $this->pdf(), 'eliminar_ejemplo' => '1',
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('ejemplo');
        $this->assertSame($oldPath, $record->fresh()->ruta_ejemplo);
        $this->assertCount(1, Storage::disk('local')->allFiles('requisitos/ejemplos'));
    }

    public function test_foreign_coordinator_cannot_download_replace_or_remove_example(): void
    {
        $context = $this->scenario();
        $record = $this->createWithExample($context);
        $oldPath = $record->ruta_ejemplo;
        $this->asUser($context['otherCoordinator']);
        $this->getJson('/api/v1/coordinator/requirements/'.$record->id.'/example')->assertNotFound();
        $this->post('/api/v1/coordinator/requirements/'.$record->id, [
            ...$this->payload($context, ['carrera_id' => $context['otherCareer']->id]), '_method' => 'PUT', 'ejemplo' => $this->pdf(),
        ], ['Accept' => 'application/json'])->assertNotFound();
        $this->putJson('/api/v1/coordinator/requirements/'.$record->id, $this->payload($context, [
            'carrera_id' => $context['otherCareer']->id, 'eliminar_ejemplo' => true,
        ]))->assertNotFound();
        $this->assertSame($oldPath, $record->fresh()->ruta_ejemplo);
        Storage::disk('local')->assertExists($oldPath);
        $this->assertCount(1, Storage::disk('local')->allFiles('requisitos/ejemplos'));
    }

    public function test_student_downloads_examples_from_catalog_and_existing_checklist_even_after_deactivation(): void
    {
        $context = $this->scenario();
        $record = $context['solicitud']->documentos()->firstOrFail()->documentoRequerido;
        $this->post('/api/v1/coordinator/requirements/'.$record->id, [
            ...$this->payload($context), '_method' => 'PUT', 'ejemplo' => $this->pdf(),
        ], ['Accept' => 'application/json'])->assertOk();
        $this->asUser($context['student']);
        $url = '/api/v1/student/requirements/'.$record->id.'/example';
        $catalog = $this->getJson('/api/v1/student/catalogo')->assertOk();
        $this->assertSame($url, collect($catalog->json('data.requisitos'))->firstWhere('id', $record->id)['ejemplo_download_url']);
        $this->getJson('/api/v1/student/solicitudes/'.$context['solicitud']->id)->assertOk()
            ->assertJsonPath('data.documentos.0.requisito.ejemplo_download_url', $url)
            ->assertJsonMissingPath('data.documentos.0.requisito.ruta_ejemplo');
        $this->get($url)->assertOk()->assertDownload();
        $this->asUser($context['otherStudent']);
        $this->getJson($url)->assertNotFound();
        $record->update(['activo' => false]);
        $this->asUser($context['student']);
        $this->get($url)->assertOk();
        $unused = $this->createWithExampleAfterLogin($context);
        $unused->update(['activo' => false]);
        $this->asUser($context['student']);
        $this->getJson('/api/v1/student/requirements/'.$unused->id.'/example')->assertNotFound();
    }

    public function test_active_global_example_is_readable_but_cannot_be_modified_by_coordinator(): void
    {
        $context = $this->scenario();
        $global = DocumentoRequeridoProceso::query()->create([
            'nombre_documento' => 'Formato institucional', 'tramite_proceso_id' => $context['solicitud']->tramite_proceso_id,
            'ruta_ejemplo' => 'requisitos/ejemplos/general.pdf',
        ]);
        Storage::disk('local')->put($global->ruta_ejemplo, "%PDF-1.4\nModelo");
        $this->get('/api/v1/coordinator/requirements/'.$global->id.'/example')->assertOk();
        $this->putJson('/api/v1/coordinator/requirements/'.$global->id, $this->payload($context, ['eliminar_ejemplo' => true]))->assertNotFound();
        $this->asUser($context['student']);
        $this->get('/api/v1/student/requirements/'.$global->id.'/example')->assertOk();
    }

    public function test_download_requires_authentication_and_matching_role_and_missing_file_returns_404(): void
    {
        $this->getJson('/api/v1/coordinator/requirements/1/example')->assertUnauthorized();
        $this->getJson('/api/v1/student/requirements/1/example')->assertUnauthorized();
        $context = $this->scenario();
        $record = $this->createWithExample($context);
        Storage::disk('local')->delete($record->ruta_ejemplo);
        $this->getJson('/api/v1/coordinator/requirements/'.$record->id.'/example')->assertNotFound();
        $this->getJson('/api/v1/student/requirements/'.$record->id.'/example')->assertForbidden();
        $this->asUser($context['student']);
        $this->getJson('/api/v1/coordinator/requirements/'.$record->id.'/example')->assertForbidden();
        $admin = User::factory()->create();
        $admin->assignRole('administrador');
        $this->asUser($admin);
        $this->getJson('/api/v1/coordinator/requirements/'.$record->id.'/example')->assertForbidden();
        $this->getJson('/api/v1/student/requirements/'.$record->id.'/example')->assertForbidden();
    }

    public function test_failed_database_update_removes_new_upload_and_keeps_previous_file(): void
    {
        $context = $this->scenario();
        $record = $this->createWithExample($context);
        $oldPath = $record->ruta_ejemplo;
        $event = 'eloquent.saving: '.DocumentoRequeridoProceso::class;
        Event::listen($event, fn () => throw new RuntimeException('Fallo de prueba al guardar'));
        Exceptions::fake([RuntimeException::class]);
        try {
            $this->post('/api/v1/coordinator/requirements/'.$record->id, [
                ...$this->payload($context), '_method' => 'PUT', 'ejemplo' => $this->pdf(),
            ], ['Accept' => 'application/json'])->assertStatus(500);
            Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'Fallo de prueba al guardar');
        } finally {
            Event::forget($event);
        }
        $this->assertSame($oldPath, $record->fresh()->ruta_ejemplo);
        Storage::disk('local')->assertExists($oldPath);
        $this->assertCount(1, Storage::disk('local')->allFiles('requisitos/ejemplos'));
    }

    /** @param array<string, mixed> $context @param array<string, mixed> $overrides @return array<string, mixed> */
    private function payload(array $context, array $overrides = []): array
    {
        return [...[
            'nombre' => 'Certificado con modelo', 'descripcion' => 'Use el PDF de ejemplo como referencia.',
            'carrera_id' => $context['career']->id, 'tramite_proceso_id' => $context['solicitud']->tramite_proceso_id,
            'activa' => true, 'obligatorio' => true,
        ], ...$overrides];
    }

    /** @param array<string, mixed> $context */
    private function createWithExample(array $context): DocumentoRequeridoProceso
    {
        $id = $this->post('/api/v1/coordinator/requirements', [
            ...$this->payload($context, ['nombre' => 'Modelo adicional']), 'ejemplo' => $this->pdf(),
        ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');

        return DocumentoRequeridoProceso::findOrFail($id);
    }

    /** @param array<string, mixed> $context */
    private function createWithExampleAfterLogin(array $context): DocumentoRequeridoProceso
    {
        $this->asUser($context['coordinator']);

        return $this->createWithExample($context);
    }

    private function pdf(string $name = 'ejemplo.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n");
    }
}
