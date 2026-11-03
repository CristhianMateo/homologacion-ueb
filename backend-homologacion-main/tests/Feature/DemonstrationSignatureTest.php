<?php

namespace Tests\Feature;

use App\Models\ExpedienteDocumento;
use App\Models\Facultad;
use App\Models\TramiteProceso;
use App\Models\User;
use App\Notifications\SolicitudActivityNotification;
use App\Services\DecanatoWorkflowService;
use App\Services\DemonstrationSignatureService;
use App\Services\InstitutionalTemplateService;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\CreatesInstitutionalTemplates;
use Tests\Feature\Coordinator\CoordinatorWorkflowTestCase;

class DemonstrationSignatureTest extends CoordinatorWorkflowTestCase
{
    use CreatesInstitutionalTemplates;

    private function setupDemo(bool $hom = false): array
    {
        $c = $this->scenario('informe_pendiente_firma');
        Notification::fake();
        $c['coordinator']->update(['password' => 'DemoPassword2026!', 'password_temporal' => false]);
        $faculty = Facultad::create(['nombre' => 'Facultad de prueba', 'activa' => true]);
        $c['career']->update(['facultad_id' => $faculty->id]);
        $secretary = User::factory()->create();
        $secretary->assignRole('secretaria');
        $secretary->carrerasSecretaria()->attach($c['career']);
        $dean = User::factory()->create(['password' => 'DemoPassword2026!', 'password_temporal' => false]);
        $dean->assignRole('decano');
        $dean->facultadesDecano()->attach($faculty);
        $procedure = $hom ? 'homologacion' : 'reconocimiento';
        $process = TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', $procedure))->firstOrFail();
        $c['solicitud']->update(['tramite_proceso_id' => $process->id, 'secretaria_id' => $hom ? $secretary->id : null, 'circuito_electronico' => $hom]);
        $template = app(InstitutionalTemplateService::class)->upload($this->docxTemplate('informe'), ['nombre' => 'Formato prueba', 'carrera_id' => $c['career']->id, 'tipo' => 'informe', 'tramite' => $procedure], $c['coordinator']->id);
        $template->update(['validado_at' => now(), 'validado_por' => $c['coordinator']->id]);
        $path = 'demo/original.pdf';
        Storage::disk('local')->put($path, "%PDF-1.4\noriginal sin firma");
        $doc = $c['solicitud']->documentosGenerados()->create(['tipo' => 'informe', 'version' => 1, 'autor_id' => $c['coordinator']->id, 'plantilla_id' => $template->id, 'contenido' => ['plantilla_provisional' => false], 'ruta_pdf' => $path, 'sha256' => hash('sha256', Storage::disk('local')->get($path))]);
        $c['solicitud']->resultado()->create(['coordinador_id' => $c['coordinator']->id, 'conclusion_general' => 'total', 'total_creditos_reconocidos' => 4, 'ruta_informe_tecnico' => $path]);
        $e = $hom ? app(DecanatoWorkflowService::class)->begin($c['coordinator'], $c['solicitud']) : null;

        Notification::fake();

        return [...$c, 'doc' => $doc->fresh(), 'dean' => $dean, 'secretary' => $secretary, 'e' => $e];
    }

    private function enable(array $c): void
    {
        config(['signatures.demo_enabled' => true, 'signatures.demo_users' => []]);
    }

    private function body(ExpedienteDocumento $doc): array
    {
        return ['current_password' => 'DemoPassword2026!', 'sha256' => $doc->sha256, 'version' => $doc->version, 'confirmar' => true];
    }

    private function url(ExpedienteDocumento $doc): string
    {
        return '/api/v1/document-signatures/'.$doc->id.'/demonstration';
    }

    public function test_disabled_by_default_and_requires_allowlisted_account(): void
    {
        $c = $this->setupDemo();
        $url = $this->url($c['doc']);
        $this->getJson($url)->assertOk()->assertJsonPath('available', false);
        $this->postJson($url, $this->body($c['doc']))->assertForbidden();
        config(['signatures.demo_enabled' => true, 'signatures.demo_users' => [$c['dean']->id]]);
        $this->postJson($url, $this->body($c['doc']))->assertForbidden();
        $this->assertNull($c['doc']->fresh()->demostracion_autorizada_at);
    }

