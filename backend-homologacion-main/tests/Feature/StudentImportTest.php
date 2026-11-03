<?php

namespace Tests\Feature;

use App\Models\Solicitud;
use App\Models\StudentImport;
use App\Models\StudentRegister;
use App\Models\User;
use App\Services\StudentImportService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Coordinator\CoordinatorWorkflowTestCase;

class StudentImportTest extends CoordinatorWorkflowTestCase
{
    private function cycleRecord(array $case, string $suffix, array $attributes = []): StudentRegister
    {
        return StudentRegister::create([...['tipo_identificacion' => 'pasaporte', 'cedula' => 'CYCLE'.$suffix, 'nombres' => 'Estudiante '.$suffix, 'apellidos' => 'Prueba', 'email' => 'cycle'.strtolower($suffix).'@example.test', 'carrera_id' => $case['career']->id, 'importado_por_id' => $case['coordinator']->id], ...$attributes]);
    }

    public function test_cycle_counts_and_career_filters_include_only_assigned_students(): void
    {
        $c = $this->scenario();
        $this->cycleRecord($c, 'A', ['ciclo_academico' => 3, 'apellidos' => 'García']);
        $this->cycleRecord($c, 'B', ['ciclo_academico' => 3]);
        $this->cycleRecord($c, 'C');
        $this->cycleRecord($c, 'D', ['carrera_id' => $c['otherCareer']->id, 'ciclo_academico' => 4]);
        $base = '/api/v1/coordinator/student-register';
        $this->getJson($base.'/cycle-summary')->assertOk()->assertJsonPath('data.total', 3)->assertJsonPath('data.sin_ciclo', 1)->assertJsonPath('data.con_ciclo', 2)->assertJsonPath('data.ciclos.0.ciclo', 3)->assertJsonPath('data.ciclos.0.total', 2);
        $this->getJson($base.'/cycle-summary?search=Garc%C3%ADa')->assertOk()->assertJsonPath('data.total', 1);
        $this->getJson($base.'/cycle-summary?carrera_id='.$c['otherCareer']->id)->assertOk()->assertJsonPath('data.total', 0);
        $this->getJson($base.'?sin_ciclo=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.cedula', 'CYCLEC');
        $this->getJson($base.'?carrera_id='.$c['otherCareer']->id)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($base.'?per_page=100')->assertOk()->assertJsonPath('per_page', 100)->assertJsonCount(3, 'data');
    }

    public function test_confirmed_bulk_assignment_moves_students_between_cycles_without_changing_requests(): void
    {
        $c = $this->scenario('en_proceso');
        $first = $this->cycleRecord($c, 'A');
        $second = $this->cycleRecord($c, 'B', ['ciclo_academico' => 2]);
        $historical = $c['solicitud']->fresh()->getAttributes();
        $body = ['registros' => [['id' => $first->id, 'ciclo_actual' => null], ['id' => $second->id, 'ciclo_actual' => 2]], 'ciclo_academico' => 3, 'confirmar' => true];
        $this->patchJson('/api/v1/coordinator/student-register/cycles', $body)->assertOk()->assertJsonPath('data.actualizados', 2);
        $this->getJson('/api/v1/coordinator/student-register?ciclo=3')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/coordinator/student-register?sin_ciclo=1')->assertOk()->assertJsonCount(0, 'data');
        $this->assertSame($historical, $c['solicitud']->fresh()->getAttributes());
        $this->assertSame(2, Solicitud::count());
        $this->patchJson('/api/v1/coordinator/student-register/cycles', ['registros' => [['id' => $first->id, 'ciclo_actual' => 3]], 'ciclo_academico' => null, 'confirmar' => true])->assertOk()->assertJsonPath('data.actualizados', 1);
        $this->assertNull($first->fresh()->ciclo_academico);
        $this->assertEquals(3, $second->fresh()->ciclo_academico);
    }

