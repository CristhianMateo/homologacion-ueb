<?php

namespace Tests\Feature;

use App\Models\Facultad;
use App\Models\Modalidad;
use App\Models\Role;
use App\Models\Solicitud;
use App\Models\StudentRegister;
use App\Models\TramiteProceso;
use App\Models\User;
use App\Services\SecretaryService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Coordinator\CoordinatorWorkflowTestCase;

class SecretaryWorkflowTest extends CoordinatorWorkflowTestCase
{
    protected function scenario(string $state = 'en_revision'): array
    {
        $c = parent::scenario($state);
        $faculty = Facultad::create(['nombre' => 'Facultad de prueba de Secretaría', 'activa' => true]);
        $c['career']->update(['facultad_id' => $faculty->id]);
        $process = TramiteProceso::whereHas('tipoProceso', fn ($q) => $q->where('nombre', 'otra_universidad'))->firstOrFail();
        $c['solicitud']->update(['tramite_proceso_id' => $process->id]);
        $c['solicitud']->documentos()->firstOrFail()->documentoRequerido->update(['tramite_proceso_id' => $process->id]);

        return $c;
    }

    private function secretary(array $c): User
    {
        $u = User::factory()->create();
        $u->assignRole('secretaria');
        $u->carrerasSecretaria()->attach($c['career']);
        $this->asUser($u);

        return $u;
    }

    private function register(array $c, User $actor): StudentRegister
    {
        return StudentRegister::create(['tipo_identificacion' => 'pasaporte', 'cedula' => 'AB12345', 'nombres' => 'Ana', 'apellidos' => 'Perez', 'email' => 'ana@example.test', 'numero_celular' => '0991234567', 'carrera_id' => $c['career']->id, 'importado_por_id' => $actor->id]);
    }

    private function body(array $c, StudentRegister $student): array
    {
        $m = Modalidad::firstOrFail();
        $c['career']->modalidades()->syncWithoutDetaching([$m->id]);

        return ['registro_id' => $student->id, 'coordinador_carrera_id' => $c['assignment']->id, 'tramite_proceso_id' => $c['solicitud']->tramite_proceso_id, 'modalidad_id' => $m->id, 'procedencia' => 'externa', 'universidad_origen' => 'Universidad de Cuenca', 'carrera_origen' => 'Software', 'tipo_institucion' => 'publica', 'periodo_cursado' => 'Primer ciclo / semestre'];
    }

    public function test_intake_preserves_the_modality_assigned_by_the_administrator(): void
    {
        $c = $this->scenario();
        $secretary = $this->secretary($c);
        $record = $this->register($c, $secretary);
        $body = $this->body($c, $record);
        $assigned = Modalidad::where('nombre', 'Híbrida')->firstOrFail();
        $c['career']->modalidades()->syncWithoutDetaching([$assigned->id]);
        $record->update(['modalidad_id' => $assigned->id]);
        $users = User::count();
        $requests = Solicitud::count();

        $this->postJson('/api/v1/secretary/solicitudes', $body)->assertUnprocessable()->assertJsonValidationErrors('modalidad_id');

        $this->assertDatabaseCount('users', $users);
        $this->assertDatabaseCount('solicitudes', $requests);
        $this->assertSame($assigned->id, $record->refresh()->modalidad_id);
    }

    public function test_secretary_can_browse_all_active_careers_of_her_faculty_only(): void
    {
        $c = $this->scenario();
        $secretary = $this->secretary($c);
        $sibling = $c['career']->replicate()->fill(['nombre' => 'Otra carrera de la facultad']);
        $sibling->save();
        $inactive = $sibling->replicate()->fill(['nombre' => 'Carrera inactiva', 'activa' => false]);
        $inactive->save();
        $record = $this->register($c, $secretary);
        $record->update(['carrera_id' => $sibling->id, 'ciclo_academico' => 2]);
        $ids = app(SecretaryService::class)->careerIds($secretary);
        $this->assertContains($sibling->id, $ids);
        $this->assertNotContains($inactive->id, $ids);
        $this->assertNotContains($c['otherCareer']->id, $ids);
        $this->getJson('/api/v1/secretary/catalog')->assertOk()->assertJsonFragment(['nombre' => $sibling->nombre]);
        $this->getJson('/api/v1/secretary/students?carrera_id='.$sibling->id.'&ciclo=2')->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/api/v1/secretary/students/cycle-summary?carrera_id='.$sibling->id)->assertOk()->assertJsonPath('data.total', 1);
        $this->assertTrue(app(SecretaryService::class)->secretariesForCareers([$sibling->id])->whereKey($secretary->id)->exists());
        $secretary->carrerasSecretaria()->detach();
        $this->assertSame([], app(SecretaryService::class)->careerIds($secretary));
    }

