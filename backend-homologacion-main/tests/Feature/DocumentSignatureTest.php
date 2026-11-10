<?php

namespace Tests\Feature;

use App\Models\ExpedienteDocumento;
use App\Models\Facultad;
use App\Models\InstitutionalTemplate;
use App\Models\TramiteProceso;
use App\Models\User;
use App\Notifications\SolicitudActivityNotification;
use App\Services\InstitutionalTemplateService;
use App\Services\PyHankoSignedPdfVerifier;
use App\Services\SignatureTrustService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CreatesInstitutionalTemplates;
use Tests\Feature\Coordinator\CoordinatorWorkflowTestCase;

class DocumentSignatureTest extends CoordinatorWorkflowTestCase
{
    use CreatesInstitutionalTemplates;

    private function template(array $c, string $type, string $procedure): InstitutionalTemplate
    {
        $t = app(InstitutionalTemplateService::class)->upload($this->docxTemplate($type), ['nombre' => 'Formato de prueba de firma', 'carrera_id' => $c['career']->id, 'tipo' => $type, 'tramite' => $procedure], $c['coordinator']->id);
        $t->update(['validado_at' => now(), 'validado_por' => $c['coordinator']->id]);

        return $t;
    }

    private function signDocument(User $user, int $documentId, bool $spaces = false, bool $lazzate = false): void
    {
        $python = config('signatures.python');
        $this->assertFileExists($python, 'Instale requirements-signing.txt antes de ejecutar esta prueba de integración.');
        $directory = storage_path('framework/cache/signature-test-'.Str::uuid());
        try {
            $result = Process::timeout(30)->run([$python, base_path('tests/Signing/create_fixture.py'), $directory, $user->cedula, ...($spaces ? ['--spaces'] : []), ...($lazzate ? ['--lazzate'] : [])]);
            $this->assertTrue($result->successful(), $result->errorOutput());
            config(['signatures.enabled' => true, 'signatures.trust_roots' => $directory.'/root.pem', 'signatures.crls' => $directory.'/revocations.crl']);
            $this->asUser($user);
            $challenge = $this->postJson('/api/v1/document-signatures/'.$documentId.'/challenge')->assertOk()->assertJsonPath('firmante.email', $user->email)->json('challenge');
            $body = ['challenge' => $challenge, 'current_password' => $spaces ? ' Account2026! ' : 'Account2026!', 'certificado_password' => $spaces ? ' TestPassword! ' : 'TestPassword!', 'confirmar' => true, 'certificado' => UploadedFile::fake()->createWithContent('test.p12', file_get_contents($directory.'/test.p12'))];
            $this->postJson('/api/v1/document-signatures/'.$documentId, [...$body, 'current_password' => 'wrong'])->assertUnprocessable()->assertJsonValidationErrors('current_password');
            $this->postJson('/api/v1/document-signatures/'.$documentId, $body)->assertOk();
            $this->postJson('/api/v1/document-signatures/'.$documentId.'/challenge')->assertStatus(409);
            $doc = ExpedienteDocumento::findOrFail($documentId);
            $this->assertNotNull($doc->firma_verificada_at);
            $this->assertSame($user->id, $doc->firmante_id);
            $this->assertStringContainsString('pyHanko', $doc->firma_evidencia['provider']);
            $this->assertSame($doc->firma_sha256, hash('sha256', Storage::disk('local')->get($doc->ruta_firmado)));
            $this->travel(61)->seconds();
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function test_recognition_is_signed_through_http_and_student_gets_only_verified_file(): void
    {
        $c = $this->scenario('revisado');
        Notification::fake();
        $c['coordinator']->update(['cedula' => 'PASSPORT001', 'tipo_identificacion' => 'pasaporte', 'password' => 'Account2026!']);
        $c['solicitud']->resultado()->create(['coordinador_id' => $c['coordinator']->id, 'conclusion_general' => 'parcial', 'total_creditos_reconocidos' => 4]);
        $template = $this->template($c, 'informe', 'reconocimiento');
        $url = '/api/v1/coordinator/solicitudes/'.$c['solicitud']->id.'/academic-documents';
        $id = $this->postJson($url, ['tipo' => 'informe', 'plantilla_id' => $template->id, 'textos' => ['conclusiones' => 'Conclusión de prueba'], 'confirmar' => true])->assertCreated()->json('data.id');
        $this->asUser($c['student']);
        $this->getJson('/api/v1/student/solicitudes/'.$c['solicitud']->id.'/informe/download')->assertStatus(409);
        $this->signDocument($c['coordinator']->refresh(), $id);
        $this->assertSame('terminado', $c['solicitud']->fresh()->ultimoHistorialEstado->estadoSolicitud->nombre);
        $this->asUser($c['student']);
        $bytes = $this->get('/api/v1/student/solicitudes/'.$c['solicitud']->id.'/informe/download')->assertOk()->streamedContent();
        $this->assertSame(ExpedienteDocumento::findOrFail($id)->firma_sha256, hash('sha256', $bytes));
        $this->asUser($c['coordinator']);
        $this->postJson($url, ['tipo' => 'informe', 'plantilla_id' => $template->id, 'textos' => ['conclusiones' => 'Corrección en una nueva versión'], 'confirmar' => true])->assertCreated()->assertJsonPath('data.version', 2)->assertJsonPath('data.firma_verificada_at', null);
        $this->assertSame(hash('sha256', $bytes), ExpedienteDocumento::findOrFail($id)->firma_sha256);
        $this->asUser($c['student']);
        $this->getJson('/api/v1/student/solicitudes/'.$c['solicitud']->id.'/informe/download')->assertStatus(409);
    }

    #[TestWith(['homologacion'])]
    #[TestWith(['reconocimiento'])]
    public function test_institutional_process_runs_both_real_signatures_and_final_remission(string $procedure): void
    {
        $c = $this->scenario('revisado');
        Notification::fake();
        $c['coordinator']->update(['cedula' => 'PASSPORT001', 'tipo_identificacion' => 'pasaporte', 'password' => 'Account2026!']);
        $faculty = Facultad::create(['nombre' => 'Facultad firma integrada', 'activa' => true]);
        $c['career']->update(['facultad_id' => $faculty->id]);
        $secretary = User::factory()->create();
        $secretary->assignRole('secretaria');
        $secretary->carrerasSecretaria()->attach($c['career']);
        $dean = User::factory()->create(['cedula' => 'DEANPASS001', 'tipo_identificacion' => 'pasaporte', 'password' => 'Account2026!']);
        $dean->assignRole('decano');
        $dean->facultadesDecano()->attach($faculty);
        $process = TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', $procedure))->firstOrFail();
        $s = $c['solicitud'];
        $s->update(['tramite_proceso_id' => $process->id, 'secretaria_id' => $secretary->id, 'circuito_electronico' => true]);
        $s->resultado()->create(['coordinador_id' => $c['coordinator']->id, 'conclusion_general' => 'parcial', 'total_creditos_reconocidos' => 4]);
        $template = $this->template($c, 'informe', $procedure);
        $report = $this->postJson('/api/v1/coordinator/solicitudes/'.$s->id.'/academic-documents', ['tipo' => 'informe', 'plantilla_id' => $template->id, 'textos' => ['conclusiones' => 'Conclusión para Consejo'], 'confirmar' => true])->assertCreated()->json('data.id');
        $this->signDocument($c['coordinator']->refresh(), $report);
        $base = '/api/v1/decanato/solicitudes/'.$s->id;
        $this->postJson($base.'/remitir-informe')->assertOk();
        $this->asUser($secretary);
        $this->postJson($base.'/recibir-informe')->assertOk();
        $this->postJson($base.'/consejo', ['resultado' => 'aprobado', 'fecha' => now()->toDateString(), 'referencia' => 'Consejo de prueba 001'])->assertOk();
        $resolutionTemplate = $this->template($c, 'resolucion', $procedure);
        $this->postJson($base.'/borrador', ['plantilla_id' => $resolutionTemplate->id, 'numero' => 'RES-TEST-001', 'antecedentes' => 'Antecedentes de prueba', 'fundamentos' => 'Fundamentos de prueba', 'disposiciones' => 'Disposición de prueba'])->assertOk();
        $doc = $s->decanatoExpediente()->firstOrFail()->documentos()->where('tipo', 'resolucion')->firstOrFail();
        $this->postJson($base.'/remitir-decano', ['decano_id' => $dean->id])->assertOk();
        $this->signDocument($dean, $doc->id);
        $this->asUser($secretary);
        $oldHash = $doc->fresh()->firma_sha256;
        $this->postJson($base.'/rectificar', ['motivo' => 'Corregir un apartado antes de remitir'])->assertOk();
        $this->postJson($base.'/borrador', ['plantilla_id' => $resolutionTemplate->id, 'numero' => 'RES-TEST-001', 'antecedentes' => 'Antecedentes corregidos', 'fundamentos' => 'Fundamentos de prueba', 'disposiciones' => 'Disposición de prueba'])->assertOk();
        $new = $s->decanatoExpediente()->firstOrFail()->documentos()->where('tipo', 'resolucion')->orderByDesc('version')->firstOrFail();
        $this->assertSame(2, $new->version);
        $this->assertNull($new->firma_verificada_at);
        $this->assertSame($oldHash, $doc->fresh()->firma_sha256);
        $this->postJson($base.'/remitir-final')->assertStatus(409);
        $this->postJson($base.'/remitir-decano', ['decano_id' => $dean->id])->assertOk();
        $this->signDocument($dean, $new->id);
        $this->asUser($secretary);
        $this->postJson($base.'/remitir-final')->assertOk();
        $this->asUser($c['coordinator']);
        $this->postJson($base.'/recibir-final')->assertOk();
        $this->asUser($c['student']);
        $this->get('/api/v1/student/solicitudes/'.$s->id.'/resolucion/download')->assertOk();
        Notification::assertSentTo($c['student'], SolicitudActivityNotification::class, fn ($notification) => $notification->event === 'resultado_oficial');
    }

    public function test_foreign_document_and_wrong_role_cannot_obtain_signing_challenge(): void
    {
        $c = $this->scenario('revisado');
        $doc = $c['otherSolicitud']->documentosGenerados()->create(['tipo' => 'informe', 'version' => 1, 'autor_id' => $c['otherCoordinator']->id]);
        $this->postJson('/api/v1/document-signatures/'.$doc->id.'/challenge')->assertNotFound();
        $this->getJson('/api/v1/document-signatures/'.$doc->id.'/test')->assertNotFound();
        $this->postJson('/api/v1/document-signatures/'.$doc->id.'/test')->assertNotFound();
        $this->asUser($c['student']);
        $this->postJson('/api/v1/document-signatures/'.$doc->id.'/challenge')->assertForbidden();
    }

    public function test_signing_preserves_spaces_in_both_passwords_and_accepts_the_login_password(): void
    {
        $c = $this->scenario('revisado');
        Notification::fake();
        $user = $c['coordinator'];
        $user->update(['cedula' => 'PASSPORT001', 'tipo_identificacion' => 'pasaporte', 'password' => ' Account2026! ']);
        $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => ' Account2026! '])->assertOk();
        $c['solicitud']->resultado()->create(['coordinador_id' => $user->id, 'conclusion_general' => 'parcial', 'total_creditos_reconocidos' => 4]);
        $template = $this->template($c, 'informe', 'reconocimiento');
        $id = $this->postJson('/api/v1/coordinator/solicitudes/'.$c['solicitud']->id.'/academic-documents', ['tipo' => 'informe', 'plantilla_id' => $template->id, 'textos' => ['conclusiones' => 'Prueba de contraseñas con espacios'], 'confirmar' => true])->assertCreated()->json('data.id');
        $this->signDocument($user->refresh(), $id, true);
        $this->assertNotNull(ExpedienteDocumento::findOrFail($id)->firma_verificada_at);
    }