    public function test_empty_allowlist_enables_signing_roles_but_preserves_case_permissions(): void
    {
        $c = $this->setupDemo();
        $this->enable($c);
        $service = app(DemonstrationSignatureService::class);
        $this->assertTrue($service->enabledFor($c['coordinator']->id));
        $this->assertTrue($service->enabledFor($c['dean']->id));
        $this->assertFalse($service->enabledFor($c['secretary']->id));
        $this->assertFalse($service->enabledFor($c['student']->id));
        config(['signatures.demo_users' => [$c['secretary']->id]]);
        $this->assertFalse($service->enabledFor($c['secretary']->id));
        config(['signatures.demo_users' => []]);
        $this->getJson($this->url($c['doc']))->assertOk()->assertJsonPath('available', true);
        $this->asUser($c['otherCoordinator']);
        $c['otherCoordinator']->update(['password' => 'DemoPassword2026!']);
        $this->postJson($this->url($c['doc']), $this->body($c['doc']))->assertNotFound();
        $this->assertNull($c['doc']->fresh()->demostracion_autorizada_at);
    }

    public function test_requires_password_confirmation_version_integrity_and_ownership(): void
    {
        $c = $this->setupDemo();
        $this->enable($c);
        $url = $this->url($c['doc']);
        $body = $this->body($c['doc']);
        $this->postJson($url, [...$body, 'current_password' => 'wrong'])->assertStatus(422);
        $this->postJson($url, [...$body, 'confirmar' => false])->assertStatus(422);
        $this->postJson($url, [...$body, 'sha256' => str_repeat('0', 64)])->assertStatus(409);
        $this->postJson($url, [...$body, 'version' => 2])->assertStatus(409);
        config(['signatures.demo_users' => [$c['otherCoordinator']->id]]);
        $c['otherCoordinator']->update(['password' => 'DemoPassword2026!']);
        $this->asUser($c['otherCoordinator']);
        $this->postJson($url, $body)->assertNotFound();
        $this->asUser($c['coordinator']);
        $this->enable($c);
        Storage::disk('local')->put($c['doc']->ruta_pdf, '%PDF-modificado');
        $this->postJson($url, $body)->assertStatus(409);
        $this->assertNull($c['doc']->fresh()->demostracion_autorizada_at);
    }

    public function test_recognition_completes_with_internal_test_notices_without_official_mail(): void
    {
        $c = $this->setupDemo();
        $this->enable($c);
        $this->postJson($this->url($c['doc']), $this->body($c['doc']))->assertOk()->assertJsonPath('firma_verificada', false);
        $doc = $c['doc']->fresh();
        $this->assertTrue($doc->paso_firma_completado);
        $this->assertNotNull($doc->demostracion_autorizada_at);
        foreach (['firma_verificada_at', 'firmante_id', 'ruta_firmado', 'firma_sha256', 'firma_evidencia'] as $field) {
            $this->assertNull($doc->$field);
        }
        $this->assertSame('terminado', $c['solicitud']->fresh()->ultimoHistorialEstado->estadoSolicitud->nombre);
        $this->postJson('/api/v1/document-signatures/'.$doc->id.'/challenge')->assertStatus(409);
        $notification = new SolicitudActivityNotification($c['solicitud']->id, 'resultado_oficial', 'Prueba', null, true);
        $this->assertSame(['database'], $notification->via($c['student']));
        $this->assertFalse($notification->shouldSend($c['student'], 'mail'));
        Notification::assertSentTo($c['student'], SolicitudActivityNotification::class, fn ($n) => str_starts_with($n->toArray($c['student'])['mensaje'], '[PRUEBA:'));
        Notification::assertNotSentTo($c['student'], SolicitudActivityNotification::class, fn ($n) => in_array('mail', $n->via($c['student']), true));
        $this->asUser($c['student']);
        $this->get('/api/v1/student/solicitudes/'.$c['solicitud']->id.'/informe/download')->assertOk();
        config(['signatures.demo_enabled' => false]);
        $this->assertFalse($notification->shouldSend($c['student'], 'mail'));
        $this->get('/api/v1/student/solicitudes/'.$c['solicitud']->id.'/informe/download')->assertStatus(409);
    }

    public function test_demo_email_requires_exact_test_recipient_and_is_clearly_labeled(): void
    {
        $c = $this->setupDemo();
        $this->enable($c);
        $this->postJson($this->url($c['doc']), $this->body($c['doc']))->assertOk();
        $notice = new SolicitudActivityNotification($c['solicitud']->id, 'estado_actualizado', 'Informe firmado.', null, true);
        config(['notifications.workflow_mail_enabled' => true, 'notifications.demo_mail_recipients' => ['other@example.test']]);
        $this->assertSame(['database'], $notice->via($c['student']));
        config(['notifications.demo_mail_recipients' => [strtolower($c['student']->email)]]);
        $this->assertSame(['database', 'mail'], $notice->via($c['student']));
        $this->assertStringStartsWith('[PRUEBA]', $notice->toMail($c['student'])->subject);
        $this->assertStringContainsString('sin validez oficial', $notice->toArray($c['student'])['mensaje']);
    }