    public function test_bulk_assignment_requires_confirmation_and_rejects_foreign_students_atomically(): void
    {
        $c = $this->scenario();
        $own = $this->cycleRecord($c, 'A');
        $foreign = $this->cycleRecord($c, 'B', ['carrera_id' => $c['otherCareer']->id]);
        $url = '/api/v1/coordinator/student-register/cycles';
        $body = ['registros' => [['id' => $own->id, 'ciclo_actual' => null]], 'ciclo_academico' => 4];
        $this->patchJson($url, $body)->assertUnprocessable()->assertJsonValidationErrors('confirmar');
        $this->patchJson($url, [...$body, 'confirmar' => true, 'registros' => [...$body['registros'], ['id' => $foreign->id, 'ciclo_actual' => null]]])->assertNotFound();
        $this->assertNull($own->fresh()->ciclo_academico);
        $this->assertNull($foreign->fresh()->ciclo_academico);
        $this->asUser($c['student']);
        $this->patchJson($url, [...$body, 'confirmar' => true])->assertForbidden();
        $this->getJson('/api/v1/coordinator/student-register/cycle-summary')->assertForbidden();
    }

    public function test_bulk_assignment_rejects_stale_cycles_and_cycles_outside_the_career(): void
    {
        $c = $this->scenario();
        $c['career']->update(['numero_ciclos' => 8]);
        $first = $this->cycleRecord($c, 'A', ['ciclo_academico' => 2]);
        $second = $this->cycleRecord($c, 'B');
        $url = '/api/v1/coordinator/student-register/cycles';
        $body = ['registros' => [['id' => $first->id, 'ciclo_actual' => null], ['id' => $second->id, 'ciclo_actual' => null]], 'ciclo_academico' => 3, 'confirmar' => true];
        $this->patchJson($url, $body)->assertConflict();
        $this->assertEquals(2, $first->fresh()->ciclo_academico);
        $this->assertNull($second->fresh()->ciclo_academico);
        $body['registros'][0]['ciclo_actual'] = 2;
        $this->patchJson($url, [...$body, 'ciclo_academico' => 9])->assertUnprocessable()->assertJsonValidationErrors('ciclo_academico');
        $this->patchJson($url, [...$body, 'ciclo_academico' => 11])->assertUnprocessable()->assertJsonValidationErrors('ciclo_academico');
        $this->assertEquals(2, $first->fresh()->ciclo_academico);
        $this->assertNull($second->fresh()->ciclo_academico);
    }