    public function test_lazzate_holder_fields_are_accepted_through_http_with_a_valid_trust_chain(): void
    {
        $c = $this->scenario('revisado');
        Notification::fake();
        $user = $c['coordinator'];
        $user->update(['cedula' => 'PASSPORT001', 'tipo_identificacion' => 'pasaporte', 'password' => 'Account2026!']);
        $c['solicitud']->resultado()->create(['coordinador_id' => $user->id, 'conclusion_general' => 'parcial', 'total_creditos_reconocidos' => 4]);
        $template = $this->template($c, 'informe', 'reconocimiento');
        $id = $this->postJson('/api/v1/coordinator/solicitudes/'.$c['solicitud']->id.'/academic-documents', ['tipo' => 'informe', 'plantilla_id' => $template->id, 'textos' => ['conclusiones' => 'Prueba de identidad en campos Lazzate'], 'confirmar' => true])->assertCreated()->json('data.id');
        $this->signDocument($user->refresh(), $id, lazzate: true);
        $this->assertNotNull(ExpedienteDocumento::findOrFail($id)->firma_verificada_at);
    }

    public function test_worker_failure_returns_a_specific_safe_diagnostic_and_keeps_document_unsigned(): void
    {
        $c = $this->scenario('revisado');
        Notification::fake();
        $c['coordinator']->update(['password' => 'Account2026!']);
        $c['solicitud']->resultado()->create(['coordinador_id' => $c['coordinator']->id, 'conclusion_general' => 'parcial', 'total_creditos_reconocidos' => 4]);
        $template = $this->template($c, 'informe', 'reconocimiento');
        $id = $this->postJson('/api/v1/coordinator/solicitudes/'.$c['solicitud']->id.'/academic-documents', ['tipo' => 'informe', 'plantilla_id' => $template->id, 'textos' => ['conclusiones' => 'Prueba de diagnóstico'], 'confirmar' => true])->assertCreated()->json('data.id');
        Storage::disk('local')->put('diagnostic-root.pem', 'test-only');
        Storage::disk('local')->put('diagnostic.crl', 'test-only');
        config(['signatures.enabled' => true, 'signatures.trust_roots' => Storage::disk('local')->path('diagnostic-root.pem'), 'signatures.crls' => Storage::disk('local')->path('diagnostic.crl')]);
        $challenge = $this->postJson('/api/v1/document-signatures/'.$id.'/challenge')->assertOk()->json('challenge');
        Process::fake([Process::result(output: json_encode(['ok' => false, 'error_code' => 'SIGN_CHAIN_UNTRUSTED', 'exception_type' => 'PathBuildingError', 'stage' => 'chain', 'error' => 'SECRET-DO-NOT-LOG']), exitCode: 1)]);
        $response = $this->postJson('/api/v1/document-signatures/'.$id, ['challenge' => $challenge, 'current_password' => 'Account2026!', 'certificado_password' => 'SECRET-DO-NOT-LOG', 'certificado' => UploadedFile::fake()->createWithContent('test.p12', 'test-only'), 'confirmar' => true])->assertUnprocessable()->assertJsonPath('code', 'SIGN_CHAIN_UNTRUSTED');
        $this->assertStringNotContainsString('SECRET-DO-NOT-LOG', $response->getContent());
        $this->assertNull(ExpedienteDocumento::findOrFail($id)->firma_verificada_at);
    }

