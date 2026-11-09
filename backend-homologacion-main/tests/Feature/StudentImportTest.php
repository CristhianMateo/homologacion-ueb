<?php

namespace Tests\Feature;

use App\Models\Carrera;
use App\Models\Facultad;
use App\Models\Modalidad;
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
    public function test_coordinator_can_correct_names_and_email_in_register_and_linked_account(): void
    {
        $c = $this->scenario();
        $student = $c['student'];
        $student->update(['tipo_identificacion' => 'pasaporte', 'cedula' => 'EDITPERSON1', 'nombres' => 'Ana', 'apellidos' => 'Perez', 'nombres_completos' => 'Ana Perez', 'email' => 'anterior@example.test']);
        $record = $this->cycleRecord($c, 'PERSON', ['tipo_identificacion' => 'pasaporte', 'cedula' => 'EDITPERSON1', 'nombres' => 'Ana', 'apellidos' => 'Perez', 'email' => 'anterior@example.test', 'user_id' => $student->id]);
        $url = '/api/v1/coordinator/student-register/'.$record->id;
        $this->patchJson($url, ['nombres' => '  Ana María ', 'apellidos' => ' Pérez Ríos ', 'email' => ' NUEVO@EXAMPLE.TEST '])->assertOk()
            ->assertJsonPath('data.nombres', 'Ana María')->assertJsonPath('data.apellidos', 'Pérez Ríos')->assertJsonPath('data.email', 'nuevo@example.test');
        $this->assertDatabaseHas('users', ['id' => $student->id, 'nombres' => 'Ana María', 'apellidos' => 'Pérez Ríos', 'nombres_completos' => 'Ana María Pérez Ríos', 'email' => 'nuevo@example.test']);
        $this->getJson('/api/v1/coordinator/student-register?registro='.$record->id)->assertOk()->assertJsonPath('data.0.email', 'nuevo@example.test');
        $this->patchJson($url, ['email' => null])->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertSame('nuevo@example.test', $record->fresh()->email);
    }

    public function test_register_edit_rejects_duplicate_email_invalid_names_and_unauthorized_career(): void
    {
        $c = $this->scenario();
        $record = $this->cycleRecord($c, 'PERSON', ['email' => null]);
        $other = $this->cycleRecord($c, 'OTHER', ['email' => 'taken@example.test']);
        $user = User::factory()->create(['email' => 'account@example.test']);
        $url = '/api/v1/coordinator/student-register/'.$record->id;
        foreach ([$other->email, strtoupper($user->email)] as $email) {
            $this->patchJson($url, ['nombres' => 'Modificado', 'email' => $email])->assertUnprocessable()->assertJsonValidationErrors('email');
            $this->assertNotSame('Modificado', $record->fresh()->nombres);
        }
        $this->patchJson($url, ['nombres' => '   ', 'apellidos' => ''])->assertUnprocessable()->assertJsonValidationErrors(['nombres', 'apellidos']);
        $this->patchJson($url, ['email' => 'invalid'])->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->patchJson($url, ['nombres' => 'Ana María', 'apellidos' => 'Corregido', 'email' => 'libre@example.test'])->assertOk()->assertJsonPath('data.email', 'libre@example.test');
        $this->asUser($c['otherCoordinator']);
        $this->patchJson($url, ['nombres' => 'No autorizado'])->assertNotFound();
        $this->assertSame('Ana María', $record->fresh()->nombres);
    }

    public function test_parallel_only_import_matches_identification_and_does_not_change_other_student_data(): void
    {
        $c = $this->scenario();
        $existing = $this->cycleRecord($c, 'UPDATE', ['email' => null, 'numero_celular' => null, 'ciclo_academico' => null]);
        $unchanged = $this->cycleRecord($c, 'BLANK', ['paralelo' => 'C']);
        $before = $existing->fresh()->getAttributes();
        $csv = "identificacion,paralelo,nombres,apellidos,email,ciclo_academico,carrera,columna_extra\n"
            ."{$existing->cedula},b,Nombre cambiado,Otro,nuevo@example.test,9,Otra carrera,valor\n"
            ."{$unchanged->cedula},,,,,,,\n"
            ."NOTFOUND,B,,,,,,\n"
            ."{$existing->cedula},C,,,,,,\n";
        $base = '/api/v1/coordinator/student-imports';
        $id = $this->postJson($base.'/preview', ['modo' => 'paralelos', 'archivo' => UploadedFile::fake()->createWithContent('paralelos.csv', $csv)])
            ->assertCreated()->assertJsonPath('data.filas.0.actualizar_paralelo', true)->assertJsonPath('data.filas.0.datos.nombres', $existing->nombres)
            ->assertJsonPath('data.filas.1.actualizar_paralelo', false)->assertJsonPath('data.filas.2.estado', 'error')->assertJsonPath('data.filas.3.estado', 'error')->json('data.id');
        $this->assertSame('A', $existing->fresh()->paralelo);
        $this->postJson($base.'/'.$id.'/confirm')->assertOk()->assertJsonPath('data.resultado.creados', 0)->assertJsonPath('data.resultado.paralelos_actualizados', 1)->assertJsonPath('data.resultado.errores', 2);
        $after = $existing->fresh()->getAttributes();
        $this->assertSame('B', $after['paralelo']);
        unset($before['paralelo'], $before['updated_at'], $after['paralelo'], $after['updated_at']);
        $this->assertSame($before, $after);
        $this->assertSame('C', $unchanged->fresh()->paralelo);
        $this->assertDatabaseMissing('student_registers', ['cedula' => 'NOTFOUND']);
        $this->postJson($base.'/'.$id.'/confirm')->assertOk()->assertJsonPath('data.resultado.paralelos_actualizados', 1);
    }

    public function test_parallel_only_import_enforces_scope_and_revalidates_changes_at_confirmation(): void
    {
        $c = $this->scenario();
        $own = $this->cycleRecord($c, 'OWN');
        $foreign = $this->cycleRecord($c, 'FOREIGN', ['carrera_id' => $c['otherCareer']->id]);
        $base = '/api/v1/coordinator/student-imports';
        $csv = "cedula,paralelo\n{$own->cedula},B\n{$foreign->cedula},B\n";
        $id = $this->postJson($base.'/preview', ['modo' => 'paralelos', 'archivo' => UploadedFile::fake()->createWithContent('paralelos.csv', $csv)])->assertCreated()->assertJsonPath('data.filas.1.estado', 'error')->json('data.id');
        $own->update(['paralelo' => 'C']);
        $this->postJson($base.'/'.$id.'/confirm')->assertOk()->assertJsonPath('data.resultado.errores', 2);
        $this->assertSame('C', $own->fresh()->paralelo);
        $this->assertSame('A', $foreign->fresh()->paralelo);
        $invalid = UploadedFile::fake()->createWithContent('invalido.csv', "cedula,paralelo\n{$own->cedula},B-1\n");
        $this->postJson($base.'/preview', ['modo' => 'paralelos', 'archivo' => $invalid])->assertCreated()->assertJsonPath('data.filas.0.estado', 'error');
        $this->asUser($c['student']);
        $this->postJson($base.'/preview', ['modo' => 'paralelos', 'archivo' => UploadedFile::fake()->createWithContent('paralelos.csv', $csv)])->assertForbidden();
    }

    public function test_csv_parallel_defaults_to_a_and_updates_existing_students_only_after_confirmation(): void
    {
        $c = $this->scenario();
        $existing = $this->cycleRecord($c, 'PARALLEL');
        $csv = "tipo_identificacion,cedula,nombres,apellidos,carrera,paralelo\n"
            ."pasaporte,{$existing->cedula},{$existing->nombres},{$existing->apellidos},{$c['career']->nombre}, b \n"
            ."pasaporte,NEWPAR1,Ana,Nueva,{$c['career']->nombre},\n"
            ."pasaporte,NEWPAR2,Luis,Nuevo,{$c['career']->nombre},c\n"
            ."pasaporte,BADPAR1,Jose,Nuevo,{$c['career']->nombre},B-1\n";
        $base = '/api/v1/coordinator/student-imports';
        $id = $this->postJson($base.'/preview', ['archivo' => UploadedFile::fake()->createWithContent('paralelos.csv', $csv)])
            ->assertCreated()->assertJsonPath('data.filas.0.actualizar_paralelo', true)->assertJsonPath('data.filas.0.paralelo_actual', 'A')
            ->assertJsonPath('data.filas.0.datos.paralelo', 'B')->assertJsonPath('data.filas.3.estado', 'error')->json('data.id');
        $this->assertSame('A', $existing->fresh()->paralelo);
        $this->postJson($base.'/'.$id.'/confirm')->assertOk()->assertJsonPath('data.resultado.paralelos_actualizados', 1)->assertJsonPath('data.resultado.creados', 2)->assertJsonPath('data.resultado.errores', 1);
        $this->assertSame('B', $existing->fresh()->paralelo);
        $this->assertDatabaseHas('student_registers', ['cedula' => 'NEWPAR1', 'paralelo' => 'A']);
        $this->assertDatabaseHas('student_registers', ['cedula' => 'NEWPAR2', 'paralelo' => 'C']);
        $this->getJson('/api/v1/coordinator/student-register?registro='.$existing->id)->assertOk()->assertJsonPath('data.0.paralelo', 'B');
    }

    public function test_reimport_without_parallel_preserves_it_and_stale_preview_cannot_overwrite_it(): void
    {
        $c = $this->scenario();
        $existing = $this->cycleRecord($c, 'STALE', ['paralelo' => 'B']);
        $prefix = 'tipo_identificacion,cedula,nombres,apellidos,carrera';
        $row = "pasaporte,{$existing->cedula},{$existing->nombres},{$existing->apellidos},{$c['career']->nombre}";
        $base = '/api/v1/coordinator/student-imports';
        $id = $this->postJson($base.'/preview', ['archivo' => UploadedFile::fake()->createWithContent('anterior.csv', "$prefix\n$row\n")])->assertCreated()->assertJsonPath('data.filas.0.actualizar_paralelo', false)->json('data.id');
        $this->postJson($base.'/'.$id.'/confirm')->assertOk()->assertJsonPath('data.resultado.paralelos_actualizados', 0);
        $this->assertSame('B', $existing->fresh()->paralelo);
        $id = $this->postJson($base.'/preview', ['archivo' => UploadedFile::fake()->createWithContent('actualizar.csv', "$prefix,paralelo\n$row,C\n")])->assertCreated()->assertJsonPath('data.filas.0.actualizar_paralelo', true)->json('data.id');
        $existing->update(['paralelo' => 'D']);
        $this->postJson($base.'/'.$id.'/confirm')->assertOk()->assertJsonPath('data.resultado.errores', 1);
        $this->assertSame('D', $existing->fresh()->paralelo);
        $this->patchJson('/api/v1/coordinator/student-register/'.$existing->id, ['paralelo' => ' b '])->assertOk()->assertJsonPath('data.paralelo', 'B');
        $this->patchJson('/api/v1/coordinator/student-register/'.$existing->id, ['paralelo' => 'B-1'])->assertUnprocessable();
    }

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

    public function test_parallel_filter_combines_with_cycle_and_keeps_coordinator_scope(): void
    {
        $c = $this->scenario();
        $match = $this->cycleRecord($c, 'PA', ['ciclo_academico' => 1, 'paralelo' => 'B']);
        $this->cycleRecord($c, 'PB', ['ciclo_academico' => 1, 'paralelo' => 'A']);
        $this->cycleRecord($c, 'PC', ['ciclo_academico' => 2, 'paralelo' => 'B']);
        $this->cycleRecord($c, 'PD', ['carrera_id' => $c['otherCareer']->id, 'ciclo_academico' => 1, 'paralelo' => 'C']);
        $base = '/api/v1/coordinator/student-register';
        $this->getJson($base.'?ciclo=1&paralelo=B')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $match->id);
        $this->getJson($base.'/cycle-summary?paralelo=B')->assertOk()->assertJsonPath('data.total', 2)->assertJsonPath('data.paralelos', ['A', 'B'])->assertJsonCount(2, 'data.ciclos');
        $this->getJson($base.'?paralelo=C')->assertOk()->assertJsonPath('total', 0);
        $this->getJson($base.'?paralelo=B-1')->assertUnprocessable()->assertJsonValidationErrors('paralelo');
        $this->getJson($base.'/cycle-summary?paralelo=B-1')->assertUnprocessable()->assertJsonValidationErrors('paralelo');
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

    private function adminDestination(Carrera $career): array
    {
        if ($career->facultad_id === null) {
            $career->update(['facultad_id' => Facultad::factory()->create()->id]);
        }
        $modality = Modalidad::where('nombre', 'Presencial')->firstOrFail();
        $career->modalidades()->syncWithoutDetaching([$modality->id]);

        return ['facultad_id' => $career->facultad_id, 'carrera_id' => $career->id, 'modalidad_id' => $modality->id];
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
        $id = $this->postJson('/api/v1/admin/student-imports/preview', ['archivo' => $file, ...$this->adminDestination($c['career'])])->assertCreated()->assertJsonPath('data.filas.0.estado', 'nuevo')->assertJsonPath('data.filas.1.estado', 'error')->assertJsonPath('data.filas.2.estado', 'error')->json('data.id');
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

    public function test_admin_selected_career_applies_to_blank_rows_and_rejects_conflicting_careers(): void
    {
        $c = $this->scenario();
        $this->admin();
        $csv = implode(',', StudentImportService::HEADERS)."\n"
            ."pasaporte,SEL123,Ana,Perez,,,\n"
            ."pasaporte,SEL124,Juan,Perez,,,Otra carrera\n";
        $id = $this->postJson('/api/v1/admin/student-imports/preview', [
            'archivo' => UploadedFile::fake()->createWithContent('estudiantes.csv', $csv),
            ...$this->adminDestination($c['career']),
        ])->assertCreated()->assertJsonPath('data.filas.0.estado', 'nuevo')
            ->assertJsonPath('data.filas.0.datos.carrera', $c['career']->nombre)
            ->assertJsonPath('data.filas.1.estado', 'error')->json('data.id');
        $this->postJson('/api/v1/admin/student-imports/'.$id.'/confirm')->assertOk()
            ->assertJsonPath('data.resultado.creados', 1)->assertJsonPath('data.resultado.errores', 1);
        $this->assertDatabaseHas('student_registers', ['cedula' => 'SEL123', 'carrera_id' => $c['career']->id]);
    }

    public function test_reimport_previews_changed_names_without_creating_duplicates(): void
    {
        $c = $this->scenario();
        $this->admin();
        $data = ['archivo' => $this->csv("pasaporte,ZX12345,Ana,Perez,ana@example.test,0991234567\n"), ...$this->adminDestination($c['career'])];
        $id = $this->postJson('/api/v1/admin/student-imports/preview', $data)->assertCreated()->json('data.id');
        $this->postJson('/api/v1/admin/student-imports/'.$id.'/confirm')->assertOk();
        $this->postJson('/api/v1/admin/student-imports/preview', $data)->assertCreated()->assertJsonPath('data.filas.0.estado', 'existente');
        $this->postJson('/api/v1/admin/student-imports/preview', ['archivo' => $this->csv("pasaporte,ZX12345,Otro,Perez,ana@example.test,0991234567\n"), ...$this->adminDestination($c['career'])])->assertCreated()->assertJsonPath('data.filas.0.estado', 'existente')->assertJsonPath('data.filas.0.cambios.nombres.antes', 'Ana')->assertJsonPath('data.filas.0.cambios.nombres.despues', 'Otro');
        $this->assertSame('Ana', StudentRegister::sole()->nombres);
    }

    public function test_standard_csv_updates_only_changed_values_and_creates_new_students(): void
    {
        $c = $this->scenario();
        $student = $c['student'];
        $student->update(['tipo_identificacion' => 'pasaporte', 'cedula' => 'REIMPORT01', 'nombres' => 'Ana', 'apellidos' => 'Anterior', 'nombres_completos' => 'Ana Anterior', 'email' => 'antes@example.test']);
        $record = $this->cycleRecord($c, 'MIX', ['cedula' => 'REIMPORT01', 'nombres' => 'Ana', 'apellidos' => 'Anterior', 'email' => 'antes@example.test', 'numero_celular' => '0991111111', 'ciclo_academico' => 2, 'user_id' => $student->id]);
        $csv = implode(',', StudentImportService::HEADERS_WITH_PARALLEL)."\n"
            ."pasaporte,REIMPORT01,Ana,Corregido,despues@example.test,,{$c['career']->nombre},3,B\n"
            ."pasaporte,REIMPORT02,Luis,Nuevo,nuevo@example.test,,{$c['career']->nombre},3,A\n";
        $base = '/api/v1/coordinator/student-imports';
        $id = $this->postJson($base.'/preview', ['archivo' => UploadedFile::fake()->createWithContent('estudiantes.csv', $csv)])
            ->assertCreated()->assertJsonPath('data.filas.0.estado', 'existente')->assertJsonPath('data.filas.0.cambios.apellidos.antes', 'Anterior')
            ->assertJsonPath('data.filas.0.cambios.email.despues', 'despues@example.test')->assertJsonPath('data.filas.0.cambios.ciclo_academico.despues', 3)
            ->assertJsonPath('data.filas.0.cambios.paralelo.despues', 'B')->assertJsonPath('data.filas.1.estado', 'nuevo')->json('data.id');
        $this->assertSame('Anterior', $record->fresh()->apellidos);
        $this->postJson($base.'/'.$id.'/confirm')->assertOk()->assertJsonPath('data.resultado.creados', 1)->assertJsonPath('data.resultado.existentes', 1)->assertJsonPath('data.resultado.errores', 0);
        $this->assertDatabaseHas('student_registers', ['id' => $record->id, 'apellidos' => 'Corregido', 'email' => 'despues@example.test', 'numero_celular' => '0991111111', 'ciclo_academico' => 3, 'paralelo' => 'B']);
        $this->assertDatabaseHas('users', ['id' => $student->id, 'nombres_completos' => 'Ana Corregido', 'email' => 'despues@example.test']);
        $this->assertSame(1, StudentRegister::where('cedula', 'REIMPORT01')->count());
        $this->assertDatabaseHas('student_registers', ['cedula' => 'REIMPORT02']);
        $this->postJson($base.'/'.$id.'/confirm')->assertOk()->assertJsonPath('data.resultado.creados', 1);
    }

    public function test_standard_csv_does_not_overwrite_changes_made_to_linked_account_after_preview(): void
    {
        $c = $this->scenario();
        $student = $c['student'];
        $student->update(['tipo_identificacion' => 'pasaporte', 'cedula' => 'REIMPORT03', 'nombres' => 'Ana', 'apellidos' => 'Anterior', 'nombres_completos' => 'Ana Anterior', 'email' => 'antes@example.test']);
        $record = $this->cycleRecord($c, 'RACE', ['cedula' => 'REIMPORT03', 'nombres' => 'Ana', 'apellidos' => 'Anterior', 'email' => 'antes@example.test', 'user_id' => $student->id]);
        $csv = implode(',', StudentImportService::HEADERS)."\npasaporte,REIMPORT03,Ana,Corregido,antes@example.test,,{$c['career']->nombre}\n";
        $base = '/api/v1/coordinator/student-imports';
        $id = $this->postJson($base.'/preview', ['archivo' => UploadedFile::fake()->createWithContent('estudiantes.csv', $csv)])->assertCreated()->assertJsonPath('data.filas.0.estado', 'existente')->json('data.id');
        $student->update(['apellidos' => 'Editado', 'nombres_completos' => 'Ana Editado']);
        $this->postJson($base.'/'.$id.'/confirm')->assertOk()->assertJsonPath('data.resultado.errores', 1);
        $this->assertSame('Anterior', $record->fresh()->apellidos);
        $this->assertSame('Editado', $student->fresh()->apellidos);
    }

    public function test_preview_is_owned_expiring_and_revalidates_before_commit(): void
    {
        $c = $this->scenario();
        $admin = $this->admin();
        $id = $this->postJson('/api/v1/admin/student-imports/preview', ['archivo' => $this->csv("pasaporte,RT12345,Ana,Perez,ana@example.test,0991234567\n"), ...$this->adminDestination($c['career'])])->assertCreated()->json('data.id');
        $other = $this->admin();
        $this->postJson('/api/v1/admin/student-imports/'.$id.'/confirm')->assertNotFound();
        $this->asUser($admin);
        $c['career']->update(['activa' => false]);
        $this->postJson('/api/v1/admin/student-imports/'.$id.'/confirm')->assertUnprocessable()->assertJsonValidationErrors('carrera_id');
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
        $this->postJson('/api/v1/admin/student-imports/preview', ['archivo' => UploadedFile::fake()->createWithContent('bad.csv', 'incorrecto'), ...$this->adminDestination($c['career'])])->assertUnprocessable();
    }
}
