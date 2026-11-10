<?php

namespace Tests\Feature;

use App\Contracts\SignedPdfVerifier;
use App\Models\DecanatoExpediente;
use App\Models\ExpedienteDocumento;
use App\Models\Facultad;
use App\Models\Role;
use App\Models\TramiteProceso;
use App\Models\User;
use App\Notifications\SolicitudActivityNotification;
use App\Services\DecanatoWorkflowService;
use App\Services\DocumentSigningService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Feature\Coordinator\CoordinatorWorkflowTestCase;

class DecanatoWorkflowTest extends CoordinatorWorkflowTestCase
{
    public function test_authorized_secretaries_share_sent_reports_and_can_continue_the_workflow(): void
    {
        $c = $this->setupCase();
        $colleague = User::factory()->create();
        $colleague->assignRole('secretaria');
        $colleague->carrerasSecretaria()->attach($c['career']);
        $unrelated = User::factory()->create();
        $unrelated->assignRole('secretaria');
        $unrelated->carrerasSecretaria()->attach($c['otherCareer']);
        $url = '/api/v1/decanato/solicitudes/'.$c['solicitud']->id;
        $this->asUser($colleague);
        $this->getJson('/api/v1/decanato/expedientes')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($url)->assertNotFound();
        $this->signed($c['coordinator'], $c['expediente']->documentos()->sole());
        $c['secretary']->update(['cuenta_activa' => false]);
        $this->asUser($c['coordinator']);
        $this->postJson($url.'/remitir-informe')->assertOk();
        Notification::assertSentTo($colleague, SolicitudActivityNotification::class);
        $this->asUser($unrelated);
        $this->getJson('/api/v1/decanato/expedientes')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson($url.'/recibir-informe')->assertNotFound();
        $this->asUser($colleague);
        $this->getJson('/api/v1/decanato/expedientes')->assertOk()->assertJsonPath('data.0.solicitud_id', $c['solicitud']->id);
        $this->getJson($url)->assertOk()->assertJsonPath('data.estado', 'informe_enviado');
        $this->postJson($url.'/recibir-informe')->assertOk();
        $this->postJson($url.'/generar-resolucion')->assertOk();
        $this->assertSame($colleague->id, $c['expediente']->fresh()->secretaria_id);
        $this->postJson($url.'/remitir-decano')->assertOk();
        $resolution = $c['expediente']->documentos()->where('tipo', 'resolucion')->sole();
        $this->assertSame($resolution->id, app(DocumentSigningService::class)->owned($c['dean'], $resolution->id, forRegisteredCertificate: true)->id);
        $c['career']->update(['activa' => false]);
        $this->getJson($url)->assertNotFound();
    }

