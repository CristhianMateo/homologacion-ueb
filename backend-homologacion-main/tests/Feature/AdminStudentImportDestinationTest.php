<?php

namespace Tests\Feature;

use App\Models\Carrera;
use App\Models\Facultad;
use App\Models\Modalidad;
use App\Models\StudentImport;
use App\Models\StudentRegister;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminStudentImportDestinationTest extends TestCase
{
    use RefreshDatabase;

    public function test_administrator_must_select_faculty_career_and_modality_before_preview(): void
    {
        $this->destination();

        $this->postJson('/api/v1/admin/student-imports/preview', ['archivo' => $this->csv()])
            ->assertUnprocessable()->assertJsonValidationErrors(['facultad_id', 'carrera_id', 'modalidad_id']);

        $this->assertDatabaseCount('student_imports', 0);
    }

    public function test_selected_destination_is_saved_in_preview_and_in_each_student(): void
    {
        $destination = $this->destination();
        $id = $this->postJson('/api/v1/admin/student-imports/preview', ['archivo' => $this->csv(), ...$destination])
            ->assertCreated()->assertJsonPath('data.destino.modalidad', 'Híbrida')
            ->assertJsonPath('data.destino.carrera', 'Comunicación')->assertJsonPath('data.filas.0.estado', 'nuevo')->json('data.id');

        $this->postJson('/api/v1/admin/student-imports/'.$id.'/confirm', ['modalidad_id' => Modalidad::where('nombre', 'Presencial')->firstOrFail()->id])
            ->assertOk()->assertJsonPath('data.resultado.creados', 1);

        $this->assertDatabaseHas('student_registers', ['cedula' => 'DESTINO001', 'carrera_id' => $destination['carrera_id'], 'modalidad_id' => $destination['modalidad_id'], 'ciclo_academico' => 2, 'paralelo' => 'A']);
        $this->getJson('/api/v1/admin/student-register')->assertOk()->assertJsonPath('data.0.modalidad.nombre', 'Híbrida');
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('solicitudes', 0);
    }

    public function test_rejects_career_from_another_faculty_and_unassigned_modality(): void
    {
        $destination = $this->destination();
        $otherFaculty = Facultad::factory()->create();
        $this->postJson('/api/v1/admin/student-imports/preview', ['archivo' => $this->csv(), ...$destination, 'facultad_id' => $otherFaculty->id])
            ->assertUnprocessable()->assertJsonValidationErrors('carrera_id');
        $otherModality = Modalidad::where('nombre', 'Presencial')->firstOrFail();
        $this->postJson('/api/v1/admin/student-imports/preview', ['archivo' => $this->csv(), ...$destination, 'modalidad_id' => $otherModality->id])
            ->assertUnprocessable()->assertJsonValidationErrors('modalidad_id');

        $this->assertDatabaseCount('student_imports', 0);
    }

    public function test_rejects_rows_that_name_a_different_career(): void
    {
        $destination = $this->destination();
        Carrera::create(['nombre' => 'Otra carrera']);

        $id = $this->postJson('/api/v1/admin/student-imports/preview', ['archivo' => $this->csv('Otra carrera'), ...$destination])
            ->assertCreated()->assertJsonPath('data.filas.0.estado', 'error')->json('data.id');
        $this->postJson('/api/v1/admin/student-imports/'.$id.'/confirm')->assertOk()->assertJsonPath('data.resultado.errores', 1);

        $this->assertDatabaseCount('student_registers', 0);
    }

    public function test_modality_disabled_after_preview_prevents_confirmation(): void
    {
        $destination = $this->destination();
        $id = $this->postJson('/api/v1/admin/student-imports/preview', ['archivo' => $this->csv(), ...$destination])->assertCreated()->json('data.id');
        Modalidad::findOrFail($destination['modalidad_id'])->update(['activa' => false]);

        $this->postJson('/api/v1/admin/student-imports/'.$id.'/confirm')->assertUnprocessable()->assertJsonValidationErrors('modalidad_id');

        $this->assertDatabaseCount('student_registers', 0);
        $this->assertNull(StudentImport::findOrFail($id)->confirmado_at);
    }

    public function test_reimport_can_complete_missing_modality_but_does_not_switch_existing_modality(): void
    {
        $destination = $this->destination();
        $admin = User::firstOrFail();
        $record = StudentRegister::create(['tipo_identificacion' => 'pasaporte', 'cedula' => 'DESTINO001', 'nombres' => 'Ana', 'apellidos' => 'Prueba', 'carrera_id' => $destination['carrera_id'], 'importado_por_id' => $admin->id]);
        $id = $this->postJson('/api/v1/admin/student-imports/preview', ['archivo' => $this->csv(), ...$destination])
            ->assertCreated()->assertJsonPath('data.filas.0.estado', 'existente')->json('data.id');
        $this->postJson('/api/v1/admin/student-imports/'.$id.'/confirm')->assertOk();
        $this->assertSame($destination['modalidad_id'], $record->refresh()->modalidad_id);
        $otherModality = Modalidad::where('nombre', 'Presencial')->firstOrFail();
        Carrera::findOrFail($destination['carrera_id'])->modalidades()->attach($otherModality);

        $this->postJson('/api/v1/admin/student-imports/preview', ['archivo' => $this->csv(), ...$destination, 'modalidad_id' => $otherModality->id])
            ->assertCreated()->assertJsonPath('data.filas.0.estado', 'error');

        $this->assertSame($destination['modalidad_id'], $record->refresh()->modalidad_id);
        $this->assertDatabaseCount('student_registers', 1);
    }

    public function test_coordinator_cannot_supply_administrator_destination_fields(): void
    {
        $destination = $this->destination();
        $user = User::factory()->create();
        $user->assignRole('coordinador');
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/coordinator/student-imports/preview', ['archivo' => $this->csv(), ...$destination])
            ->assertUnprocessable()->assertJsonValidationErrors(['facultad_id', 'modalidad_id']);

        $this->assertDatabaseCount('student_imports', 0);
    }

    private function destination(): array
    {
        $this->seed(RoleSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('administrador');
        Sanctum::actingAs($admin);
        $faculty = Facultad::factory()->create();
        $career = Carrera::create(['nombre' => 'Comunicación', 'facultad_id' => $faculty->id]);
        $modality = Modalidad::where('nombre', 'Híbrida')->firstOrFail();
        $career->modalidades()->attach($modality);

        return ['facultad_id' => $faculty->id, 'carrera_id' => $career->id, 'modalidad_id' => $modality->id];
    }

    private function csv(?string $career = null): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('estudiantes.csv', "tipo_identificacion,cedula,nombres,apellidos,email,numero_celular,carrera,ciclo_academico,paralelo\npasaporte,DESTINO001,Ana,Prueba,,,".($career ?? '').",2,A\n");
    }
}