    public function test_cycle_students_link_to_their_existing_recognition_without_creating_duplicates(): void
    {
        $c = $this->scenario('en_proceso');
        StudentRegister::create(['tipo_identificacion' => 'pasaporte', 'cedula' => 'CYCLE001', 'nombres' => 'Ana', 'apellidos' => 'Pérez', 'email' => 'cycle@example.test', 'carrera_id' => $c['career']->id, 'user_id' => $c['student']->id, 'ciclo_academico' => 4, 'importado_por_id' => $c['coordinator']->id]);
        $this->getJson('/api/v1/coordinator/student-register?ciclo=4')->assertOk()->assertJsonPath('data.0.reconocimiento_activo_id', $c['solicitud']->id)->assertJsonMissingPath('data.0.account');
        $this->asUser($c['otherCoordinator']);
        $this->getJson('/api/v1/coordinator/student-register?ciclo=4')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_phone_and_cycle_can_be_updated_only_in_assigned_careers(): void
    {
        $c = $this->scenario();
        $record = StudentRegister::create(['tipo_identificacion' => 'pasaporte', 'cedula' => 'EDIT001', 'nombres' => 'Ana', 'apellidos' => 'Pérez Ríos', 'email' => 'edit@example.test', 'carrera_id' => $c['career']->id, 'importado_por_id' => $c['coordinator']->id]);
        $url = '/api/v1/coordinator/student-register/'.$record->id;
        $this->patchJson($url, ['numero_celular' => '0991234567', 'ciclo_academico' => 4])->assertOk()->assertJsonPath('data.numero_celular', '0991234567');
        $this->getJson('/api/v1/coordinator/student-register?search=Ríos&ciclo=4')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/coordinator/student-register?ciclo=3')->assertOk()->assertJsonCount(0, 'data');
        $this->patchJson($url, ['numero_celular' => '123', 'ciclo_academico' => 11])->assertUnprocessable()->assertJsonValidationErrors(['numero_celular', 'ciclo_academico']);
        $this->asUser($c['otherCoordinator']);
        $this->patchJson($url, ['numero_celular' => null])->assertNotFound();
        $this->assertDatabaseHas('student_registers', ['id' => $record->id, 'numero_celular' => '0991234567', 'ciclo_academico' => 4]);
    }

    public function test_coordinator_imports_only_assigned_careers_and_phone_is_optional(): void
    {
        $c = $this->scenario();
        $rows = "pasaporte,COOR001,Ana,Perez,coor1@example.test,,{$c['career']->nombre}\n"
            ."pasaporte,COOR002,Luis,Rios,coor2@example.test,,{$c['otherCareer']->nombre}\n"
            ."pasaporte,COOR003,Eva,Paz,coor3@example.test,,Carrera inexistente\n";
        $file = UploadedFile::fake()->createWithContent('estudiantes.csv', implode(',', StudentImportService::HEADERS)."\n".$rows);
        $id = $this->postJson('/api/v1/coordinator/student-imports/preview', ['archivo' => $file])
            ->assertCreated()->assertJsonPath('data.filas.0.estado', 'nuevo')
            ->assertJsonPath('data.filas.1.estado', 'error')->assertJsonPath('data.filas.2.estado', 'error')->json('data.id');
        $this->postJson('/api/v1/coordinator/student-imports/'.$id.'/confirm')->assertOk()->assertJsonPath('data.resultado.creados', 1);
        $this->assertDatabaseHas('student_registers', ['cedula' => 'COOR001', 'numero_celular' => null, 'carrera_id' => $c['career']->id]);
        $this->getJson('/api/v1/coordinator/student-register?search=Perez')->assertOk()->assertJsonCount(1, 'data');
        $this->asUser($c['otherCoordinator']);
        $this->getJson('/api/v1/coordinator/student-register')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson('/api/v1/coordinator/student-imports/'.$id.'/confirm')->assertNotFound();
    }

    public function test_confirmation_rechecks_coordinator_assignment(): void
    {
        $c = $this->scenario();
        $file = UploadedFile::fake()->createWithContent('estudiantes.csv', implode(',', StudentImportService::HEADERS)."\npasaporte,SCOPE001,Ana,Perez,scope@example.test,,{$c['career']->nombre}\n");
        $id = $this->postJson('/api/v1/coordinator/student-imports/preview', ['archivo' => $file])->assertCreated()->json('data.id');
        $c['assignment']->estudiantes()->delete();
        $c['coordinator']->carrerasCoordinadas()->detach($c['career']->id);
        $this->postJson('/api/v1/coordinator/student-imports/'.$id.'/confirm')->assertOk()->assertJsonPath('data.resultado.creados', 0)->assertJsonPath('data.resultado.errores', 1);
        $this->assertDatabaseMissing('student_registers', ['cedula' => 'SCOPE001']);
    }

    public function test_csv_cycle_is_saved_for_new_students_and_completes_missing_cycle_on_reimport(): void
    {
        $c = $this->scenario();
        $secretary = User::factory()->create();
        $secretary->assignRole('secretaria');
        $secretary->carrerasSecretaria()->attach($c['career']);
        $existing = $this->cycleRecord($c, 'MISSING');
        $csv = implode(',', StudentImportService::HEADERS_WITH_CYCLE)."\n"
            ."pasaporte,{$existing->cedula},{$existing->nombres},{$existing->apellidos},{$existing->email},,{$c['career']->nombre},2\n"
            ."pasaporte,NEWCYCLE,Ana,Nueva,newcycle@example.test,,{$c['career']->nombre},3\n";
        $file = UploadedFile::fake()->createWithContent('ciclos.csv', $csv);
        $base = '/api/v1/coordinator/student-imports';
        $id = $this->postJson($base.'/preview', ['archivo' => $file])->assertCreated()->assertJsonPath('data.filas.0.estado', 'existente')->assertJsonPath('data.filas.0.completar_ciclo', true)->json('data.id');
        $this->assertNull($existing->fresh()->ciclo_academico);
        $this->postJson($base.'/'.$id.'/confirm')->assertOk()->assertJsonPath('data.resultado.ciclos_completados', 1)->assertJsonPath('data.resultado.creados', 1);
        $this->postJson($base.'/'.$id.'/confirm')->assertOk()->assertJsonPath('data.resultado.ciclos_completados', 1);
        $this->assertEquals(2, $existing->fresh()->ciclo_academico);
        $this->asUser($secretary);
        $this->getJson('/api/v1/secretary/students?ciclo=2')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $existing->id);
        $this->getJson('/api/v1/secretary/students?ciclo=3')->assertOk()->assertJsonPath('data.0.cedula', 'NEWCYCLE');
    }