    public function test_generating_homologation_report_prepares_reference_format_for_signing(): void
    {
        $c = $this->setupCase(false);
        $url = '/api/v1/coordinator/solicitudes/'.$c['solicitud']->id;
        $this->postJson($url.'/technical-report', ['numero_oficio' => '01-2026-HOM-PAOII-AE'])->assertCreated();
        $document = $c['solicitud']->documentosGenerados()->where('tipo', 'informe')->sole();
        $this->assertSame('homologacion_referencia', $document->contenido['formato']);
        $this->assertSame('01-2026-HOM-PAOII-AE', $document->contenido['numero']);
        $this->get('/api/v1/document-signatures/'.$document->id.'/signature-source')->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_reference_report_is_available_for_signature_and_previous_unsigned_version_can_be_updated(): void
    {
        $c = $this->setupCase();
        $url = '/api/v1/coordinator/solicitudes/'.$c['solicitud']->id;
        $previous = $c['expediente']->documentos()->sole();
        $this->postJson($url.'/technical-report/format', ['numero_oficio' => '01-2026-HOM-PAOII-AE'])->assertCreated()->assertJsonPath('data.version', 2)->assertJsonPath('data.contenido.numero', '01-2026-HOM-PAOII-AE');
        $document = $c['expediente']->documentos()->orderByDesc('version')->firstOrFail();
        $this->assertSame('homologacion_referencia', $document->contenido['formato']);
        Storage::disk('local')->assertExists($previous->ruta_pdf);
        Storage::disk('local')->assertExists($document->ruta_pdf);
        $this->assertStringStartsWith('%PDF-', Storage::disk('local')->get($document->ruta_pdf));
        $this->get('/api/v1/document-signatures/'.$document->id.'/signature-source')->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->asUser($c['otherCoordinator']);
        $this->postJson($url.'/technical-report/format', ['numero_oficio' => 'OTRO'])->assertNotFound();
        $this->asUser($c['coordinator']);
        $document->update(['firma_verificada_at' => now()]);
        $this->postJson($url.'/technical-report/format', ['numero_oficio' => 'OTRO'])->assertStatus(409);
    }

    public function test_new_electronic_homologation_stops_at_signature_instead_of_finishing(): void
    {
        $c = $this->setupCase(false);
        $url = '/api/v1/coordinator/solicitudes/'.$c['solicitud']->id.'/technical-report';
        $this->postJson($url)->assertCreated();
        $e = DecanatoExpediente::where('solicitud_id', $c['solicitud']->id)->firstOrFail();
        $this->assertSame('informe_pendiente_firma', $e->estado);
        $this->assertSame('decanato_informe_pendiente_firma', $c['solicitud']->fresh()->ultimoHistorialEstado->estadoSolicitud->nombre);
        $this->postJson($url)->assertCreated();
        $this->assertSame(1, $e->documentos()->count());
        $this->assertNull($c['solicitud']->fresh()->cerrado_at);
    }

    public function test_recognition_runs_through_secretary_dean_and_final_coordinator_receipt(): void
    {
        $c = $this->setupCase(false);
        $recognition = TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'reconocimiento'))->firstOrFail();
        $c['solicitud']->documentos()->delete();
        $c['solicitud']->update(['tramite_proceso_id' => $recognition->id, 'secretaria_id' => null]);
        $this->postJson('/api/v1/coordinator/solicitudes/'.$c['solicitud']->id.'/technical-report')->assertCreated();
        $e = $c['solicitud']->fresh()->decanatoExpediente;
        $this->assertSame($c['secretary']->id, $e->secretaria_id);
        $url = '/api/v1/decanato/solicitudes/'.$c['solicitud']->id;
        $report = $e->documentos()->where('tipo', 'informe')->sole();
        $this->postJson($url.'/remitir-informe')->assertConflict();
        $this->signed($c['coordinator'], $report);
        $this->postJson($url.'/remitir-informe')->assertOk();
        $this->asUser($c['secretary']);
        $this->getJson('/api/v1/decanato/expedientes')->assertOk()->assertJsonPath('data.0.solicitud_id', $c['solicitud']->id);
        $this->postJson($url.'/recibir-informe')->assertOk();
        $this->postJson($url.'/generar-resolucion')->assertOk();
        $this->postJson($url.'/remitir-decano')->assertOk();
        $this->asUser($c['dean']);
        $this->postJson($url.'/devolver', ['motivo' => 'Corregir la resolución de reconocimiento'])->assertOk();
        $this->asUser($c['secretary']);
        $this->postJson($url.'/generar-resolucion')->assertOk();
        $resolution = $e->documentos()->where('tipo', 'resolucion')->orderByDesc('version')->firstOrFail();
        $resolution->update(['contenido' => [...$resolution->contenido, 'plantilla_provisional' => false]]);
        $this->postJson($url.'/remitir-decano')->assertOk();
        $this->signed($c['dean'], $resolution);
        $this->postJson($url.'/remitir-final')->assertOk();
        $this->asUser($c['coordinator']);
        $this->postJson($url.'/recibir-final')->assertOk();
        $this->assertSame('terminado', $c['solicitud']->fresh()->ultimoHistorialEstado->estadoSolicitud->nombre);
        $this->assertNotNull($e->fresh()->coordinador_recibido_at);
        $this->assertSame(0, $c['solicitud']->documentos()->count());
        Notification::assertSentTo($c['student'], SolicitudActivityNotification::class);
    }

    private function setupCase(bool $prepare = true): array
    {
        $c = $this->scenario('revisado');
        Notification::fake();
        $faculty = Facultad::create(['nombre' => 'Facultad del expediente', 'activa' => true]);
        $c['career']->update(['facultad_id' => $faculty->id]);
        $secretary = User::factory()->create();
        $secretary->assignRole('secretaria');
        $secretary->carrerasSecretaria()->attach($c['career']);
        $dean = User::factory()->create();
        $dean->assignRole('decano');
        $dean->facultadesDecano()->attach($faculty);
        $process = TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'homologacion'))->firstOrFail();
        $c['solicitud']->update(['tramite_proceso_id' => $process->id, 'secretaria_id' => $secretary->id, 'circuito_electronico' => true]);
        $c['solicitud']->resultado()->create(['coordinador_id' => $c['coordinator']->id, 'conclusion_general' => 'total', 'total_creditos_reconocidos' => 4, 'ruta_informe_tecnico' => $prepare ? 'informes-tecnicos/prueba.pdf' : null]);
        Storage::disk('local')->put('informes-tecnicos/prueba.pdf', "%PDF-1.4\ninforme original");
        $e = $prepare ? app(DecanatoWorkflowService::class)->begin($c['coordinator'], $c['solicitud']) : null;

        return [...$c, 'faculty' => $faculty, 'secretary' => $secretary, 'dean' => $dean, 'expediente' => $e];
    }

    /** Adaptador simulado únicamente para probar el contrato; no prueba criptografía real. */
    private function signed(User $signer, ExpedienteDocumento $doc): void
    {
        $this->app->bind(SignedPdfVerifier::class, fn () => new class implements SignedPdfVerifier
        {
            public function verify(string $signedPath, string $originalPath, User $expectedSigner): array
            {
                return ['certificate_fingerprint' => 'TEST-ONLY', 'signed_at' => now()->toISOString(), 'verified_hash' => hash_file('sha256', $signedPath), 'provider' => 'test-double'];
            }
        });
        $path = 'firmas-entrada/'.$doc->id.'.pdf';
        Storage::disk('local')->put($path, "%PDF-1.4\narchivo simulado para el contrato");
        app(DecanatoWorkflowService::class)->acceptSignedPdf($signer, $doc->id, $path);
    }

    private function receivedCase(): array
    {
        $c = $this->setupCase();
        $this->signed($c['coordinator'], $c['expediente']->documentos()->sole());
        $this->postJson('/api/v1/decanato/solicitudes/'.$c['solicitud']->id.'/remitir-informe')->assertOk();
        $this->asUser($c['secretary']);
        $this->postJson('/api/v1/decanato/solicitudes/'.$c['solicitud']->id.'/recibir-informe')->assertOk();

        return $c;
    }

    public function test_dean_creation_requires_faculty_and_only_admin_can_assign_it(): void
    {
        $c = $this->scenario();
        $faculty = Facultad::create(['nombre' => 'Facultad autorizada', 'activa' => true]);
        $body = ['nombres_completos' => 'Decano de prueba', 'tipo_identificacion' => 'pasaporte', 'cedula' => 'DEAN001', 'email' => 'decano@example.test', 'numero_celular' => '0991234567', 'rol_id' => Role::where('nombre', 'decano')->firstOrFail()->id];
        $this->postJson('/api/v1/admin/users', [...$body, 'facultad_ids' => [$faculty->id]])->assertForbidden();
        $admin = User::factory()->create();
        $admin->assignRole('administrador');
        $this->asUser($admin);
        $this->postJson('/api/v1/admin/users', $body)->assertUnprocessable()->assertJsonValidationErrors('facultad_ids');
        $id = $this->postJson('/api/v1/admin/users', [...$body, 'facultad_ids' => [$faculty->id]])->assertCreated()->assertJsonPath('data.facultades.0.id', $faculty->id)->json('data.id');
        $this->assertDatabaseHas('decano_facultades', ['decano_id' => $id, 'facultad_id' => $faculty->id]);
        $created = User::findOrFail($id);
        $created->update(['password_temporal' => false]);
        $this->asUser($created);
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('user.roles.0', 'decano');
        $this->getJson('/api/v1/admin/users')->assertForbidden();
    }

    public function test_unsigned_or_forged_report_cannot_enter_secretary_inbox(): void
    {
        $c = $this->setupCase();
        $url = '/api/v1/decanato/solicitudes/'.$c['solicitud']->id;
        $this->postJson($url.'/remitir-informe')->assertStatus(409);
        $this->postJson($url.'/remitir-informe', ['firma_verificada_at' => now()->toISOString()])->assertUnprocessable();
        $this->asUser($c['secretary']);
        $this->getJson('/api/v1/decanato/expedientes')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($url)->assertNotFound();
        $this->assertNull($c['expediente']->fresh()->informe_enviado_at);
    }

    public function test_default_verifier_never_accepts_a_signature(): void
    {
        $c = $this->setupCase();
        $doc = $c['expediente']->documentos()->sole();
        Storage::disk('local')->put('firmas-entrada/invalido.pdf', '%PDF-invalido');
        try {
            app(DecanatoWorkflowService::class)->acceptSignedPdf($c['coordinator'], $doc->id, 'firmas-entrada/invalido.pdf');
            $this->fail('No debe aceptar una firma sin proveedor.');
        } catch (HttpException $exception) {
            $this->assertSame(503, $exception->getStatusCode());
        }
        $this->assertNull($doc->fresh()->firma_verificada_at);
        $this->assertSame('informe_pendiente_firma', $c['expediente']->fresh()->estado);
    }

    public function test_receipt_is_idempotent_and_drafts_preserve_versions_and_scope(): void
    {
        $c = $this->receivedCase();
        $url = '/api/v1/decanato/solicitudes/'.$c['solicitud']->id;
        $count = DB::table('movimientos_expediente')->count();
        $this->postJson($url.'/recibir-informe')->assertOk();
        $this->assertSame($count, DB::table('movimientos_expediente')->count());
        $draft = ['numero' => 'PROYECTO-01', 'antecedentes' => 'Antecedentes del expediente.', 'fundamentos' => 'Fundamentos pendientes de validar.', 'disposiciones' => 'Disposición de prueba.'];
        $this->postJson($url.'/borrador', $draft)->assertStatus(409);
        $this->postJson($url.'/consejo', ['resultado' => 'rechazado', 'fecha' => now()->toDateString(), 'referencia' => 'ACTA-01'])->assertOk();
        $this->postJson($url.'/borrador', $draft)->assertOk();
        $first = $c['expediente']->documentos()->where('tipo', 'resolucion')->sole();
        $this->get($url.'/documentos/'.$first->id.'/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->postJson($url.'/remitir-decano', ['decano_id' => $c['dean']->id])->assertOk();
        $this->postJson($url.'/borrador', $draft)->assertStatus(409);
        $this->asUser($c['otherCoordinator']);
        $this->getJson($url)->assertNotFound();
        $this->asUser($c['dean']);
        $this->getJson($url)->assertOk();
        $this->postJson($url.'/devolver', ['motivo' => 'Corregir el fundamento del documento'])->assertOk();
        $this->asUser($c['secretary']);
        $this->postJson($url.'/borrador', [...$draft, 'fundamentos' => 'Fundamento corregido'])->assertOk();
        $this->assertSame(2, $c['expediente']->documentos()->where('tipo', 'resolucion')->count());
        $this->assertSame($draft['fundamentos'], $first->fresh()->contenido['fundamentos']);
        $this->asUser($c['dean']);
        $this->getJson($url)->assertOk()->assertJsonCount(2, 'documentos');
    }

    public function test_wrong_faculty_and_tampered_signed_documents_are_rejected(): void
    {
        $c = $this->receivedCase();
        $url = '/api/v1/decanato/solicitudes/'.$c['solicitud']->id;
        $otherFaculty = Facultad::create(['nombre' => 'Otra facultad', 'activa' => true]);
        $otherDean = User::factory()->create();
        $otherDean->assignRole('decano');
        $otherDean->facultadesDecano()->attach($otherFaculty);
        $this->postJson($url.'/consejo', ['resultado' => 'aprobado', 'fecha' => now()->toDateString(), 'referencia' => 'ACTA-02'])->assertOk();
        $this->postJson($url.'/borrador', ['numero' => 'R-2', 'antecedentes' => 'Antecedentes', 'fundamentos' => 'Fundamentos', 'disposiciones' => 'Disposiciones'])->assertOk();
        $this->postJson($url.'/remitir-decano', ['decano_id' => $otherDean->id])->assertUnprocessable();
        $this->asUser($otherDean);
        $this->getJson($url)->assertNotFound();
        $this->asUser($c['secretary']);
        $report = $c['expediente']->documentos()->where('tipo', 'informe')->sole();
        Storage::disk('local')->put($report->ruta_firmado, 'contenido alterado');
        $this->postJson($url.'/remitir-decano', ['decano_id' => $c['dean']->id])->assertStatus(409);
    }

    public function test_signed_provisional_resolution_cannot_be_remitted_as_official(): void
    {
        $c = $this->receivedCase();
        $url = '/api/v1/decanato/solicitudes/'.$c['solicitud']->id;
        $this->postJson($url.'/consejo', ['resultado' => 'rechazado', 'fecha' => now()->toDateString(), 'referencia' => 'ACTA-03'])->assertOk();
        $this->postJson($url.'/borrador', ['numero' => 'R-3', 'antecedentes' => 'Antecedentes', 'fundamentos' => 'Fundamentos', 'disposiciones' => 'Disposiciones'])->assertOk();
        $this->postJson($url.'/remitir-decano', ['decano_id' => $c['dean']->id])->assertOk();
        $resolution = $c['expediente']->documentos()->where('tipo', 'resolucion')->sole();
        $this->signed($c['dean'], $resolution);
        $this->asUser($c['secretary']);
        $this->postJson($url.'/remitir-final')->assertStatus(409);
        $this->assertNull($c['expediente']->fresh()->remision_final_at);
        $this->asUser($c['dean']);
        $this->postJson($url.'/devolver', ['motivo' => 'Cambiar resolución firmada'])->assertStatus(409);
    }

    public function test_final_notification_uses_official_rejection_and_student_receives_signed_files(): void
    {
        $c = $this->receivedCase();
        $url = '/api/v1/decanato/solicitudes/'.$c['solicitud']->id;
        $this->postJson($url.'/consejo', ['resultado' => 'rechazado', 'fecha' => now()->toDateString(), 'referencia' => 'ACTA-OFICIAL'])->assertOk();
        $this->postJson($url.'/borrador', ['numero' => 'R-OFICIAL', 'antecedentes' => 'Antecedentes', 'fundamentos' => 'Fundamentos', 'disposiciones' => 'Disposiciones'])->assertOk();
        // Fixture de una plantilla validada por una integración institucional futura.
        $resolution = $c['expediente']->documentos()->where('tipo', 'resolucion')->sole();
        $resolution->update(['contenido' => [...$resolution->contenido, 'plantilla_provisional' => false]]);
        $this->postJson($url.'/remitir-decano', ['decano_id' => $c['dean']->id])->assertOk();
        $this->signed($c['dean'], $resolution);
        $this->postJson($url.'/remitir-final')->assertOk();
        Notification::assertSentTo($c['coordinator'], SolicitudActivityNotification::class, fn ($n) => $n->event === 'remision_final' && $n->forceMail);
        Notification::assertNotSentTo($c['student'], SolicitudActivityNotification::class, fn ($n) => $n->event === 'resultado_oficial');
        $this->postJson($url.'/remitir-final')->assertStatus(409);
        $this->asUser($c['student']);
        $this->get('/api/v1/student/solicitudes/'.$c['solicitud']->id.'/informe/download')->assertStatus(409);
        $this->get('/api/v1/student/solicitudes/'.$c['solicitud']->id.'/resolucion/download')->assertStatus(409);
        $this->asUser($c['coordinator']);
        $this->postJson($url.'/recibir-final')->assertOk();
        Notification::assertSentTo($c['student'], SolicitudActivityNotification::class, fn ($n) => $n->event === 'resultado_oficial' && str_contains($n->message, 'rechazo') && ! str_contains($n->message, 'aprobación'));
        $this->asUser($c['student']);
        $response = $this->get('/api/v1/student/solicitudes/'.$c['solicitud']->id.'/informe/download')->assertOk();
        $this->assertStringContainsString('archivo simulado', $response->streamedContent());
        $this->get('/api/v1/student/solicitudes/'.$c['solicitud']->id.'/resolucion/download')->assertOk();
    }
}