    public function test_bulk_reception_is_scoped_idempotent_and_does_not_approve_or_remit(): void
    {
        $c = $this->scenario();
        $secretary = $this->secretary($c);
        $s = $c['solicitud'];
        $s->update(['secretaria_id' => $secretary->id]);
        $this->setState($s, 'en_recepcion', $secretary);
        $doc = $s->documentos()->firstOrFail();
        $doc->update(['recibido_at' => null, 'recibido_por_id' => null, 'validez' => false]);
        $url = '/api/v1/secretary/solicitudes/'.$s->id.'/documents/receive-all';
        $this->postJson('/api/v1/secretary/solicitudes/'.$c['otherSolicitud']->id.'/documents/receive-all')->assertNotFound();
        $this->postJson($url)->assertOk();
        $this->assertNotNull($doc->fresh()->recibido_at);
        $this->assertSame($secretary->id, $doc->fresh()->recibido_por_id);
        $this->assertFalse($doc->fresh()->validez);
        $this->assertSame('en_recepcion', $s->fresh()->ultimoHistorialEstado->estadoSolicitud->nombre);
        $this->postJson($url)->assertOk();
        $this->assertDatabaseCount('movimientos_expediente', 1);
        $this->setState($s, 'en_revision', $secretary);
        $this->postJson($url)->assertStatus(409);
    }

