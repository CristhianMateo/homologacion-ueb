<?php

namespace Tests\Feature;

use App\Models\DocumentSignatureRecord;
use App\Models\Facultad;
use App\Models\TramiteProceso;
use App\Models\User;
use App\Models\UserSigningCertificate;
use App\Services\DecanatoWorkflowService;
use App\Services\DemonstrationSignatureService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Coordinator\CoordinatorWorkflowTestCase;

class RegisteredCertificateTest extends CoordinatorWorkflowTestCase
{
    private function fixture(array $flags = []): array
    {
        $c = $this->scenario('informe_pendiente_firma');
        Cache::flush();
        config(['signatures.demo_enabled' => false, 'signatures.trust_roots' => '', 'signatures.crls' => '']);
        $c['coordinator']->update(['password_temporal' => false]);
        $c['solicitud']->update(['tramite_proceso_id' => TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'reconocimiento'))->firstOrFail()->id, 'documentacion_versionada' => true]);
        $directory = storage_path('framework/cache/registered-signature-'.Str::uuid());
        try {
            $process = Process::env(config('signatures.process_environment', []))->timeout(30)->run([config('signatures.python'), base_path('tests/Signing/create_fixture.py'), $directory, $c['coordinator']->cedula, ...$flags]);
            $this->assertTrue($process->successful(), $process->errorOutput());
            $p12 = file_get_contents($directory.'/test.p12');
            $pdf = file_get_contents($directory.'/original.pdf');
            $root = file_get_contents($directory.'/root.pem');
            $crl = file_get_contents($directory.'/revocations.crl');
        } finally {
            File::deleteDirectory($directory);
        }
        $path = 'informes-tecnicos/solicitud-'.$c['solicitud']->id.'-original.pdf';
        Storage::disk('local')->put($path, $pdf);
        $c['solicitud']->resultado()->create(['coordinador_id' => $c['coordinator']->id, 'conclusion_general' => 'total', 'total_creditos_reconocidos' => 4, 'ruta_informe_tecnico' => $path]);
        $doc = $c['solicitud']->documentosGenerados()->create(['tipo' => 'informe', 'version' => 1, 'autor_id' => $c['coordinator']->id, 'ruta_pdf' => $path, 'sha256' => hash('sha256', $pdf), 'contenido' => ['plantilla_provisional' => true]]);

        return [...$c, ...compact('p12', 'pdf', 'root', 'crl', 'doc')];
    }

    private function body(array $c): array
    {
        return ['certificado' => UploadedFile::fake()->createWithContent('firma.p12', $c['p12']), 'certificado_password' => 'TestPassword!', 'version' => (string) $c['doc']->version, 'sha256' => $c['doc']->sha256, 'confirmar' => '1', 'posicion' => ['pagina' => '1', 'x1' => '40', 'y1' => '50', 'x2' => '300', 'y2' => '100'], 'segunda_posicion' => ['pagina' => '1', 'x1' => '40', 'y1' => '200', 'x2' => '300', 'y2' => '250']];
    }

    public function test_each_signature_requires_file_and_only_certificate_password_and_never_stores_credentials(): void
    {
        $c = $this->fixture();
        $url = '/api/v1/document-signatures/'.$c['doc']->id.'/uploaded-certificate';
        $this->getJson($url)->assertOk()->assertJsonPath('data.version', 1);
        $this->get('/api/v1/document-signatures/'.$c['doc']->id.'/signature-source')->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->postJson($url, [...$this->body($c), 'certificado' => null])->assertUnprocessable()->assertJsonValidationErrors('certificado');
        $this->postJson($url, $this->body($c))->assertOk()->assertJsonPath('data.revocacion_verificada', false);
        $signed = $c['doc']->fresh();
        $record = DocumentSignatureRecord::sole();
        $this->assertNotNull($signed->firma_verificada_at);
        $this->assertNull($signed->demostracion_autorizada_at);
        $this->assertSame($c['pdf'], Storage::disk('local')->get($signed->ruta_pdf));
        $this->assertStringStartsWith($c['pdf'], Storage::disk('local')->get($signed->ruta_firmado));
        $this->assertTrue($record->reporte['visible_stamp']);
        $this->assertSame('sha512', $record->reporte['digest_algorithm']);
        $this->assertEquals([40, 50, 300, 100], $record->reporte['stamp_rectangle']);
        $this->assertDatabaseCount('user_signing_certificates', 0);
        $this->assertSame([], Storage::disk('local')->files('firmas'));
        $this->assertSame([], Storage::disk('local')->files('firmas-entrada'));
        $this->assertStringNotContainsString('TestPassword!', json_encode($record->toArray()));
        $this->getJson('/api/v1/signature-verifications/'.$record->verification_id)->assertOk()->assertJsonPath('data.archivo_integro', true);
        $this->get('/api/v1/signature-verifications/'.$record->verification_id)->assertOk()->assertSee('Verificación de firma electrónica')->assertDontSee($signed->ruta_firmado);
        $this->postJson($url, $this->body($c))->assertStatus(409);
        Storage::disk('local')->put($signed->ruta_firmado, '%PDF-alterado');
        $this->getJson('/api/v1/signature-verifications/'.$record->verification_id)->assertStatus(409)->assertJsonPath('data.estado', 'alterado');
    }

    public function test_different_identification_is_allowed_and_actual_certificate_holder_is_preserved(): void
    {
        $c = $this->fixture();
        $c['coordinator']->update(['cedula' => 'DIFFERENT123']);
        $this->postJson('/api/v1/document-signatures/'.$c['doc']->id.'/uploaded-certificate', $this->body($c))->assertOk();
        $record = DocumentSignatureRecord::sole();
        $this->assertSame($c['coordinator']->id, $record->user_id);
        $this->assertSame($record->reporte['certificate_details']['titular'], $record->titular);
        $this->assertNotEmpty($record->huella_sha256);
        $this->assertDatabaseCount('user_signing_certificates', 0);
    }

    public function test_bad_password_stale_version_and_invalid_position_preserve_original(): void
    {
        $c = $this->fixture();
        $url = '/api/v1/document-signatures/'.$c['doc']->id.'/uploaded-certificate';
        $this->postJson($url, [...$this->body($c), 'certificado_password' => 'incorrecta'])->assertUnprocessable()->assertJsonPath('code', 'SIGN_CERTIFICATE_OPEN_FAILED');
        $this->postJson($url, [...$this->body($c), 'version' => 2])->assertStatus(409);
        $this->postJson($url, [...$this->body($c), 'posicion' => ['pagina' => 1, 'x1' => 0, 'y1' => 0, 'x2' => 1000, 'y2' => 80]])->assertUnprocessable()->assertJsonPath('code', 'SIGN_POSITION_INVALID');
        $this->postJson($url, [...$this->body($c), 'posicion' => ['pagina' => 100, 'x1' => 40, 'y1' => 50, 'x2' => 300, 'y2' => 100]])->assertUnprocessable()->assertJsonPath('code', 'SIGN_POSITION_INVALID');
        $this->assertNull($c['doc']->fresh()->firma_verificada_at);
        $this->assertSame($c['pdf'], Storage::disk('local')->get($c['doc']->ruta_pdf));
        $this->assertDatabaseCount('document_signature_records', 0);
        $this->assertSame([], Storage::disk('local')->files('firmas-entrada'));
    }

    public function test_certificate_without_identification_can_sign_on_selected_rotated_second_page(): void
    {
        $c = $this->fixture(['--multipage', '--no-identity']);
        $position = ['pagina' => 2, 'x1' => 30, 'y1' => 120, 'x2' => 90, 'y2' => 380];
        $this->postJson('/api/v1/document-signatures/'.$c['doc']->id.'/uploaded-certificate', [...$this->body($c), 'posicion' => $position])->assertOk();
        $record = DocumentSignatureRecord::sole();
        $this->assertSame(2, $record->reporte['stamp_page']);
        $this->assertEquals([30, 120, 90, 380], $record->reporte['stamp_rectangle']);
        $this->assertTrue($record->reporte['cryptographic_valid']);
    }

    public function test_previous_saved_certificates_are_removed_without_deleting_signed_history(): void
    {
        $c = $this->fixture();
        $this->postJson('/api/v1/document-signatures/'.$c['doc']->id.'/uploaded-certificate', $this->body($c))->assertOk();
        $path = 'firmas/'.$c['coordinator']->id.'-'.str_repeat('a', 32).'.p12.enc';
        Storage::disk('local')->put($path, 'certificado cifrado anterior');
        UserSigningCertificate::create(['user_id' => $c['coordinator']->id, 'ruta_archivo' => $path, 'titular' => 'Titular anterior', 'emisor' => 'Emisor anterior', 'serial' => '1', 'huella_sha256' => str_repeat('a', 64), 'valido_desde' => now()->subDay(), 'valido_hasta' => now()->addDay(), 'registrado_at' => now()]);
        $migration = require base_path('database/migrations/2026_10_28_001900_purge_previously_stored_signing_certificates.php');
        $migration->up();
        Storage::disk('local')->assertMissing($path);
        $this->assertDatabaseCount('user_signing_certificates', 0);
        $this->getJson('/api/v1/signature-verifications/'.DocumentSignatureRecord::sole()->verification_id)->assertOk()->assertJsonPath('data.archivo_integro', true);
    }

    public function test_other_roles_and_other_coordinators_cannot_access_or_sign_document(): void
    {
        $c = $this->fixture();
        $this->asUser($c['otherCoordinator']);
        $url = '/api/v1/document-signatures/'.$c['doc']->id.'/uploaded-certificate';
        $this->getJson($url)->assertNotFound();
        $this->get('/api/v1/document-signatures/'.$c['doc']->id.'/signature-source')->assertNotFound();
        $this->postJson($url, $this->body($c))->assertNotFound();
        $this->asUser($c['student']);
        $this->postJson($url, $this->body($c))->assertForbidden();
        $this->assertNull($c['doc']->fresh()->firma_verificada_at);
    }

    public function test_known_ca_is_reported_without_claiming_revocation_was_checked(): void
    {
        $c = $this->fixture();
        Storage::disk('local')->put('trust/root.pem', $c['root']);
        config(['signatures.trust_roots' => Storage::disk('local')->path('trust/root.pem')]);
        $this->postJson('/api/v1/document-signatures/'.$c['doc']->id.'/uploaded-certificate', $this->body($c))->assertOk()->assertJsonPath('data.firma_estado', 'valida')->assertJsonPath('data.revocacion_verificada', false);
        $this->assertTrue(DocumentSignatureRecord::sole()->reporte['trust_validated']);
    }

    public function test_five_incorrect_certificate_passwords_limit_further_attempts(): void
    {
        $c = $this->fixture();
        $url = '/api/v1/document-signatures/'.$c['doc']->id.'/uploaded-certificate';
        for ($i = 0; $i < 5; $i++) {
            $this->postJson($url, [...$this->body($c), 'certificado_password' => 'incorrecta'])->assertUnprocessable();
        }
        $this->travel(61)->seconds();
        $this->postJson($url, $this->body($c))->assertStatus(429);
        $this->assertNull($c['doc']->fresh()->firma_verificada_at);
    }

    public function test_certificate_registration_endpoint_is_no_longer_available(): void
    {
        $c = $this->fixture();
        $this->postJson('/api/v1/signing-certificate', $this->body($c))->assertNotFound();
        $this->assertDatabaseCount('user_signing_certificates', 0);
    }

    private function receivedDemoFixture(): array
    {
        $c = $this->fixture();
        $faculty = Facultad::create(['nombre' => 'Facultad con informe de demostración', 'activa' => true]);
        $c['career']->update(['facultad_id' => $faculty->id]);
        $secretary = User::factory()->create(['password_temporal' => false]);
        $secretary->assignRole('secretaria');
        $secretary->carrerasSecretaria()->attach($c['career']);
        $c['solicitud']->update(['tramite_proceso_id' => TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'homologacion'))->firstOrFail()->id, 'secretaria_id' => $secretary->id, 'circuito_electronico' => true]);
        $workflow = app(DecanatoWorkflowService::class);
        $expediente = $workflow->begin($c['coordinator'], $c['solicitud']);
        config(['signatures.demo_enabled' => true, 'signatures.demo_users' => [$c['coordinator']->id]]);
        app(DemonstrationSignatureService::class)->authorize($c['coordinator'], $c['doc']->id, $c['doc']->sha256, 1);
        $workflow->sendReport($c['coordinator'], $c['solicitud']->id);
        $workflow->receiveReport($secretary, $c['solicitud']->id);
        config(['signatures.demo_enabled' => false]);

        return [...$c, ...compact('expediente', 'secretary')];
    }

    public function test_received_demo_report_exposes_real_signature_actions_and_can_be_replaced_without_losing_history(): void
    {
        $c = $this->receivedDemoFixture();
        $base = '/api/v1/coordinator/solicitudes/'.$c['solicitud']->id.'/academic-documents';
        $this->getJson($base)->assertOk()->assertJsonPath('data.0.puede_preparar_firma_real', true);
        $this->getJson('/api/v1/decanato/solicitudes/'.$c['solicitud']->id)->assertOk()->assertJsonPath('documentos.0.puede_preparar_firma_real', true);
        $url = $base.'/'.$c['doc']->id.'/prepare-real-signature';
        $newId = $this->postJson($url, ['confirmar' => true])->assertCreated()->assertJsonPath('data.version', 2)->json('data.id');
        $next = $c['solicitud']->documentosGenerados()->findOrFail($newId);
        $this->assertNull($next->firma_verificada_at);
        $this->assertNull($next->demostracion_autorizada_at);
        $this->assertNotNull($c['doc']->fresh()->demostracion_autorizada_at);
        $this->assertNotNull($c['doc']->fresh()->remitido_at);
        $this->assertSame($c['pdf'], Storage::disk('local')->get($next->ruta_pdf));
        $this->assertSame($c['pdf'], Storage::disk('local')->get($c['doc']->ruta_pdf));
        $this->assertSame('informe_pendiente_firma', $c['expediente']->fresh()->estado);
        $this->assertNull($c['expediente']->fresh()->informe_recibido_at);
        $this->assertFalse($c['expediente']->fresh()->es_demostracion);
        $this->postJson($url, ['confirmar' => true])->assertStatus(409);
        $this->assertSame(2, $c['solicitud']->documentosGenerados()->count());
        $c['doc'] = $next;
        $this->postJson('/api/v1/document-signatures/'.$next->id.'/uploaded-certificate', [...$this->body($c), 'enviar' => '1'])->assertOk()->assertJsonPath('data.enviado', true);
        $this->assertSame('informe_enviado', $c['expediente']->fresh()->estado);
        $this->assertFalse($c['expediente']->fresh()->es_demostracion);
    }

    public function test_demo_preparation_is_scoped_to_owner_and_does_not_reopen_reports_with_resolutions(): void
    {
        $c = $this->receivedDemoFixture();
        $url = '/api/v1/coordinator/solicitudes/'.$c['solicitud']->id.'/academic-documents/'.$c['doc']->id.'/prepare-real-signature';
        $this->asUser($c['otherCoordinator']);
        $this->postJson($url, ['confirmar' => true])->assertNotFound();
        $this->asUser($c['coordinator']);
        $c['solicitud']->documentosGenerados()->create(['expediente_id' => $c['expediente']->id, 'tipo' => 'resolucion', 'version' => 1, 'autor_id' => $c['secretary']->id, 'ruta_pdf' => $c['doc']->ruta_pdf, 'sha256' => $c['doc']->sha256]);
        $this->postJson($url, ['confirmar' => true])->assertStatus(409);
        $this->assertSame('informe_recibido', $c['expediente']->fresh()->estado);
        $this->assertNotNull($c['doc']->fresh()->demostracion_autorizada_at);
        $this->assertSame(1, $c['solicitud']->documentosGenerados()->where('tipo', 'informe')->count());
    }

    public function test_editing_creates_a_new_unsigned_report_that_can_be_signed_and_preserves_original(): void
    {
        $c = $this->fixture();
        $url = '/api/v1/coordinator/solicitudes/'.$c['solicitud']->id.'/academic-documents/'.$c['doc']->id.'/edit';
        $editor = $this->getJson($url)->assertOk()->assertJsonPath('data.version', 1)->json('data');
        $texts = [...$editor['textos'], 'numero' => 'UEB-EDIT-123', 'antecedentes' => 'Antecedente corregido.', 'analisis' => 'Analisis corregido.', 'conclusiones' => 'CONCLUSION EDITADA 123', 'recomendaciones' => 'Recomendacion corregida.'];
        $newId = $this->postJson($url, ['version' => 1, 'sha256' => $c['doc']->sha256, 'textos' => $texts, 'confirmar' => true])->assertCreated()->assertJsonPath('data.version', 2)->json('data.id');
        $new = $c['solicitud']->documentosGenerados()->findOrFail($newId);
        $this->assertNull($new->firma_verificada_at);
        $this->assertSame($c['pdf'], Storage::disk('local')->get($c['doc']->ruta_pdf));
        $this->assertSame($new->ruta_pdf, $c['solicitud']->resultado->fresh()->ruta_informe_tecnico);
        $bytes = Storage::disk('local')->get($new->ruta_pdf);
        $this->assertStringContainsString('CONCLUSION EDITADA 123', $bytes);
        $this->assertStringContainsString('Antecedente corregido.', $bytes);
        $this->assertSame(hash('sha256', $bytes), $new->sha256);
        $this->postJson($url, ['version' => 1, 'sha256' => $c['doc']->sha256, 'textos' => $texts, 'confirmar' => true])->assertStatus(409);
        $c['doc'] = $new;
        $this->postJson('/api/v1/document-signatures/'.$new->id.'/uploaded-certificate', $this->body($c))->assertOk();
        $this->assertSame(2, $c['solicitud']->documentosGenerados()->count());
    }

    public function test_editing_rejects_other_coordinators_signed_reports_and_stale_hashes(): void
    {
        $c = $this->fixture();
        $url = '/api/v1/coordinator/solicitudes/'.$c['solicitud']->id.'/academic-documents/'.$c['doc']->id.'/edit';
        $data = ['version' => 1, 'sha256' => str_repeat('0', 64), 'textos' => ['conclusiones' => 'Cambio no autorizado'], 'confirmar' => true];
        $this->postJson($url, $data)->assertStatus(409);
        $this->asUser($c['otherCoordinator']);
        $this->getJson($url)->assertNotFound();
        $this->postJson($url, $data)->assertNotFound();
        $this->asUser($c['coordinator']);
        $c['doc']->update(['firma_verificada_at' => now()]);
        $this->getJson($url)->assertStatus(409);
        $this->postJson($url, $data)->assertStatus(409);
        $this->assertSame($c['pdf'], Storage::disk('local')->get($c['doc']->ruta_pdf));
    }

    public function test_send_failure_rolls_back_signature_and_does_not_leave_signed_files(): void
    {
        $c = $this->fixture();
        $faculty = Facultad::create(['nombre' => 'Facultad del circuito de firma', 'activa' => true]);
        $c['career']->update(['facultad_id' => $faculty->id]);
        $secretary = User::factory()->create(['password_temporal' => false]);
        $secretary->assignRole('secretaria');
        $secretary->carrerasSecretaria()->attach($c['career']);
        $c['solicitud']->update(['tramite_proceso_id' => TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'homologacion'))->firstOrFail()->id, 'secretaria_id' => $secretary->id, 'circuito_electronico' => true]);
        $expediente = app(DecanatoWorkflowService::class)->begin($c['coordinator'], $c['solicitud']);
        $secretary->update(['cuenta_activa' => false]);
        $this->postJson('/api/v1/document-signatures/'.$c['doc']->id.'/uploaded-certificate', [...$this->body($c), 'enviar' => '1'])->assertStatus(409);
        $this->assertNull($c['doc']->fresh()->firma_verificada_at);
        $this->assertNull($c['doc']->fresh()->ruta_firmado);
        $this->assertSame('informe_pendiente_firma', $expediente->fresh()->estado);
        $this->assertDatabaseCount('document_signature_records', 0);
        $this->assertSame([], Storage::disk('local')->files('expedientes-firmados'));
        $this->assertSame([], Storage::disk('local')->files('firmas-entrada'));
    }

    public function test_uploaded_certificates_complete_homologation_without_demo_or_manual_templates(): void
    {
        $c = $this->fixture();
        $faculty = Facultad::create(['nombre' => 'Ciencias Administrativas', 'activa' => true]);
        $c['career']->update(['facultad_id' => $faculty->id]);
        $secretary = User::factory()->create(['password_temporal' => false]);
        $secretary->assignRole('secretaria');
        $secretary->carrerasSecretaria()->attach($c['career']);
        $dean = User::factory()->create(['password_temporal' => false]);
        $dean->assignRole('decano');
        $dean->facultadesDecano()->attach($faculty);
        $c['solicitud']->update(['tramite_proceso_id' => TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'homologacion'))->firstOrFail()->id, 'secretaria_id' => $secretary->id, 'circuito_electronico' => true]);
        $workflow = app(DecanatoWorkflowService::class);
        $expediente = $workflow->begin($c['coordinator'], $c['solicitud']);
        $incomplete = $this->body($c);
        unset($incomplete['segunda_posicion']);
        $this->postJson('/api/v1/document-signatures/'.$c['doc']->id.'/uploaded-certificate', [...$incomplete, 'enviar' => '1'])->assertUnprocessable()->assertJsonValidationErrors('segunda_posicion');
        $overlap = $this->body($c);
        $overlap['segunda_posicion'] = $overlap['posicion'];
        $this->postJson('/api/v1/document-signatures/'.$c['doc']->id.'/uploaded-certificate', [...$overlap, 'enviar' => '1'])->assertUnprocessable()->assertJsonPath('code', 'SIGN_POSITION_INVALID');
        $this->assertNull($c['doc']->fresh()->firma_verificada_at);
        $this->postJson('/api/v1/document-signatures/'.$c['doc']->id.'/uploaded-certificate', [...$this->body($c), 'enviar' => '1'])->assertOk()->assertJsonPath('data.enviado', true);
        $this->assertSame('informe_enviado', $expediente->fresh()->estado);
        $signed = $c['doc']->fresh();
        $this->assertSame(2, $signed->firma_evidencia['signature_count']);
        $this->asUser($secretary);
        $received = $this->get('/api/v1/secretary/solicitudes/'.$c['solicitud']->id.'/files/informe')->assertOk()->streamedContent();
        $this->assertSame(Storage::disk('local')->get($signed->ruta_firmado), $received);
        $this->assertNotSame($c['pdf'], $received);
        $this->asUser($c['coordinator']);
        $workflow->receiveReport($secretary, $c['solicitud']->id);
        $resolution = $workflow->generateResolution($secretary, $c['solicitud']->id);
        $workflow->sendResolution($secretary, $c['solicitud']->id);
        $directory = storage_path('framework/cache/dean-certificate-'.Str::uuid());
        try {
            $process = Process::env(config('signatures.process_environment', []))->timeout(30)->run([config('signatures.python'), base_path('tests/Signing/create_fixture.py'), $directory, $dean->cedula]);
            $this->assertTrue($process->successful(), $process->errorOutput());
            $deanP12 = file_get_contents($directory.'/test.p12');
        } finally {
            File::deleteDirectory($directory);
        }
        $this->asUser($dean);
        $this->postJson('/api/v1/document-signatures/'.$resolution->id.'/uploaded-certificate', ['certificado_password' => 'TestPassword!', 'version' => $resolution->version, 'sha256' => $resolution->sha256, 'confirmar' => true, 'certificado' => UploadedFile::fake()->createWithContent('decano.p12', $deanP12), 'posicion' => ['pagina' => 1, 'x1' => 40, 'y1' => 50, 'x2' => 300, 'y2' => 100]])->assertOk();
        $workflow->remitFinal($secretary, $c['solicitud']->id);
        $this->assertNull($c['solicitud']->fresh()->cerrado_at);
        $workflow->receiveFinal($c['coordinator'], $c['solicitud']->id);
        $this->assertSame('terminado', $c['solicitud']->fresh()->ultimoHistorialEstado->estadoSolicitud->nombre);
        $this->assertFalse($expediente->fresh()->es_demostracion);
        $this->assertSame(2, DocumentSignatureRecord::count());
        $this->assertSame(0, $c['solicitud']->documentosGenerados()->whereNotNull('demostracion_autorizada_at')->count());
        $this->asUser($c['student']);
        $this->get('/api/v1/student/solicitudes/'.$c['solicitud']->id.'/resolucion/download')->assertOk();
        $this->get('/api/v1/student/solicitudes/'.$c['solicitud']->id.'/informe/download')->assertOk();
    }
}
