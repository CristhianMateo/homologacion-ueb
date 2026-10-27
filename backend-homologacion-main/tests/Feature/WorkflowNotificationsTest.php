<?php

namespace Tests\Feature;

use App\Contracts\SignedPdfVerifier;
use App\Models\Facultad;
use App\Models\TramiteProceso;
use App\Models\User;
use App\Notifications\SolicitudActivityNotification;
use App\Services\DecanatoWorkflowService;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Coordinator\CoordinatorWorkflowTestCase;

class WorkflowNotificationsTest extends CoordinatorWorkflowTestCase
{
    public function test_mail_transport_acceptance_is_recorded_as_simulated_in_local_tests(): void
    {
        $c = $this->scenario();
        config(['mail.default' => 'array', 'notifications.workflow_mail_enabled' => true]);
        $notice = new SolicitudActivityNotification($c['solicitud']->id, 'recepcion', 'Recepción confirmada de prueba', 'decanato/'.$c['solicitud']->id, true);
        $c['coordinator']->notify($notice);
        $this->assertDatabaseHas('notification_delivery_logs', ['user_id' => $c['coordinator']->id, 'channel' => 'mail', 'status' => 'simulado']);
        $this->assertSame(1, $c['coordinator']->notifications()->count());
    }

    private function prepared(): array
    {
        $c = $this->scenario('revisado');
        Notification::fake();
        $faculty = Facultad::create(['nombre' => 'Facultad avisos', 'activa' => true]);
        $c['career']->update(['facultad_id' => $faculty->id]);
        $secretary = User::factory()->create();
        $secretary->assignRole('secretaria');
        $secretary->carrerasSecretaria()->attach($c['career']);
        $process = TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'homologacion'))->firstOrFail();
        $s = $c['solicitud'];
        $s->update(['circuito_electronico' => true, 'secretaria_id' => $secretary->id, 'tramite_proceso_id' => $process->id]);
        $s->resultado()->create(['coordinador_id' => $c['coordinator']->id, 'conclusion_general' => 'total', 'total_creditos_reconocidos' => 4, 'ruta_informe_tecnico' => 'report.pdf']);
        Storage::disk('local')->put('report.pdf', '%PDF-1.4 test');
        $e = app(DecanatoWorkflowService::class)->begin($c['coordinator'], $s);
        $doc = $e->documentos()->firstOrFail();
        Storage::disk('local')->put('firmas-entrada/test.pdf', '%PDF-1.4 signed-test-only');
        $this->app->bind(SignedPdfVerifier::class, fn () => new class implements SignedPdfVerifier
        {
            public function verify(string $signedPath, string $originalPath, User $expectedSigner): array
            {
                return ['certificate_fingerprint' => 'TEST-ONLY', 'signed_at' => now()->toISOString(), 'verified_hash' => hash_file('sha256', $signedPath), 'provider' => 'test-double'];
            }
        });
        app(DecanatoWorkflowService::class)->acceptSignedPdf($c['coordinator'], $doc->id, 'firmas-entrada/test.pdf');

        return [...$c, 'secretary' => $secretary, 'expediente' => $e];
    }

    public function test_send_and_receive_notify_the_right_users_once_without_approval(): void
    {
        $c = $this->prepared();
        $base = '/api/v1/decanato/solicitudes/'.$c['solicitud']->id;
        $this->postJson($base.'/remitir-informe')->assertOk();
        Notification::assertSentTo($c['secretary'], SolicitudActivityNotification::class, fn ($n) => $n->event === 'informe_enviado' && $n->forceMail);
        $this->asUser($c['secretary']);
        $this->postJson($base.'/recibir-informe')->assertOk();
        Notification::assertSentTo($c['coordinator'], SolicitudActivityNotification::class, fn ($n) => $n->event === 'informe_recibido');
        Notification::assertSentTo($c['student'], SolicitudActivityNotification::class, fn ($n) => str_contains($n->message, 'confirmó la recepción'));
        $count = Notification::sent($c['coordinator'], SolicitudActivityNotification::class)->count();
        $this->postJson($base.'/recibir-informe')->assertOk();
        $this->assertSame($count, Notification::sent($c['coordinator'], SolicitudActivityNotification::class)->count());
        Notification::assertNotSentTo($c['student'], SolicitudActivityNotification::class, fn ($n) => $n->event === 'resultado_oficial');
    }

    public function test_returning_report_requires_a_new_signed_version_and_preserves_history(): void
    {
        $c = $this->prepared();
        $base = '/api/v1/decanato/solicitudes/'.$c['solicitud']->id;
        $this->postJson($base.'/remitir-informe')->assertOk();
        $this->asUser($c['secretary']);
        $this->postJson($base.'/devolver-informe', ['motivo' => 'Corregir el informe técnico'])->assertOk();
        $this->assertSame(2, $c['expediente']->fresh()->informe_version_minima);
        $this->asUser($c['coordinator']);
        $this->postJson($base.'/remitir-informe')->assertStatus(409);
        $this->assertNotNull($c['expediente']->documentos()->firstOrFail()->firma_verificada_at);
    }

    public function test_notification_api_never_returns_another_users_messages(): void
    {
        $c = $this->scenario();
        $notification = $c['otherCoordinator']->notifications()->create(['id' => (string) Str::uuid(), 'type' => SolicitudActivityNotification::class, 'data' => ['solicitud_id' => $c['otherSolicitud']->id, 'evento' => 'test', 'mensaje' => 'Mensaje privado', 'url' => 'decanato/'.$c['otherSolicitud']->id]]);
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(0, 'data');
        $this->patchJson('/api/v1/notifications/'.$notification->id.'/leer')->assertNotFound();
        $this->asUser($c['otherCoordinator']);
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(1, 'data');
        $this->patchJson('/api/v1/notifications/'.$notification->id.'/leer')->assertOk();
    }
}