    public function test_homologation_reaches_final_receipt_with_auditable_demo_steps(): void
    {
        $c = $this->setupDemo(true);
        $this->enable($c);
        $workflow = app(DecanatoWorkflowService::class);
        $this->postJson($this->url($c['doc']), $this->body($c['doc']))->assertOk();
        $workflow->sendReport($c['coordinator'], $c['solicitud']->id);
        $workflow->receiveReport($c['secretary'], $c['solicitud']->id);
        $workflow->council($c['secretary'], $c['solicitud']->id, ['resultado' => 'aprobado', 'fecha' => now()->toDateString(), 'referencia' => 'ACTA-PRUEBA']);
        $template = app(InstitutionalTemplateService::class)->upload($this->docxTemplate('resolucion'), ['nombre' => 'Resolución prueba', 'carrera_id' => $c['career']->id, 'tipo' => 'resolucion', 'tramite' => 'homologacion'], $c['secretary']->id);
        $template->update(['validado_at' => now(), 'validado_por' => $c['secretary']->id]);
        $resolution = $workflow->saveResolution($c['secretary'], $c['solicitud']->id, ['plantilla_id' => $template->id, 'numero' => 'PRUEBA-1', 'antecedentes' => 'Antecedentes de prueba', 'fundamentos' => 'Fundamentos de prueba', 'disposiciones' => 'Disposición de prueba']);
        $workflow->sendResolution($c['secretary'], $c['solicitud']->id, $c['dean']->id);
        $this->asUser($c['dean']);
        $this->postJson($this->url($resolution), $this->body($resolution))->assertOk();
        $workflow->remitFinal($c['secretary'], $c['solicitud']->id);
        $workflow->receiveFinal($c['coordinator'], $c['solicitud']->id);
        $this->assertNotNull($c['e']->fresh()->coordinador_recibido_at);
        $this->assertSame('terminado', $c['solicitud']->fresh()->ultimoHistorialEstado->estadoSolicitud->nombre);
        $this->assertSame(0, $c['solicitud']->documentosGenerados()->whereNotNull('firma_verificada_at')->count());
        Notification::assertSentTo($c['student'], SolicitudActivityNotification::class, fn ($n) => str_starts_with($n->toArray($c['student'])['mensaje'], '[PRUEBA:'));
        Notification::assertNotSentTo($c['student'], SolicitudActivityNotification::class, fn ($n) => in_array('mail', $n->via($c['student']), true));
        $this->assertDatabaseHas('movimientos_expediente', ['solicitud_id' => $c['solicitud']->id, 'tipo' => 'firma_demo']);
    }

    public function test_generated_report_can_complete_demo_and_be_sent_without_selecting_a_template(): void
    {
        $c = $this->setupDemo(true);
        $this->enable($c);
        $c['doc']->update(['plantilla_id' => null, 'contenido' => ['plantilla_provisional' => true]]);
        $this->postJson('/api/v1/document-signatures/'.$c['doc']->id.'/challenge')->assertStatus(409);
        $this->postJson($this->url($c['doc']), $this->body($c['doc']))->assertOk()->assertJsonPath('firma_verificada', false);
        app(DecanatoWorkflowService::class)->sendReport($c['coordinator'], $c['solicitud']->id);
        $this->assertSame('informe_enviado', $c['e']->fresh()->estado);
        $this->assertNull($c['doc']->fresh()->firma_verificada_at);
        $this->assertNotNull($c['doc']->fresh()->demostracion_autorizada_at);
        Notification::assertSentTo($c['student'], SolicitudActivityNotification::class, fn ($n) => str_starts_with($n->toArray($c['student'])['mensaje'], '[PRUEBA:'));
        Notification::assertNotSentTo($c['student'], SolicitudActivityNotification::class, fn ($n) => in_array('mail', $n->via($c['student']), true));
    }

    public function test_generated_recognition_report_completes_only_with_demo_enabled(): void
    {
        $c = $this->setupDemo();
        $c['doc']->update(['plantilla_id' => null, 'contenido' => ['plantilla_provisional' => true]]);
        $this->postJson($this->url($c['doc']), $this->body($c['doc']))->assertForbidden();
        $this->enable($c);
        $this->postJson($this->url($c['doc']), $this->body($c['doc']))->assertOk();
        $this->assertSame('terminado', $c['solicitud']->fresh()->ultimoHistorialEstado->estadoSolicitud->nombre);
        $this->assertNull($c['doc']->fresh()->firma_verificada_at);
    }

    public function test_demo_rejects_a_template_free_report_not_linked_to_the_analysis(): void
    {
        $c = $this->setupDemo();
        $this->enable($c);
        $c['doc']->update(['plantilla_id' => null, 'contenido' => ['plantilla_provisional' => true]]);
        $c['solicitud']->resultado->update(['ruta_informe_tecnico' => 'otro-informe.pdf']);
        $this->postJson($this->url($c['doc']), $this->body($c['doc']))->assertStatus(409);
        $this->assertNull($c['doc']->fresh()->demostracion_autorizada_at);
    }

