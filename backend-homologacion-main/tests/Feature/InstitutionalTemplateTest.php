<?php

namespace Tests\Feature;

use App\Models\InstitutionalTemplate;
use App\Models\User;
use App\Services\InstitutionalTemplateService;
use Illuminate\Http\UploadedFile;
use Tests\CreatesInstitutionalTemplates;
use Tests\Feature\Coordinator\CoordinatorWorkflowTestCase;

class InstitutionalTemplateTest extends CoordinatorWorkflowTestCase
{
    public function test_live_comparative_uses_the_approved_format_v_and_respects_scope(): void
    {
        $c = $this->scenario('en_proceso');
        $url = '/api/v1/coordinator/solicitudes/'.$c['solicitud']->id.'/comparative-preview';
        $this->getJson($url)->assertStatus(409);
        $template = app(InstitutionalTemplateService::class)->upload($this->docxTemplate('comparativa'), ['nombre' => 'Formato V de prueba', 'carrera_id' => $c['career']->id, 'tipo' => 'comparativa', 'tramite' => $c['solicitud']->isRecognition() ? 'reconocimiento' : 'homologacion'], $c['coordinator']->id);
        $template->update(['validado_at' => now(), 'validado_por' => $c['coordinator']->id]);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->asUser($c['otherCoordinator']);
        $this->getJson($url)->assertNotFound();
    }

    use CreatesInstitutionalTemplates;

    public function test_admin_uploads_previews_validates_and_versions_templates(): void
    {
        $c = $this->scenario();
        $admin = User::factory()->create();
        $admin->assignRole('administrador');
        $this->asUser($admin);
        $body = ['nombre' => 'Informe institucional de prueba', 'carrera_id' => $c['career']->id, 'tipo' => 'informe', 'tramite' => 'reconocimiento', 'archivo' => $this->docxTemplate()];
        $id = $this->postJson('/api/v1/admin/institutional-templates', $body)->assertCreated()->assertJsonPath('data.version', 1)->assertJsonPath('data.validado_at', null)->json('data.id');
        $this->postJson('/api/v1/admin/institutional-templates/'.$id.'/approve', ['referencia' => 'Formato autorizado de prueba', 'confirmar' => true])->assertStatus(409);
        $this->get('/api/v1/admin/institutional-templates/'.$id.'/preview')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->postJson('/api/v1/admin/institutional-templates/'.$id.'/approve', ['referencia' => 'Formato autorizado de prueba', 'confirmar' => true])->assertOk();
        $this->postJson('/api/v1/admin/institutional-templates', $body)->assertCreated()->assertJsonPath('data.version', 2)->assertJsonPath('data.validado_at', null);
        $this->asUser($c['coordinator']);
        $this->postJson('/api/v1/admin/institutional-templates', $body)->assertForbidden();
    }

    public function test_invalid_docx_missing_markers_and_external_links_are_rejected(): void
    {
        $c = $this->scenario();
        $admin = User::factory()->create();
        $admin->assignRole('administrador');
        $this->asUser($admin);
        $body = ['nombre' => 'Formato inválido', 'carrera_id' => $c['career']->id, 'tipo' => 'informe', 'tramite' => 'reconocimiento'];
        $this->postJson('/api/v1/admin/institutional-templates', [...$body, 'archivo' => UploadedFile::fake()->createWithContent('falso.docx', 'not a zip')])->assertUnprocessable();
        $file = $this->docxTemplate();
        $temporary = tempnam(sys_get_temp_dir(), 'ueb-docx-invalid-');
        copy($file->getRealPath(), $temporary);
        $zip = new \ZipArchive;
        $zip->open($temporary);
        $zip->addFromString('word/_rels/document.xml.rels', '<Relationships><Relationship TargetMode="External" Target="http://127.0.0.1/private"/></Relationships>');
        $zip->close();
        $file = UploadedFile::fake()->createWithContent('plantilla.docx', file_get_contents($temporary));
        unlink($temporary);
        $this->postJson('/api/v1/admin/institutional-templates', [...$body, 'archivo' => $file])->assertUnprocessable();
        $this->assertSame(0, InstitutionalTemplate::count());
    }

    public function test_report_versions_use_authorized_templates_and_preserve_signed_content(): void
    {
        $c = $this->scenario('revisado');
        $template = app(InstitutionalTemplateService::class)->upload($this->docxTemplate(), ['nombre' => 'Formato de prueba', 'carrera_id' => $c['career']->id, 'tipo' => 'informe', 'tramite' => $c['solicitud']->isRecognition() ? 'reconocimiento' : 'homologacion'], $c['coordinator']->id);
        $url = '/api/v1/coordinator/solicitudes/'.$c['solicitud']->id.'/academic-documents';
        $body = ['plantilla_id' => $template->id, 'tipo' => 'informe', 'textos' => ['conclusiones' => 'Conclusión autorizada de prueba'], 'confirmar' => true];
        $this->postJson($url, $body)->assertStatus(409);
        $c['solicitud']->resultado()->create(['coordinador_id' => $c['coordinator']->id, 'conclusion_general' => 'parcial', 'total_creditos_reconocidos' => 4]);
        $this->postJson($url, $body)->assertNotFound();
        $template->update(['validado_at' => now(), 'validado_por' => $c['coordinator']->id]);
        $first = $this->postJson($url, $body)->assertCreated()->assertJsonPath('data.version', 1)->json('data.id');
        $this->get($url.'/'.$first.'/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->postJson($url, [...$body, 'textos' => ['conclusiones' => 'Nueva conclusión']])->assertCreated()->assertJsonPath('data.version', 2);
        $this->assertDatabaseHas('expediente_documentos', ['id' => $first, 'version' => 1]);
        $this->asUser($c['otherCoordinator']);
        $this->getJson($url)->assertNotFound();
    }
}
