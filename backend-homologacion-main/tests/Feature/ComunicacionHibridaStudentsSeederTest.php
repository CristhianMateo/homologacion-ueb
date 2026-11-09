<?php

namespace Tests\Feature;

use App\Models\Carrera;
use App\Models\Facultad;
use App\Models\Modalidad;
use App\Models\StudentRegister;
use App\Models\User;
use App\Services\StudentImportService;
use Database\Seeders\ComunicacionHibridaStudentsSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tests\TestCase;

class ComunicacionHibridaStudentsSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_loads_the_register_with_leading_zeroes_cycles_and_parallel_and_can_be_repeated(): void
    {
        Notification::fake();
        $career = $this->prepareCareerAndAdmin();
        $csv = $this->csv("cedula,0200000008,Ana,Ejemplo,ana@example.test,,Comunicación,1,A\ncedula,0300000007,Luis,Prueba,luis@example.test,,Comunicación,8,A\n");
        $this->beforeApplicationDestroyed(fn () => unlink($csv));
        $seeder = new ComunicacionHibridaStudentsSeeder($csv);

        $seeder->run(app(StudentImportService::class));
        $firstId = StudentRegister::where('cedula', '0200000008')->firstOrFail()->id;
        $seeder->run(app(StudentImportService::class));

        $this->assertDatabaseCount('student_registers', 2);
        $this->assertDatabaseHas('student_registers', ['id' => $firstId, 'cedula' => '0200000008', 'carrera_id' => $career->id, 'ciclo_academico' => 1, 'paralelo' => 'A', 'numero_celular' => null, 'user_id' => null]);
        $this->assertDatabaseHas('student_registers', ['cedula' => '0300000007', 'carrera_id' => $career->id, 'ciclo_academico' => 8, 'paralelo' => 'A']);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('solicitudes', 0);
        Notification::assertNothingSent();
    }

    public function test_rejects_an_invalid_row_without_leaving_a_partial_import(): void
    {
        $this->prepareCareerAndAdmin();
        $csv = $this->csv("cedula,0200000008,Ana,Ejemplo,ana@example.test,,Comunicación,1,A\ncedula,123,Error,Prueba,error@example.test,,Comunicación,2,A\n");
        $this->beforeApplicationDestroyed(fn () => unlink($csv));

        try {
            (new ComunicacionHibridaStudentsSeeder($csv))->run(app(StudentImportService::class));
            $this->fail('Se esperaba rechazar la carga incompleta.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Fila 3', $exception->getMessage());
        }

        $this->assertDatabaseCount('student_registers', 0);
        $this->assertDatabaseCount('student_imports', 0);
    }

    public function test_rejects_students_for_another_career(): void
    {
        $this->prepareCareerAndAdmin();
        Carrera::create(['nombre' => 'Software']);
        $csv = $this->csv("cedula,0200000008,Ana,Ejemplo,ana@example.test,,Software,1,A\n");
        $this->beforeApplicationDestroyed(fn () => unlink($csv));

        try {
            (new ComunicacionHibridaStudentsSeeder($csv))->run(app(StudentImportService::class));
            $this->fail('Se esperaba rechazar una carrera diferente.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Fila 2', $exception->getMessage());
            $this->assertStringContainsString('no coincide con la carrera seleccionada', $exception->getMessage());
        }

        $this->assertDatabaseCount('student_registers', 0);
        $this->assertDatabaseCount('student_imports', 0);
    }

    public function test_does_not_discard_cycles_that_exceed_the_career_limit(): void
    {
        $career = $this->prepareCareerAndAdmin();
        $career->update(['numero_ciclos' => 6]);
        $csv = $this->csv("cedula,0200000008,Ana,Ejemplo,ana@example.test,,Comunicación,8,A\n");
        $this->beforeApplicationDestroyed(fn () => unlink($csv));

        try {
            (new ComunicacionHibridaStudentsSeeder($csv))->run(app(StudentImportService::class));
            $this->fail('Se esperaba rechazar la pérdida del ciclo académico.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Ciclo no válido', $exception->getMessage());
        }

        $this->assertDatabaseCount('student_registers', 0);
        $this->assertDatabaseCount('student_imports', 0);
    }

    private function prepareCareerAndAdmin(): Carrera
    {
        $this->seed(RoleSeeder::class);
        User::factory()->create()->assignRole('administrador');
        $faculty = Facultad::factory()->create();
        $career = Carrera::create(['nombre' => 'Comunicación', 'facultad_id' => $faculty->id, 'numero_ciclos' => 8]);
        $career->modalidades()->attach(Modalidad::where('nombre', 'Híbrida')->firstOrFail());

        return $career;
    }

    private function csv(string $rows): string
    {
        $path = tempnam(sys_get_temp_dir(), 'ueb-comunicacion-test-');
        file_put_contents($path, "tipo_identificacion,cedula,nombres,apellidos,email,numero_celular,carrera,ciclo_academico,paralelo\n".$rows);

        return $path;
    }
}