    public function test_automatic_resolution_goes_to_faculty_dean_and_finishes_only_after_coordinator_receipt(): void
    {
        $c = $this->setupDemo(true);
        $this->enable($c);
        $workflow = app(DecanatoWorkflowService::class);
        $this->postJson($this->url($c['doc']), $this->body($c['doc']))->assertOk();
        $workflow->sendReport($c['coordinator'], $c['solicitud']->id);
        $workflow->receiveReport($c['secretary'], $c['solicitud']->id);
        $url = '/api/v1/decanato/solicitudes/'.$c['solicitud']->id;
        $this->asUser($c['coordinator']);
        $this->postJson($url.'/generar-resolucion')->assertStatus(409);
        $this->asUser($c['secretary']);
        $this->postJson($url.'/generar-resolucion')->assertOk();
        $resolution = $c['e']->documentos()->where('tipo', 'resolucion')->sole();
        $this->assertTrue($resolution->contenido['generada_automaticamente']);
        $this->assertSame($c['doc']->id, $resolution->contenido['informe_id']);
        $this->assertNull($c['e']->fresh()->consejo_resultado);
        $this->postJson($url.'/generar-resolucion')->assertOk();
        $this->assertSame(1, $c['e']->documentos()->where('tipo', 'resolucion')->count());
        $this->postJson($url.'/remitir-decano')->assertOk();
        $this->assertSame($c['dean']->id, $c['e']->fresh()->decano_id);
        $this->asUser($c['dean']);
        $this->postJson('/api/v1/document-signatures/'.$resolution->id.'/challenge')->assertStatus(409);
        $this->postJson($this->url($resolution), $this->body($resolution))->assertOk();
        $this->asUser($c['secretary']);
        $this->postJson($url.'/remitir-final')->assertOk();
        $this->assertNull($c['solicitud']->fresh()->cerrado_at);
        $this->asUser($c['student']);
        $studentUrl = '/api/v1/student/solicitudes/'.$c['solicitud']->id;
        $this->getJson($studentUrl)->assertOk()->assertJsonPath('data.estado_actual', 'decanato_documentos_remitidos')->assertJsonPath('data.resolucion', null);
        $this->get($studentUrl.'/resolucion/download')->assertStatus(409);
        $this->asUser($c['coordinator']);
        $this->postJson($url.'/recibir-final')->assertOk();
        $this->postJson($url.'/recibir-final')->assertOk();
        $this->assertNotNull($c['solicitud']->fresh()->cerrado_at);
        $this->asUser($c['student']);
        $this->getJson($studentUrl)->assertOk()->assertJsonPath('data.estado_actual', 'terminado')->assertJsonPath('data.resolucion.numero_resolucion', $resolution->contenido['numero']);
        $this->get($studentUrl.'/resolucion/download')->assertOk();
        $this->get($studentUrl.'/informe/download')->assertOk();
        Notification::assertSentTo($c['student'], SolicitudActivityNotification::class, fn ($n) => str_starts_with($n->toArray($c['student'])['mensaje'], '[PRUEBA:'));
        Notification::assertNotSentTo($c['student'], SolicitudActivityNotification::class, fn ($n) => in_array('mail', $n->via($c['student']), true));
    }

    public function test_automatic_resolution_requires_received_report_and_a_dean_from_the_faculty(): void
    {
        $c = $this->setupDemo(true);
        $this->enable($c);
        $url = '/api/v1/decanato/solicitudes/'.$c['solicitud']->id;
        $this->asUser($c['secretary']);
        $this->postJson($url.'/generar-resolucion')->assertNotFound();
        $this->asUser($c['coordinator']);
        $this->postJson($this->url($c['doc']), $this->body($c['doc']))->assertOk();
        $workflow = app(DecanatoWorkflowService::class);
        $workflow->sendReport($c['coordinator'], $c['solicitud']->id);
        $workflow->receiveReport($c['secretary'], $c['solicitud']->id);
        $this->asUser($c['secretary']);
        $this->postJson($url.'/generar-resolucion')->assertOk();
        $c['dean']->facultadesDecano()->detach();
        $this->postJson($url.'/remitir-decano')->assertUnprocessable();
        $c['dean']->facultadesDecano()->attach($c['career']->facultad_id);
        $c['solicitud']->resultado->update(['conclusion_general' => 'rechazada']);
        $this->postJson($url.'/remitir-decano')->assertStatus(409);
        $this->assertSame('resolucion_borrador', $c['e']->fresh()->estado);
    }
}