    public function test_wrong_certificate_holder_returns_a_masked_comparison_and_leaves_the_report_unsigned(): void
    {
        $c = $this->scenario('revisado');
        Notification::fake();
        $user = $c['coordinator'];
        $user->update(['cedula' => 'PASSPORT001', 'tipo_identificacion' => 'pasaporte', 'password' => 'Account2026!']);
        $c['solicitud']->resultado()->create(['coordinador_id' => $user->id, 'conclusion_general' => 'parcial', 'total_creditos_reconocidos' => 4]);
        $template = $this->template($c, 'informe', 'reconocimiento');
        $id = $this->postJson('/api/v1/coordinator/solicitudes/'.$c['solicitud']->id.'/academic-documents', ['tipo' => 'informe', 'plantilla_id' => $template->id, 'textos' => ['conclusiones' => 'Prueba de comparación de titular'], 'confirmar' => true])->assertCreated()->json('data.id');
        $directory = storage_path('framework/cache/signature-test-'.Str::uuid());
        try {
            $fixture = Process::timeout(30)->run([config('signatures.python'), base_path('tests/Signing/create_fixture.py'), $directory, 'TESTCERTOTHER']);
            $this->assertTrue($fixture->successful(), $fixture->errorOutput());
            config(['signatures.enabled' => true, 'signatures.trust_roots' => $directory.'/root.pem', 'signatures.crls' => $directory.'/revocations.crl']);
            $challenge = $this->postJson('/api/v1/document-signatures/'.$id.'/challenge')->assertOk()->json('challenge');
            $response = $this->postJson('/api/v1/document-signatures/'.$id, ['challenge' => $challenge, 'current_password' => 'Account2026!', 'certificado_password' => 'TestPassword!', 'certificado' => UploadedFile::fake()->createWithContent('test.p12', file_get_contents($directory.'/test.p12')), 'confirmar' => true])->assertUnprocessable()->assertJsonPath('code', 'SIGN_IDENTITY_MISMATCH');
            $this->assertStringContainsString('Cuenta: ****T001.', $response->json('message'));
            $this->assertStringContainsString('Identificador leído del archivo: ****THER', $response->json('message'));
            foreach (['PASSPORT001', 'TESTCERTOTHER', 'TestPassword!'] as $secret) {
                $this->assertStringNotContainsString($secret, $response->getContent());
            }
            $this->assertNull(ExpedienteDocumento::findOrFail($id)->firma_verificada_at);
            $this->assertNull(ExpedienteDocumento::findOrFail($id)->ruta_firmado);
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function test_signing_and_trust_workers_work_without_an_inherited_windows_system_root(): void
    {
        $directory = storage_path('framework/cache/signature-test-'.Str::uuid());
        $environment = $_ENV;
        $server = $_SERVER;
        $systemRoot = getenv('SystemRoot');
        try {
            $fixture = Process::timeout(30)->run([config('signatures.python'), base_path('tests/Signing/create_fixture.py'), $directory]);
            $this->assertTrue($fixture->successful(), $fixture->errorOutput());
            config(['signatures.enabled' => true, 'signatures.trust_roots' => $directory.'/root.pem', 'signatures.crls' => $directory.'/revocations.crl']);
            $_ENV = array_filter($_ENV, fn ($key) => strcasecmp($key, 'SystemRoot') !== 0, ARRAY_FILTER_USE_KEY);
            $_SERVER = array_filter($_SERVER, fn ($key) => strcasecmp($key, 'SystemRoot') !== 0, ARRAY_FILTER_USE_KEY);
            putenv('SystemRoot');

            $trust = app(SignatureTrustService::class)->worker(['action' => 'inspect_trust', 'roots' => $directory.'/root.pem', 'crls' => $directory.'/revocations.crl']);
            $this->assertSame('CN=UEB TEST ROOT ONLY', $trust['certificates'][0]['subject']);
            $verifier = app(PyHankoSignedPdfVerifier::class);
            $evidence = $verifier->execute(['action' => 'sign', 'original' => $directory.'/original.pdf', 'output' => $directory.'/signed.pdf', 'identity' => 'PASSPORT001', 'certificate' => base64_encode(file_get_contents($directory.'/test.p12')), 'password' => 'TestPassword!']);
            $this->assertSame(hash_file('sha256', $directory.'/signed.pdf'), $evidence['verified_hash']);
            $verification = $verifier->execute(['action' => 'verify', 'original' => $directory.'/original.pdf', 'signed' => $directory.'/signed.pdf', 'identity' => 'PASSPORT001']);
            $this->assertSame($evidence['verified_hash'], $verification['verified_hash']);
        } finally {
            $_ENV = $environment;
            $_SERVER = $server;
            putenv($systemRoot === false ? 'SystemRoot' : 'SystemRoot='.$systemRoot);
            File::deleteDirectory($directory);
        }
    }
}
