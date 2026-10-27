<?php

namespace Tests\Feature;

use App\Models\Facultad;
use App\Models\FirmaEcRequest;
use App\Models\InstitutionalTemplate;
use App\Models\TramiteProceso;
use App\Models\User;
use App\Services\FirmaEcConfiguration;
use App\Services\PyHankoSignedPdfVerifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Feature\Coordinator\CoordinatorWorkflowTestCase;

class FirmaEcTest extends CoordinatorWorkflowTestCase
{
    private function prepared(): array
    {
        $c = $this->scenario('revisado');
        Notification::fake();
        Http::preventStrayRequests();
        $c['coordinator']->update(['cedula' => 'PASSPORT001', 'password' => 'Account2026!', 'password_temporal' => false]);
        $c['solicitud']->update(['tramite_proceso_id' => TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'reconocimiento'))->firstOrFail()->id]);
        $template = InstitutionalTemplate::create(['nombre' => 'Formato validado', 'tipo' => 'informe', 'tramite' => 'reconocimiento', 'carrera_id' => $c['career']->id, 'version' => 1, 'ruta' => 'formato.docx', 'variables' => [], 'sha256' => str_repeat('a', 64), 'validado_at' => now(), 'validado_por' => $c['coordinator']->id, 'creado_por' => $c['coordinator']->id]);
        Storage::disk('local')->put('report.pdf', '%PDF-original-pendiente-de-firma');
        $doc = $c['solicitud']->documentosGenerados()->create(['tipo' => 'informe', 'version' => 1, 'autor_id' => $c['coordinator']->id, 'plantilla_id' => $template->id, 'contenido' => ['plantilla_provisional' => false], 'ruta_pdf' => 'report.pdf', 'sha256' => hash('sha256', '%PDF-original-pendiente-de-firma')]);
        config(['app.url' => 'https://homologacion.example.test', 'signatures.firmaec' => ['enabled' => true, 'mode' => 'descentralizada', 'environment' => 'pruebas', 'service_url' => 'https://firmaec.example.test/servicio', 'api_url' => 'https://firmaec.example.test/api', 'system' => 'homologacion_ueb', 'api_key' => 'outbound-secret-for-ueba-test', 'callback_key' => 'callback-secret-for-ueba-test']]);

        return [...$c, 'doc' => $doc, 'url' => '/api/v1/document-signatures/'.$doc->id.'/firmaec'];
    }

    private function start(array $c): FirmaEcRequest
    {
        $claims = ['sistema' => 'homologacion_ueb', 'cedula' => 'PASSPORT001', 'exp' => now()->addMinutes(5)->timestamp, 'ids' => '1'];
        $payload = rtrim(strtr(base64_encode(json_encode($claims)), '+/', '-_'), '=');
        Http::fake(['https://firmaec.example.test/servicio/documentos' => Http::response('eyJhbGciOiJIUzUxMiJ9.'.$payload.'.test-signature', 201, ['Content-Type' => 'text/plain'])]);
        $response = $this->postJson($c['url'], ['current_password' => 'Account2026!', 'confirmar' => true])->assertCreated()->assertJsonPath('data.documento', $c['doc']->id);

        return FirmaEcRequest::findOrFail($response->json('data.id'));
    }

    private function receipt(FirmaEcRequest $attempt, string $bytes): array
    {
        return ['cedula' => 'PASSPORT001', 'nombreDocumento' => $attempt->remote_name, 'archivo' => base64_encode($bytes), 'firmasValidas' => true, 'integridadDocumento' => true, 'error' => 'null', 'certificado' => [['cedula' => 'PASSPORT001', 'serial' => '2', 'certificadoVigente' => true, 'integridadFirma' => true, 'certificadoDigitalValido' => true, 'fechaRevocado' => '']]];
    }

    private function postReceipt(array $receipt): TestResponse
    {
        return $this->postJson('/api/v1/firmaec/grabar_archivos_firmados', $receipt, ['X-API-KEY' => 'callback-secret-for-ueba-test']);
    }

    public function test_prepares_exact_version_and_protocol_without_exposing_api_credentials(): void
    {
        $c = $this->prepared();
        $attempt = $this->start($c);
        parse_str(parse_url($attempt->launch_url, PHP_URL_QUERY), $parameters);
        $this->assertSame('https://firmaec.example.test/api', $parameters['url']);
        $this->assertSame('true', $parameters['pre']);
        $this->assertStringStartsWith('firmaec://homologacion_ueb/firmar?', $attempt->launch_url);
        $this->assertStringNotContainsString('outbound-secret', $attempt->launch_url);
        Http::assertSent(fn ($request) => $request->hasHeader('X-API-KEY', 'outbound-secret-for-ueba-test') && $request['cedula'] === 'PASSPORT001' && $request['documentos'][0]['nombre'] === $attempt->remote_name && base64_decode($request['documentos'][0]['documento']) === '%PDF-original-pendiente-de-firma');
        $this->getJson($c['url'])->assertOk()->assertJsonPath('data.attempt.status', 'pending');
        $this->assertStringNotContainsString('firmaec://', DB::table('firma_ec_requests')->where('id', $attempt->id)->value('launch_url'));
        $this->assertNull($c['doc']->fresh()->firma_verificada_at);
    }

    public function test_requires_role_scope_password_and_confirmation_before_sending(): void
    {
        $c = $this->prepared();
        $this->postJson($c['url'], ['current_password' => 'wrong', 'confirmar' => true])->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->postJson($c['url'], ['current_password' => 'Account2026!'])->assertUnprocessable()->assertJsonValidationErrors('confirmar');
        $this->asUser($c['otherCoordinator']);
        $this->postJson($c['url'], ['current_password' => 'password', 'confirmar' => true])->assertNotFound();
        $this->asUser($c['student']);
        $this->getJson($c['url'])->assertForbidden();
        $this->postJson($c['url'], ['current_password' => 'password', 'confirmar' => true])->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_disabled_service_and_rejected_remote_credentials_do_not_create_attempts(): void
    {
        $c = $this->prepared();
        config(['signatures.firmaec.enabled' => false]);
        $this->postJson($c['url'], ['current_password' => 'Account2026!', 'confirmar' => true])->assertStatus(503);
        Http::assertNothingSent();
        config(['signatures.firmaec.enabled' => true]);
        Http::fake(['https://firmaec.example.test/servicio/documentos' => Http::response('sensitive remote response', 403)]);
        $response = $this->postJson($c['url'], ['current_password' => 'Account2026!', 'confirmar' => true])->assertStatus(502)->assertJsonPath('code', 'FIRMAEC_ACCESS_DENIED');
        $this->assertStringNotContainsString('sensitive remote response', $response->getContent());
        $this->assertDatabaseCount('firma_ec_requests', 0);
        Http::assertSentCount(1);
    }

    public function test_callback_rejects_forged_authentication_without_changing_attempt(): void
    {
        $c = $this->prepared();
        $attempt = $this->start($c);
        $this->postJson('/api/v1/firmaec/grabar_archivos_firmados', $this->receipt($attempt, '%PDF-forged'), ['X-API-KEY' => 'wrong'])->assertUnauthorized();
        $this->assertSame('pending', $attempt->fresh()->status);
        $this->assertNull($c['doc']->fresh()->firma_verificada_at);
        Http::assertSentCount(1);
    }

    public function test_restarting_invalidates_the_previous_attempt_and_returns_the_new_pending_one(): void
    {
        $c = $this->prepared();
        $this->freezeTime();
        $old = $this->start($c);
        $new = $this->start($c);
        $this->assertSame('cancelled', $old->fresh()->status);
        $this->getJson($c['url'])->assertOk()->assertJsonPath('data.attempt.id', $new->id)->assertJsonPath('data.attempt.status', 'pending');
        $this->postReceipt($this->receipt($old, '%PDF-old-attempt'))->assertConflict();
        $this->assertSame('pending', $new->fresh()->status);
        $this->assertNull($c['doc']->fresh()->firma_verificada_at);
        Http::assertSentCount(1);
    }

    public function test_changing_the_service_configuration_invalidates_pending_return(): void
    {
        $c = $this->prepared();
        $attempt = $this->start($c);
        config(['signatures.firmaec.api_url' => 'https://changed.example.test/api']);
        $this->postReceipt($this->receipt($attempt, '%PDF-old-configuration'))->assertConflict();
        $this->assertNull($c['doc']->fresh()->firma_verificada_at);
        $this->assertSame('failed', $attempt->fresh()->status);
        Http::assertSentCount(1);
    }

    public function test_cancelled_and_expired_attempts_never_advance_workflow(): void
    {
        $c = $this->prepared();
        $attempt = $this->start($c);
        $this->deleteJson($c['url'].'/'.$attempt->id)->assertOk();
        $this->postReceipt($this->receipt($attempt, '%PDF-cancelled'))->assertConflict();
        $this->assertSame('cancelled', $attempt->fresh()->status);
        $this->travel(61)->seconds();
        $attempt = $this->start($c);
        $this->travel(301)->seconds();
        $this->getJson($c['url'])->assertOk()->assertJsonPath('data.attempt.status', 'expired')->assertJsonPath('data.attempt.launch_url', null);
        $this->postReceipt($this->receipt($attempt, '%PDF-expired'))->assertConflict();
        $this->assertNull($c['doc']->fresh()->firma_verificada_at);
        $this->assertDatabaseCount('firma_ec_requests', 2);
        Http::assertSentCount(1);
    }

    #[TestWith(['version'])]
    #[TestWith(['identity'])]
    #[TestWith(['assignment'])]
    public function test_changed_version_identity_or_assignment_invalidates_return(string $change): void
    {
        $c = $this->prepared();
        $attempt = $this->start($c);
        if ($change === 'version') {
            $c['doc']->replicate()->fill(['version' => 2])->save();
        } elseif ($change === 'identity') {
            $c['coordinator']->update(['cedula' => 'OTHERPERSON']);
        } else {
            $c['solicitud']->update(['coordinador_id' => $c['otherCoordinator']->id]);
        }
        $response = $this->postReceipt($this->receipt($attempt, '%PDF-replaced'));
        $this->assertContains($response->status(), [404, 409]);
        $this->assertNull($c['doc']->fresh()->firma_verificada_at);
        $this->assertSame('failed', $attempt->fresh()->status);
        Http::assertSentCount(1);
    }

    #[TestWith(['success'])]
    #[TestWith(['wrong_serial'])]
    #[TestWith(['invalid_certificate'])]
    #[TestWith(['dean'])]
    public function test_real_cryptography_and_authenticated_receipt_complete_recognition_once(string $case): void
    {
        $c = $this->prepared();
        if ($case === 'dean') {
            $faculty = Facultad::create(['nombre' => 'Facultad de prueba FirmaEC', 'activa' => true]);
            $c['career']->update(['facultad_id' => $faculty->id]);
            $c['coordinator']->update(['cedula' => 'OTHERPERSON']);
            $dean = User::factory()->create(['cedula' => 'PASSPORT001', 'password' => 'Account2026!', 'password_temporal' => false]);
            $dean->assignRole('decano');
            $dean->facultadesDecano()->attach($faculty);
            $secretary = User::factory()->create();
            $secretary->assignRole('secretaria');
            $c['solicitud']->update(['tramite_proceso_id' => TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'homologacion'))->firstOrFail()->id, 'secretaria_id' => $secretary->id, 'circuito_electronico' => true]);
            $expediente = $c['solicitud']->decanatoExpediente()->create(['facultad_id' => $faculty->id, 'secretaria_id' => $secretary->id, 'decano_id' => $dean->id, 'estado' => 'resolucion_enviada']);
            $c['doc']->plantilla->update(['tipo' => 'resolucion', 'tramite' => 'homologacion']);
            $c['doc']->update(['tipo' => 'resolucion', 'expediente_id' => $expediente->id]);
            $c['coordinator'] = $dean;
            $this->asUser($dean);
        }
        $directory = storage_path('framework/cache/firmaec-test-'.Str::uuid());
        try {
            $result = Process::timeout(30)->run([config('signatures.python'), base_path('tests/Signing/create_fixture.py'), $directory, 'PASSPORT001', '--lazzate']);
            $this->assertTrue($result->successful(), $result->errorOutput());
            Storage::disk('local')->put('report.pdf', file_get_contents($directory.'/original.pdf'));
            $c['doc']->update(['sha256' => hash_file('sha256', $directory.'/original.pdf')]);
            config(['signatures.enabled' => true, 'signatures.trust_roots' => $directory.'/root.pem', 'signatures.crls' => $directory.'/revocations.crl']);
            app(PyHankoSignedPdfVerifier::class)->execute(['action' => 'sign', 'original' => $directory.'/original.pdf', 'output' => $directory.'/signed.pdf', 'identity' => 'PASSPORT001', 'certificate' => base64_encode(file_get_contents($directory.'/test.p12')), 'password' => 'TestPassword!']);
            config(['signatures.enabled' => false, 'signatures.trust_roots' => '', 'signatures.crls' => '']);
            $attempt = $this->start($c);
            $receipt = $this->receipt($attempt, file_get_contents($directory.'/signed.pdf'));
            if (! in_array($case, ['success', 'dean'], true)) {
                if ($case === 'wrong_serial') {
                    $receipt['certificado'][0]['serial'] = '3';
                } else {
                    $receipt['certificado'][0]['certificadoVigente'] = false;
                }
                $this->postReceipt($receipt)->assertUnprocessable();
                $this->assertNull($c['doc']->fresh()->firma_verificada_at);
                $this->assertSame('failed', $attempt->fresh()->status);
                $this->assertSame([], Storage::disk('local')->files('firmas-entrada'));
                Http::assertSentCount(1);

                return;
            }
            $this->postReceipt($receipt)->assertOk()->assertContent('OK');
            $doc = $c['doc']->fresh();
            $this->assertNotNull($doc->firma_verificada_at);
            $this->assertSame($c['coordinator']->id, $doc->firmante_id);
            $this->assertSame('FirmaEC-institutional-service+pyHanko', $doc->firma_evidencia['provider']);
            $this->assertTrue($doc->firma_evidencia['trust_validated']);
            if ($case === 'dean') {
                $this->assertSame('resolucion_firmada', $c['solicitud']->decanatoExpediente()->firstOrFail()->estado);
            } else {
                $this->assertSame('terminado', $c['solicitud']->fresh()->ultimoHistorialEstado->estadoSolicitud->nombre);
            }
            $this->assertSame(hash_file('sha256', $directory.'/signed.pdf'), $doc->firma_sha256);
            $this->postReceipt($receipt)->assertOk()->assertContent('OK');
            $this->assertSame(1, DB::table('movimientos_expediente')->where('solicitud_id', $c['solicitud']->id)->count());
            $this->assertSame('completed', $attempt->fresh()->status);
            $this->getJson($c['url'])->assertOk()->assertJsonPath('data.attempt.launch_url', null);
            if ($case === 'success') {
                $this->asUser($c['student']);
                $bytes = $this->get('/api/v1/student/solicitudes/'.$c['solicitud']->id.'/informe/download')->assertOk()->streamedContent();
                $this->assertSame($doc->firma_sha256, hash('sha256', $bytes));
            }
            Http::assertSentCount(1);
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function test_unsigned_pdf_is_rejected_even_when_callback_claims_success(): void
    {
        $c = $this->prepared();
        $attempt = $this->start($c);
        $this->postReceipt($this->receipt($attempt, '%PDF-forged'))->assertUnprocessable();
        $this->assertNull($c['doc']->fresh()->firma_verificada_at);
        $this->assertSame('failed', $attempt->fresh()->status);
        $this->assertSame('SIGN_PDF_INTEGRITY', $attempt->fresh()->error_code);
        $this->assertSame([], Storage::disk('local')->files('firmas-entrada'));
        Http::assertSentCount(1);
    }

    public function test_admin_settings_are_encrypted_and_blank_keys_preserve_existing_credentials(): void
    {
        $this->prepared();
        $admin = User::factory()->create(['password' => 'AdminAccount2026!']);
        $admin->assignRole('administrador');
        $this->getJson('/api/v1/admin/firmaec-configuration')->assertForbidden();
        $this->asUser($admin);
        $settings = [...config('signatures.firmaec'), 'confirmar' => true, 'current_password' => 'AdminAccount2026!', 'api_key' => 'saved-outbound-key-never-exposed', 'callback_key' => 'saved-callback-key-never-exposed'];
        $response = $this->postJson('/api/v1/admin/firmaec-configuration', $settings)->assertOk()->assertJsonPath('data.available', true);
        $this->assertStringNotContainsString('saved-outbound-key', $response->getContent());
        $this->assertStringNotContainsString('saved-callback-key', Storage::disk('local')->get('signatures/firmaec/configuration.enc'));
        $this->postJson('/api/v1/admin/firmaec-configuration', [...$settings, 'api_key' => null, 'callback_key' => null])->assertOk();
        $this->assertSame('saved-outbound-key-never-exposed', app(FirmaEcConfiguration::class)->read()['api_key']);
        $this->assertSame('saved-callback-key-never-exposed', app(FirmaEcConfiguration::class)->read()['callback_key']);
        $this->getJson('/api/v1/admin/firmaec-configuration')->assertOk()->assertJsonPath('data.api_key_configured', true);
        Http::assertNothingSent();
    }

    public function test_unsafe_settings_and_missing_public_callback_cannot_enable_signing(): void
    {
        $this->prepared();
        $admin = User::factory()->create(['password' => 'AdminAccount2026!']);
        $admin->assignRole('administrador');
        $this->asUser($admin);
        $settings = [...config('signatures.firmaec'), 'confirmar' => true, 'current_password' => 'AdminAccount2026!'];
        $this->postJson('/api/v1/admin/firmaec-configuration', [...$settings, 'service_url' => 'http://insecure.example.test/servicio'])->assertUnprocessable()->assertJsonValidationErrors('service_url');
        $this->postJson('/api/v1/admin/firmaec-configuration', [...$settings, 'callback_key' => $settings['api_key']])->assertUnprocessable()->assertJsonValidationErrors('callback_key');
        config(['app.url' => 'http://127.0.0.1:8000']);
        $this->getJson('/api/v1/admin/firmaec-configuration')->assertOk()->assertJsonPath('data.available', false)->assertJsonPath('data.callback_https', false);
        Http::assertNothingSent();
    }
}