    public function test_csv_never_overwrites_a_different_existing_cycle_or_clears_it(): void
    {
        $c = $this->scenario();
        $existing = $this->cycleRecord($c, 'KEEP', ['ciclo_academico' => 2]);
        $data = $existing->only(['cedula', 'tipo_identificacion', 'email', 'nombres', 'apellidos', 'carrera_id']);
        $service = app(StudentImportService::class);
        $this->assertSame('error', $service->validateRow([...$data, 'ciclo_academico' => 4], $c['coordinator'])['estado']);
        $this->assertFalse($service->validateRow([...$data, 'ciclo_academico' => null], $c['coordinator'])['completar_ciclo']);
        $csv = implode(',', StudentImportService::HEADERS_WITH_CYCLE)."\n"."pasaporte,{$existing->cedula},{$existing->nombres},{$existing->apellidos},{$existing->email},,{$c['career']->nombre},3\n";
        $existing->update(['ciclo_academico' => null]);
        $id = $this->postJson('/api/v1/coordinator/student-imports/preview', ['archivo' => UploadedFile::fake()->createWithContent('ciclos.csv', $csv)])->assertCreated()->json('data.id');
        $existing->update(['ciclo_academico' => 2]);
        $this->postJson('/api/v1/coordinator/student-imports/'.$id.'/confirm')->assertOk()->assertJsonPath('data.resultado.errores', 1)->assertJsonPath('data.resultado.ciclos_completados', 0);
        $this->assertEquals(2, $existing->fresh()->ciclo_academico);
    }

    public function test_csv_import_allows_multiple_students_without_optional_columns_and_keeps_missing_emails_distinct(): void
    {
        $c = $this->scenario();
        $file = UploadedFile::fake()->createWithContent('opcionales.csv', "apellidos,carrera,cedula,nombres,tipo_identificacion\nPerez,{$c['career']->nombre},EMPTY001,Ana,pasaporte\nRios,{$c['career']->nombre},EMPTY002,Luis,pasaporte\n");
        $id = $this->postJson('/api/v1/coordinator/student-imports/preview', ['archivo' => $file])->assertCreated()->assertJsonPath('data.filas.0.estado', 'nuevo')->assertJsonPath('data.filas.1.estado', 'nuevo')->json('data.id');
        $this->postJson('/api/v1/coordinator/student-imports/'.$id.'/confirm')->assertOk()->assertJsonPath('data.resultado.creados', 2);
        $this->assertSame(2, StudentRegister::whereIn('cedula', ['EMPTY001', 'EMPTY002'])->whereNull('email')->whereNull('numero_celular')->whereNull('ciclo_academico')->count());
    }

