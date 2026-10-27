<?php

namespace Tests\Feature;

use App\Models\EstadoDocumento;
use App\Models\MallaCurricular;
use App\Models\User;
use App\Services\AcademicReportPdf;
use App\Services\InstitutionalTemplateService;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CreatesInstitutionalTemplates;
use Tests\Feature\Coordinator\CoordinatorWorkflowTestCase;

class EquivalenceWorkflowTest extends CoordinatorWorkflowTestCase
{
    use CreatesInstitutionalTemplates;

    private function comparisonContext(): array
    {
        $context = $this->scenario('en_proceso');
        $document = $context['solicitud']->documentos()->firstOrFail();
        $document->update(['estado_documento_id' => EstadoDocumento::where('nombre', 'aprobado')->firstOrFail()->id, 'validez' => true]);
        $document->verificaciones()->create(['coordinador_id' => $context['coordinator']->id, 'estado' => true]);
        $origin = MallaCurricular::create(['nombre' => 'Malla antigua', 'tipo' => 'origen', 'estudiante_id' => $context['student']->id, 'creador_id' => $context['coordinator']->id]);
        $destination = MallaCurricular::create(['nombre' => 'Malla vigente', 'tipo' => 'institucional', 'carrera_id' => $context['career']->id, 'creador_id' => $context['coordinator']->id]);
        $source = $origin->asignaturas()->create(['codigo_asignatura' => 'ORI-1', 'nombre_asignatura' => 'Fundamentos de Administración', 'numero_creditos' => 4, 'nivel_ciclo' => '1']);
        $target = $destination->asignaturas()->create(['codigo_asignatura' => 'DES-1', 'nombre_asignatura' => 'Fundamentos de Administración', 'numero_creditos' => 4, 'nivel_ciclo' => '1']);

        return [...$context, ...compact('origin', 'destination', 'source', 'target')];
    }

    private function body(array $context): array
    {
        return ['asignaturas_origen_ids' => [$context['source']->id], 'asignatura_destino_id' => $context['target']->id, 'porcentaje_coincidencia' => 90, 'calificacion_origen' => 7.1, 'calificacion_destino' => 7.1];
    }

    public function test_comparison_and_report_preserve_grades_without_a_format_v_template(): void
    {
        $context = $this->comparisonContext();
        $id = $context['solicitud']->id;
        $response = $this->postJson('/api/v1/coordinator/solicitudes/'.$id.'/comparisons', $this->body($context))
            ->assertCreated()->assertJsonPath('data.calificacion_origen', '7.10')->assertJsonPath('data.calificacion_destino', '7.10');
        $comparisonId = $response->json('data.id');

        $this->getJson('/api/v1/coordinator/solicitudes/'.$id.'/academic-documents')->assertOk()->assertJsonPath('editable', false)->assertJsonMissingPath('formatos_v');
        $this->putJson('/api/v1/coordinator/comparisons/'.$comparisonId, [...$this->body($context), 'calificacion_origen' => 8.5])->assertOk()->assertJsonPath('data.calificacion_origen', '8.50');
        $this->postJson('/api/v1/coordinator/solicitudes/'.$id.'/compare-curricula', ['malla_origen_id' => $context['origin']->id, 'malla_destino_id' => $context['destination']->id])->assertCreated();
        $this->assertSame('8.50', $context['solicitud']->fresh()->resultado->criterios_aplicados['asignaturas'][0]['calificacion_origen']);

        $pdf = app(AcademicReportPdf::class)->render($context['solicitud']->fresh());
        $this->assertStringContainsString('8,50', $pdf);
        $this->assertStringContainsString('Aprueba', $pdf);
        $this->getJson('/api/v1/coordinator/solicitudes/'.$id.'/comparative-preview')->assertNotFound();
        $this->getJson('/api/v1/coordinator/solicitudes/'.$id.'/academic-documents')->assertOk()->assertJsonPath('editable', true);
    }

    #[TestWith(['calificacion_origen', -1])]
    #[TestWith(['calificacion_origen', 10.01])]
    #[TestWith(['calificacion_destino', 'incorrecta'])]
    #[TestWith(['calificacion_destino', 11])]
    public function test_invalid_grades_return_422_without_creating_equivalence(string $field, mixed $value): void
    {
        $context = $this->comparisonContext();
        $this->postJson('/api/v1/coordinator/solicitudes/'.$context['solicitud']->id.'/comparisons', [...$this->body($context), $field => $value])
            ->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertDatabaseCount('comparaciones_asignatura', 0);
    }

    public function test_unrecorded_grades_stay_null_and_do_not_prevent_comparison(): void
    {
        $context = $this->comparisonContext();
        $body = $this->body($context);
        unset($body['calificacion_origen'], $body['calificacion_destino']);

        $this->postJson('/api/v1/coordinator/solicitudes/'.$context['solicitud']->id.'/comparisons', $body)
            ->assertCreated()->assertJsonPath('data.calificacion_origen', null)->assertJsonPath('data.calificacion_destino', null);
    }

    public function test_only_report_and_resolution_are_exposed_as_output_documents(): void
    {
        $context = $this->comparisonContext();
        $request = $context['solicitud'];
        foreach (['comparativa', 'informe', 'resolucion'] as $type) {
            $request->documentosGenerados()->create(['tipo' => $type, 'version' => 1, 'autor_id' => $context['coordinator']->id]);
        }

        $this->getJson('/api/v1/coordinator/solicitudes/'.$request->id.'/academic-documents')->assertOk()->assertJsonCount(2, 'data');
        $this->postJson('/api/v1/coordinator/solicitudes/'.$request->id.'/academic-documents', ['tipo' => 'comparativa', 'plantilla_id' => 1, 'confirmar' => true])->assertUnprocessable()->assertJsonValidationErrors('tipo');
        $admin = User::factory()->create();
        $admin->assignRole('administrador');
        $this->asUser($admin);
        $this->postJson('/api/v1/admin/institutional-templates', ['nombre' => 'Formato V', 'tipo' => 'comparativa', 'tramite' => 'homologacion', 'carrera_id' => $context['career']->id, 'archivo' => $this->docxTemplate()])->assertUnprocessable()->assertJsonValidationErrors('tipo');
    }

    public function test_equivalence_table_is_included_in_a_report_template_without_a_table_placeholder(): void
    {
        $context = $this->comparisonContext();
        $service = app(InstitutionalTemplateService::class);
        $template = $service->upload($this->docxTemplate(), ['nombre' => 'Informe técnico', 'tipo' => 'informe', 'tramite' => 'homologacion', 'carrera_id' => $context['career']->id], $context['coordinator']->id);
        $values = ['estudiante' => 'Ana <script>document.cookie</script>', 'cedula' => 'TEST001', 'carrera' => 'Contabilidad', 'conclusiones' => 'Revisión completa'];
        $rows = [['fila' => '1', 'ciclo_origen' => '1', 'origen' => 'Materia de origen', 'calificacion_origen' => '7.10', 'ciclo' => '1', 'destino' => 'Materia de destino', 'calificacion_destino' => '7.10', 'resultado' => 'Aprueba']];

        $pdf = $service->render($template, $values, $rows);
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertGreaterThan(1000, strlen($pdf));
    }
}
