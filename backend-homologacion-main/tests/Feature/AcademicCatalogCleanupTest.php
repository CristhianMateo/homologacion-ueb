<?php

namespace Tests\Feature;

use App\Models\AntecedenteAcademico;
use App\Models\Carrera;
use App\Models\CoordinadorCarrera;
use App\Models\EstudianteCarrera;
use App\Models\Facultad;
use App\Models\Modalidad;
use App\Models\StudentRegister;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\UebAcademicCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AcademicCatalogCleanupTest extends TestCase
{
    use RefreshDatabase;

    public function test_cleanup_removes_unused_catalogs_and_preserves_all_careers_of_the_selected_faculty(): void
    {
        $this->seed(UebAcademicCatalogSeeder::class);
        $faculty = Facultad::sole();
        $customCareer = Carrera::create(['nombre' => 'Ingeniería de Software', 'facultad_id' => $faculty->id]);
        $otherFaculty = Facultad::create(['nombre' => 'Facultad de Salud']);
        $otherCareer = Carrera::create(['nombre' => 'Enfermería', 'facultad_id' => $otherFaculty->id]);
        $otherCareer->modalidades()->attach(Modalidad::firstOrFail());
        $unassignedCareer = Carrera::create(['nombre' => 'Carrera sin facultad']);

        $this->cleanup();

        $this->assertDatabaseCount('facultades', 1);
        $this->assertDatabaseCount('carreras', 10);
        $this->assertModelExists($customCareer);
        $this->assertModelMissing($otherFaculty);
        $this->assertModelMissing($otherCareer);
        $this->assertModelMissing($unassignedCareer);
        $this->assertDatabaseMissing('carrera_modalidad', ['carrera_id' => $otherCareer->id]);
        $this->assertDatabaseCount('modalidades', 3);
    }

    public function test_cleanup_disables_used_careers_without_deleting_students_or_assignments(): void
    {
        $this->seed(UebAcademicCatalogSeeder::class);
        $faculty = Facultad::create(['nombre' => 'Facultad con historial']);
        $career = Carrera::create(['nombre' => 'Carrera con estudiantes', 'facultad_id' => $faculty->id]);
        $coordinator = User::factory()->create();
        $student = User::factory()->create();
        $assignment = CoordinadorCarrera::create(['coordinador_id' => $coordinator->id, 'carrera_id' => $career->id]);
        $enrollment = EstudianteCarrera::create(['estudiante_id' => $student->id, 'coordinador_carrera_id' => $assignment->id]);
        $registeredCareer = Carrera::create(['nombre' => 'Carrera del padrón', 'facultad_id' => $faculty->id]);
        $registration = StudentRegister::create([
            'tipo_identificacion' => 'pasaporte', 'cedula' => 'CATALOGO001',
            'nombres' => 'Ana', 'apellidos' => 'Prueba', 'email' => 'catalogo@example.test',
            'carrera_id' => $registeredCareer->id, 'importado_por_id' => $coordinator->id,
        ]);

        $this->cleanup();

        $this->assertFalse($faculty->refresh()->activa);
        $this->assertFalse($career->refresh()->activa);
        $this->assertFalse($registeredCareer->refresh()->activa);
        $this->assertModelExists($assignment);
        $this->assertModelExists($enrollment);
        $this->assertModelExists($registration);
        $this->assertModelExists($student);
        $this->assertSame(1, Facultad::where('activa', true)->count());
        $this->assertSame(9, Carrera::where('activa', true)->count());
    }

    public function test_administrator_can_expand_the_catalog_after_cleanup_and_reseeding(): void
    {
        $this->seed([RoleSeeder::class, UebAcademicCatalogSeeder::class]);
        $this->cleanup();
        $admin = User::factory()->create();
        $admin->assignRole('administrador');
        $this->withToken($admin->createToken('test')->plainTextToken);
        $facultyId = $this->postJson('/api/v1/admin/catalogs/facultades', [
            'nombre' => 'Nueva Facultad de Ingeniería', 'activa' => true,
        ])->assertCreated()->json('data.id');
        $careerId = $this->postJson('/api/v1/admin/catalogs/carreras', [
            'nombre' => 'Nueva Carrera de Ingeniería', 'activa' => true,
            'facultad_id' => $facultyId, 'modalidad_ids' => [Modalidad::firstOrFail()->id],
        ])->assertCreated()->assertJsonPath('data.facultad', 'Nueva Facultad de Ingeniería')->json('data.id');

        $this->seed(UebAcademicCatalogSeeder::class);
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();

        $this->assertDatabaseHas('facultades', ['id' => $facultyId, 'activa' => true]);
        $this->assertDatabaseHas('carreras', ['id' => $careerId, 'facultad_id' => $facultyId, 'activa' => true]);
        $this->getJson('/api/v1/admin/catalogs')->assertOk()->assertJsonCount(2, 'data.facultades')->assertJsonCount(10, 'data.carreras');
    }

    public function test_cleanup_leaves_existing_catalog_untouched_when_selected_faculty_is_absent(): void
    {
        $faculty = Facultad::create(['nombre' => 'Facultad personalizada']);
        $career = Carrera::create(['nombre' => 'Carrera personalizada', 'facultad_id' => $faculty->id]);

        $this->cleanup();

        $this->assertTrue($faculty->refresh()->activa);
        $this->assertTrue($career->refresh()->activa);
    }

    public function test_cleanup_preserves_careers_referenced_only_by_academic_backgrounds(): void
    {
        $this->seed(UebAcademicCatalogSeeder::class);
        $faculty = Facultad::create(['nombre' => 'Facultad de origen con historial']);
        $career = Carrera::create(['nombre' => 'Carrera de origen con historial', 'facultad_id' => $faculty->id]);
        $student = User::factory()->create();
        $background = AntecedenteAcademico::create([
            'estudiante_id' => $student->id,
            'universidad_origen' => AntecedenteAcademico::UEB_NAME,
            'carrera_origen' => $career->nombre,
            'carrera_origen_id' => $career->id,
            'procedencia' => 'interna',
            'tipo_institucion' => 'publica',
            'periodo_cursado' => '1',
        ]);

        $this->cleanup();
        $this->cleanup();

        $this->assertFalse($career->refresh()->activa);
        $this->assertFalse($faculty->refresh()->activa);
        $this->assertSame($career->id, $background->refresh()->carrera_origen_id);
        $this->assertModelExists($student);
    }

    private function cleanup(): void
    {
        $migration = require database_path('migrations/2026_10_28_135804_narrow_initial_academic_catalog_to_administrative_faculty.php');
        $migration->up();
    }
}
