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