    public function test_invalid_optional_csv_values_require_warning_acceptance_without_rejecting_the_student(): void
    {
        $c = $this->scenario();
        $file = UploadedFile::fake()->createWithContent('advertencias.csv', implode(',', StudentImportService::HEADERS_WITH_CYCLE)."\npasaporte,WARN001,Ana,Perez,correo-incorrecto,123,{$c['career']->nombre},99\n");
        $id = $this->postJson('/api/v1/coordinator/student-imports/preview', ['archivo' => $file])->assertCreated()->assertJsonPath('data.filas.0.estado', 'nuevo')->assertJsonCount(3, 'data.filas.0.advertencias')->assertJsonPath('data.filas.0.datos.email', null)->json('data.id');
        $url = '/api/v1/coordinator/student-imports/'.$id.'/confirm';
        $this->postJson($url)->assertUnprocessable()->assertJsonValidationErrors('aceptar_advertencias');
        $this->assertDatabaseMissing('student_registers', ['cedula' => 'WARN001']);
        $this->postJson($url, ['aceptar_advertencias' => true])->assertOk()->assertJsonPath('data.resultado.creados', 1);
        $this->postJson($url)->assertOk()->assertJsonPath('data.resultado.creados', 1);
        $this->assertDatabaseHas('student_registers', ['cedula' => 'WARN001', 'email' => null, 'numero_celular' => null, 'ciclo_academico' => null]);
    }

    public function test_reimport_can_complete_missing_email_without_overwriting_existing_contact_or_creating_an_account(): void
    {
        $c = $this->scenario();
        $record = $this->cycleRecord($c, 'EMAIL', ['email' => null]);
        $users = User::count();
        $csv = implode(',', StudentImportService::HEADERS_WITH_CYCLE)."\n"."pasaporte,{$record->cedula},{$record->nombres},{$record->apellidos},complete@example.test,,{$c['career']->nombre},2\n";
        $id = $this->postJson('/api/v1/coordinator/student-imports/preview', ['archivo' => UploadedFile::fake()->createWithContent('completar.csv', $csv)])->assertCreated()->assertJsonPath('data.filas.0.completar_email', true)->json('data.id');
        $this->postJson('/api/v1/coordinator/student-imports/'.$id.'/confirm')->assertOk()->assertJsonPath('data.resultado.correos_completados', 1);
        $this->assertSame('complete@example.test', $record->fresh()->email);
        $this->assertSame($users, User::count());
        $data = $record->fresh()->only(['tipo_identificacion', 'cedula', 'nombres', 'apellidos', 'email', 'carrera_id']);
        $this->assertSame('error', app(StudentImportService::class)->validateRow([...$data, 'email' => 'different@example.test'], $c['coordinator'])['estado']);
    }

    public function test_import_required_field_errors_are_readable_in_spanish(): void
    {
        $c = $this->scenario();
        $file = UploadedFile::fake()->createWithContent('faltantes.csv', implode(',', StudentImportService::HEADERS)."\npasaporte,REQUIRED001,,Perez,,,\n");
        $errors = $this->postJson('/api/v1/coordinator/student-imports/preview', ['archivo' => $file])->assertCreated()->assertJsonPath('data.filas.0.estado', 'error')->json('data.filas.0.errores');
        $this->assertStringNotContainsString('validation.', implode(' ', $errors));
        $this->assertStringContainsString('nombres', implode(' ', $errors));
        $this->assertStringContainsString('carrera', implode(' ', $errors));
    }

    private function admin(): User
    {
        $u = User::factory()->create();
        $u->assignRole('administrador');
        $this->asUser($u);

        return $u;
    }