    public function test_secretary_filters_assigned_students_by_career_cycle_and_search_without_selecting_faculty(): void
    {
        $c = $this->scenario();
        $secretary = $this->secretary($c);
        $student = $this->register($c, $secretary);
        $student->update(['ciclo_academico' => 3]);
        $nextCycle = $student->replicate()->fill(['cedula' => 'CICLO004', 'email' => 'ciclo4@example.test', 'ciclo_academico' => 4]);
        $nextCycle->save();
        $withoutCycle = $student->replicate()->fill(['cedula' => 'SINCICLO', 'email' => 'sin-ciclo@example.test', 'ciclo_academico' => null]);
        $withoutCycle->save();
        $foreign = $student->replicate()->fill(['cedula' => 'AJENO003', 'email' => 'ajeno@example.test', 'carrera_id' => $c['otherCareer']->id]);
        $foreign->save();

        $this->getJson('/api/v1/secretary/students')->assertOk()->assertJsonPath('total', 3);
        $this->getJson('/api/v1/secretary/students?carrera_id='.$c['career']->id.'&ciclo=3&search=AB12345')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $student->id);
        $this->getJson('/api/v1/secretary/students?ciclo=4')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $nextCycle->id);
        $this->getJson('/api/v1/secretary/students?sin_ciclo=1')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $withoutCycle->id);
        $this->getJson('/api/v1/secretary/students?ciclo=3&search=AJENO003')
            ->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/secretary/students?carrera_id='.$c['otherCareer']->id)
            ->assertUnprocessable()->assertJsonValidationErrors('carrera_id');
    }

    public function test_secretary_cycle_summary_counts_only_assigned_careers_and_search_results(): void
    {
        $c = $this->scenario();
        $secretary = $this->secretary($c);
        $student = $this->register($c, $secretary);
        $student->update(['ciclo_academico' => 3]);
        $student->replicate()->fill(['cedula' => 'CYCLE4', 'email' => 'cycle4@example.test', 'ciclo_academico' => 4, 'nombres' => 'Luis'])->save();
        $student->replicate()->fill(['cedula' => 'UNKNOWN', 'email' => 'unknown@example.test', 'ciclo_academico' => null])->save();
        $student->replicate()->fill(['cedula' => 'FOREIGN', 'email' => 'foreign@example.test', 'carrera_id' => $c['otherCareer']->id])->save();
        $url = '/api/v1/secretary/students/cycle-summary';
        $this->getJson($url)->assertOk()->assertJsonPath('data.total', 3)->assertJsonPath('data.con_ciclo', 2)->assertJsonPath('data.sin_ciclo', 1)->assertJsonPath('data.ciclos', [['ciclo' => 3, 'total' => 1], ['ciclo' => 4, 'total' => 1]]);
        $this->getJson($url.'?search=Luis&carrera_id='.$c['career']->id)->assertOk()->assertJsonPath('data.total', 1)->assertJsonPath('data.sin_ciclo', 0)->assertJsonPath('data.ciclos', [['ciclo' => 4, 'total' => 1]]);
        $this->getJson($url.'?carrera_id='.$c['otherCareer']->id)->assertUnprocessable();
        $this->asUser($c['coordinator']);
        $this->getJson($url)->assertForbidden();
    }

    public function test_student_imported_without_email_must_complete_it_before_account_creation(): void
    {
        $c = $this->scenario();
        $secretary = $this->secretary($c);
        $record = $this->register($c, $secretary);
        $record->update(['email' => null]);
        $body = $this->body($c, $record);
        $users = User::count();
        $this->postJson('/api/v1/secretary/solicitudes', $body)->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertSame($users, User::count());
        $this->assertNull($record->fresh()->user_id);
        $this->postJson('/api/v1/secretary/solicitudes', [...$body, 'email' => $c['otherCoordinator']->email])->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertNull($record->fresh()->email);
        $this->postJson('/api/v1/secretary/solicitudes', [...$body, 'email' => 'completed-intake@example.test'])->assertCreated();
        $this->assertSame('completed-intake@example.test', $record->fresh()->email);
        $this->assertSame('completed-intake@example.test', $record->fresh()->account->email);
    }

    public function test_secretary_rejects_invalid_cycle_filters(): void
    {
        $c = $this->scenario();
        $this->secretary($c);

        foreach (['0', '11', 'tercero'] as $cycle) {
            $this->getJson('/api/v1/secretary/students?ciclo='.$cycle)
                ->assertUnprocessable()->assertJsonValidationErrors('ciclo');
        }
        $this->getJson('/api/v1/secretary/students?sin_ciclo=incorrecto')
            ->assertUnprocessable()->assertJsonValidationErrors('sin_ciclo');
    }

    public function test_secretary_starts_receives_remits_and_coordinator_validates_with_scope_enforced(): void
    {
        $c = $this->scenario();
        $secretary = $this->secretary($c);
        Notification::fake();
        $register = $this->register($c, $secretary);
        $body = $this->body($c, $register);
        $id = $this->postJson('/api/v1/secretary/solicitudes', $body)->assertCreated()->json('data.id');
        $s = Solicitud::findOrFail($id);
        $this->assertSame('en_recepcion', $s->ultimoHistorialEstado->estadoSolicitud->nombre);
        $this->assertSame($c['coordinator']->id, $s->coordinador_id);
        $this->assertSame($secretary->id, $s->secretaria_id);
        $this->assertSame($register->fresh()->user_id, $s->estudiante_id);
        $this->getJson('/api/v1/secretary/students')->assertOk()->assertJsonPath('data.0.puede_reenviar_credenciales', true);
        $this->postJson('/api/v1/secretary/students/'.$register->id.'/credentials')->assertOk();
        $doc = $s->documentos()->firstOrFail();
        $url = '/api/v1/secretary/solicitudes/'.$id;
        $this->postJson($url.'/remit')->assertStatus(409);
        $this->postJson($url.'/documents/'.$c['otherSolicitud']->documentos()->first()->id.'/receive')->assertNotFound();
        $this->postJson($url.'/documents/'.$doc->id.'/receive')->assertOk();
        $this->assertFalse($doc->fresh()->validez);
        $this->assertSame($secretary->id, $doc->fresh()->recibido_por_id);
        $this->patchJson('/api/v1/coordinator/documents/'.$doc->id.'/review', ['estado' => 'aprobado'])->assertForbidden();
        $this->postJson($url.'/remit')->assertOk();
        $this->postJson($url.'/remit')->assertStatus(409);
        $this->getJson($url)->assertOk()->assertJsonPath('data.estado_actual.nombre', 'en_revision');
        $this->postJson('/api/v1/secretary/solicitudes', $body)->assertStatus(409);
        $this->assertSame(1, StudentRegister::count());
        $this->asUser($c['otherCoordinator']);
        $this->getJson('/api/v1/coordinator/solicitudes/'.$id)->assertNotFound();
        $this->asUser($c['coordinator']);
        $this->patchJson('/api/v1/coordinator/documents/'.$doc->id.'/review', ['estado' => 'aprobado'])->assertOk();
        $this->assertSame($secretary->id, $doc->fresh()->recibido_por_id);
        $this->assertSame('en_proceso', $s->fresh()->ultimoHistorialEstado->estadoSolicitud->nombre);
    }

    public function test_secretary_scope_no_assignment_and_invalid_process_are_rejected_without_partial_accounts(): void
    {
        $c = $this->scenario();
        $secretary = $this->secretary($c);
        $student = $this->register($c, $secretary);
        $body = $this->body($c, $student);
        $count = User::count();
        $this->postJson('/api/v1/secretary/solicitudes', [...$body, 'coordinador_carrera_id' => $c['otherAssignment']->id])->assertUnprocessable();
        $this->assertSame($count, User::count());
        $this->postJson('/api/v1/secretary/solicitudes', [...$body, 'universidad_origen' => 'UEB'])->assertUnprocessable();
        $this->assertSame($count, User::count());
        $secretary->carrerasSecretaria()->detach();
        $this->getJson('/api/v1/secretary/students')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson('/api/v1/secretary/solicitudes', $body)->assertNotFound();
        $this->asUser($c['student']);
        $this->getJson('/api/v1/secretary/students')->assertForbidden();
    }

    public function test_delivery_requires_available_document_records_responsibility_and_is_terminal(): void
    {
        $c = $this->scenario();
        $secretary = $this->secretary($c);
        $s = $c['solicitud'];
        $s->update(['secretaria_id' => $secretary->id]);
        $url = '/api/v1/secretary/solicitudes/'.$s->id;
        $data = ['documento_entregado' => 'informe', 'medio' => 'presencial', 'referencia' => 'ACTA-001', 'observacion' => 'Entregado al estudiante con constancia.'];
        $this->postJson($url.'/close', $data)->assertStatus(409);
        $this->setState($s, 'pendiente_entrega', $c['coordinator']);
        $this->postJson($url.'/close', $data)->assertStatus(409);
        $s->resultado()->create(['coordinador_id' => $c['coordinator']->id, 'conclusion_general' => 'rechazada', 'total_creditos_reconocidos' => 0, 'ruta_informe_tecnico' => 'report.pdf']);
        Storage::disk('local')->put('report.pdf', '%PDF-test');
        $this->postJson($url.'/close', [...$data, 'documento_entregado' => 'resolucion'])->assertStatus(409);
        $this->postJson($url.'/close', $data)->assertOk();
        $this->assertSame('cerrado', $s->fresh()->ultimoHistorialEstado->estadoSolicitud->nombre);
        $this->assertDatabaseHas('movimientos_expediente', ['solicitud_id' => $s->id, 'usuario_id' => $secretary->id, 'tipo' => 'entrega_resultado']);
        $this->postJson($url.'/close', $data)->assertStatus(409);
        $this->asUser($c['student']);
        $this->get('/api/v1/student/solicitudes/'.$s->id.'/informe/download')->assertOk();
    }

    public function test_administrator_creates_secretary_with_career_scope_and_can_disable_account(): void
    {
        $c = $this->scenario();
        $admin = User::factory()->create();
        $admin->assignRole('administrador');
        $this->asUser($admin);
        Notification::fake();
        $id = $this->postJson('/api/v1/admin/users', ['nombres' => 'Secretaria', 'apellidos' => 'Prueba', 'tipo_identificacion' => 'pasaporte', 'cedula' => 'SEC12345', 'email' => 'secretaria@example.test', 'numero_celular' => '0991234567', 'rol_id' => Role::where('nombre', 'secretaria')->firstOrFail()->id, 'carrera_ids' => [$c['career']->id]])->assertCreated()->assertJsonPath('data.roles.0', 'secretaria')->assertJsonPath('data.carreras.0.id', $c['career']->id)->json('data.id');
        $this->assertDatabaseHas('secretaria_carreras', ['secretaria_id' => $id, 'carrera_id' => $c['career']->id]);
        $this->putJson('/api/v1/admin/users/'.$id, ['carrera_ids' => []])->assertOk();
        $this->putJson('/api/v1/admin/users/'.$id, ['carrera_ids' => [$c['career']->id]])->assertOk();
        $c['solicitud']->update(['secretaria_id' => $id]);
        $this->putJson('/api/v1/admin/users/'.$id, ['carrera_ids' => []])->assertStatus(409);

        $this->getJson('/api/v1/admin/users')->assertOk();
    }

    public function test_academic_report_waits_for_secretary_closure_and_legacy_report_still_finishes(): void
    {
        $c = $this->scenario('revisado');
        $secretary = $this->secretary($c);
        $s = $c['solicitud'];
        $s->update(['secretaria_id' => $secretary->id]);
        $s->resultado()->create(['coordinador_id' => $c['coordinator']->id, 'conclusion_general' => 'rechazada', 'total_creditos_reconocidos' => 0]);
        $this->asUser($c['coordinator']);
        $this->postJson('/api/v1/coordinator/solicitudes/'.$s->id.'/technical-report')->assertCreated();
        $this->assertSame('pendiente_entrega', $s->fresh()->ultimoHistorialEstado->estadoSolicitud->nombre);
        $this->asUser($c['student']);
        $this->get('/api/v1/student/solicitudes/'.$s->id.'/informe/download')->assertStatus(409);
        $this->getJson('/api/v1/student/solicitudes/'.$s->id)->assertOk()->assertJsonPath('data.resultado.informe_download_url', null);
        $this->asUser($c['otherCoordinator']);
        $legacy = $c['otherSolicitud'];
        $this->setState($legacy, 'revisado', $c['otherCoordinator']);
        $legacy->resultado()->create(['coordinador_id' => $c['otherCoordinator']->id, 'conclusion_general' => 'rechazada', 'total_creditos_reconocidos' => 0]);
        $this->postJson('/api/v1/coordinator/solicitudes/'.$legacy->id.'/technical-report')->assertCreated();
        $this->assertSame('terminado', $legacy->fresh()->ultimoHistorialEstado->estadoSolicitud->nombre);
    }

    public function test_resolution_upload_is_audited_and_receipt_can_only_be_closed_once(): void
    {
        $c = $this->scenario();
        $secretary = $this->secretary($c);
        $s = $c['solicitud'];
        $s->update(['secretaria_id' => $secretary->id]);
        $this->setState($s, 'pendiente_entrega', $c['coordinator']);
        $url = '/api/v1/secretary/solicitudes/'.$s->id;
        $file = UploadedFile::fake()->createWithContent('resolucion.pdf', "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF");
        $body = ['numero_resolucion' => 'RES-001', 'fecha_aprobacion' => now()->toDateString(), 'archivo' => $file];
        $this->postJson($url.'/resolution', $body)->assertOk();
        $this->assertSame($secretary->id, $s->fresh()->resolucion->registrado_por_id);
        $this->postJson($url.'/resolution', $body)->assertStatus(409);
        $this->get($url.'/files/resolucion')->assertOk();
        $this->postJson($url.'/close', ['documento_entregado' => 'resolucion', 'medio' => 'correo', 'referencia' => 'ACUSE-001', 'observacion' => 'Constancia de entrega oficial.'])->assertOk();
        $this->getJson($url)->assertOk()->assertJsonPath('data.resolucion.registrado_por.id', $secretary->id);
        $this->deleteJson('/api/v1/admin/users/'.$secretary->id)->assertForbidden();
        $admin = User::factory()->create();
        $admin->assignRole('administrador');
        $this->asUser($admin);
        $this->deleteJson('/api/v1/admin/users/'.$secretary->id)->assertStatus(409);
    }
}