    private function csv(string $rows): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('estudiantes.csv', implode(',', array_slice(StudentImportService::HEADERS, 0, -1))."\n".$rows);
    }

    public function test_preview_and_confirm_preserve_history_and_import_only_valid_rows_without_accounts_or_emails(): void
    {
        $c = $this->scenario();
        $this->admin();
        Notification::fake();
        $users = User::count();
        $requests = Solicitud::count();
        $file = $this->csv("pasaporte,AB12345,Ana,Perez,ana@example.test,0991234567\npasaporte,AB12345,Ana,Perez,ana@example.test,0991234567\ncedula,0000000000,Juan,Perez,juan@example.test,0991234567\n");
        $id = $this->postJson('/api/v1/admin/student-imports/preview', ['archivo' => $file, 'carrera_id' => $c['career']->id])->assertCreated()->assertJsonPath('data.filas.0.estado', 'nuevo')->assertJsonPath('data.filas.1.estado', 'error')->assertJsonPath('data.filas.2.estado', 'error')->json('data.id');
        $this->assertSame(0, StudentRegister::count());
        $url = '/api/v1/admin/student-imports/'.$id.'/confirm';
        $this->postJson($url)->assertOk()->assertJsonPath('data.resultado.creados', 1)->assertJsonPath('data.resultado.errores', 2);
        $this->postJson($url)->assertOk()->assertJsonPath('data.resultado.creados', 1);
        $this->assertSame(1, StudentRegister::count());
        $this->assertSame($users, User::count());
        $this->assertSame($requests, Solicitud::count());
        Notification::assertNothingSent();
        $this->get('/api/v1/admin/student-imports/'.$id.'/errors')->assertOk();
    }

    public function test_reimport_does_not_overwrite_and_detects_conflicting_identity_or_email(): void
    {
        $c = $this->scenario();
        $this->admin();
        $data = ['archivo' => $this->csv("pasaporte,ZX12345,Ana,Perez,ana@example.test,0991234567\n"), 'carrera_id' => $c['career']->id];
        $id = $this->postJson('/api/v1/admin/student-imports/preview', $data)->assertCreated()->json('data.id');
        $this->postJson('/api/v1/admin/student-imports/'.$id.'/confirm')->assertOk();
        $this->postJson('/api/v1/admin/student-imports/preview', $data)->assertCreated()->assertJsonPath('data.filas.0.estado', 'existente');
        $this->postJson('/api/v1/admin/student-imports/preview', ['archivo' => $this->csv("pasaporte,ZX12345,Otro,Perez,ana@example.test,0991234567\n"), 'carrera_id' => $c['career']->id])->assertCreated()->assertJsonPath('data.filas.0.estado', 'error');
        $this->assertSame('Ana', StudentRegister::sole()->nombres);
    }

    public function test_preview_is_owned_expiring_and_revalidates_before_commit(): void
    {
        $c = $this->scenario();
        $admin = $this->admin();
        $id = $this->postJson('/api/v1/admin/student-imports/preview', ['archivo' => $this->csv("pasaporte,RT12345,Ana,Perez,ana@example.test,0991234567\n"), 'carrera_id' => $c['career']->id])->assertCreated()->json('data.id');
        $other = $this->admin();
        $this->postJson('/api/v1/admin/student-imports/'.$id.'/confirm')->assertNotFound();
        $this->asUser($admin);
        $c['career']->update(['activa' => false]);
        $this->postJson('/api/v1/admin/student-imports/'.$id.'/confirm')->assertOk()->assertJsonPath('data.resultado.errores', 1);
        $this->assertSame(0, StudentRegister::count());
        $batch = StudentImport::findOrFail($id);
        $batch->update(['confirmado_at' => null, 'expires_at' => now()->subSecond()]);
        $this->postJson('/api/v1/admin/student-imports/'.$id.'/confirm')->assertStatus(409);
        $this->asUser($c['coordinator']);
        $this->getJson('/api/v1/admin/student-register')->assertForbidden();
    }

    public function test_template_and_invalid_files(): void
    {
        $c = $this->scenario();
        $this->admin();
        $this->get('/api/v1/admin/student-register/template')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->postJson('/api/v1/admin/student-imports/preview', ['archivo' => UploadedFile::fake()->createWithContent('bad.csv', 'incorrecto'), 'carrera_id' => $c['career']->id])->assertUnprocessable();
    }
}
