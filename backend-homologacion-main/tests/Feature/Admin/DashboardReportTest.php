<?php

namespace Tests\Feature\Admin;

use App\Models\Carrera;
use App\Models\EstadoSolicitud;
use App\Models\HistorialEstadoSolicitud;
use App\Models\Solicitud;
use App\Models\StudentImport;
use App\Models\StudentRegister;
use App\Models\TramiteProceso;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class DashboardReportTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_dashboard_returns_database_backed_user_and_request_statistics(): void
    {
        $admin = $this->authenticateAdministrator();
        $student = User::factory()->create(['cuenta_activa' => false]);
        $student->assignRole('Estudiante');
        $this->createSolicitud($student, 'pendiente');

        $response = $this->getJson('/api/v1/admin/dashboard')->assertOk();

        $response->assertJsonPath('data.usuarios.total', User::query()->count())
            ->assertJsonPath('data.usuarios.inactivos', 1)
            ->assertJsonPath('data.solicitudes.total', 1);
        $this->assertTrue($admin->cuenta_activa);
    }

    public function test_request_report_applies_filters_and_returns_consistent_aggregates_and_pagination(): void
    {
        $this->authenticateAdministrator();
        $matchingStudent = User::factory()->create(['nombres_completos' => 'Reporte Coincidente']);
        $matchingStudent->assignRole('Estudiante');
        $otherStudent = User::factory()->create(['nombres_completos' => 'Reporte Otro']);
        $otherStudent->assignRole('Estudiante');
        $matching = $this->createSolicitud($matchingStudent, 'aprobado');
        $this->createSolicitud($otherStudent, 'pendiente');

        $this->getJson('/api/v1/admin/reports/solicitudes?estado=aprobado&estudiante=Coincidente&per_page=1')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.registros.0.id', $matching->id)
            ->assertJsonPath('data.paginacion.total', 1)
            ->assertJsonPath('data.filtros_aplicados.estado', 'aprobado');
    }

    public function test_dashboard_counts_registered_students_and_confirmed_imports_without_exposing_rows(): void
    {
        $admin = $this->authenticateAdministrator();
        $career = Carrera::query()->create(['nombre' => 'Contabilidad', 'activa' => true]);
        $record = StudentRegister::create([
            'tipo_identificacion' => 'pasaporte', 'cedula' => 'ADMIN001',
            'nombres' => 'Ana', 'apellidos' => 'Pérez Ríos', 'email' => 'padron@example.test',
            'carrera_id' => $career->id,
            'ciclo_academico' => 3, 'importado_por_id' => $admin->id,
        ]);
        $batch = StudentImport::create([
            'usuario_id' => $admin->id, 'filas' => [['datos' => ['cedula' => 'PRIVATE']]],
            'confirmado_at' => now(), 'expires_at' => now()->addHour(),
            'resultado' => ['creados' => 1, 'existentes' => 0, 'errores' => 2],
        ]);
        StudentImport::create(['usuario_id' => $admin->id, 'filas' => [], 'expires_at' => now()->addHour()]);

        $this->getJson('/api/v1/admin/dashboard')->assertOk()
            ->assertJsonPath('data.estudiantes.total', 1)
            ->assertJsonPath('data.importaciones.total', 1)
            ->assertJsonPath('data.importaciones.recientes.0.id', $batch->id)
            ->assertJsonPath('data.importaciones.recientes.0.resultado.errores', 2)
            ->assertJsonMissingPath('data.importaciones.recientes.0.filas')
            ->assertJsonPath('data.usuarios_recientes.0.id', $admin->id)
            ->assertJsonMissingPath('data.usuarios_recientes.0.password');
        $this->getJson('/api/v1/admin/student-register?search=P%C3%A9rez%20R%C3%ADos')->assertOk()
            ->assertJsonPath('data.0.id', $record->id)->assertJsonPath('data.0.ciclo_academico', 3);
    }

    public function test_import_history_is_paginated_and_refuses_non_administrators(): void
    {
        $admin = $this->authenticateAdministrator();
        $batch = StudentImport::create([
            'usuario_id' => $admin->id, 'filas' => [['datos' => ['email' => 'private@example.test']]],
            'confirmado_at' => now(), 'expires_at' => now()->addHour(),
            'resultado' => ['creados' => 2, 'existentes' => 1, 'errores' => 0],
        ]);

        $this->getJson('/api/v1/admin/student-imports')->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $batch->id)
            ->assertJsonMissingPath('data.0.filas');
        $this->getJson('/api/v1/admin/student-imports?page=0')->assertUnprocessable();

        $student = User::factory()->create();
        $student->assignRole('estudiante');
        Auth::forgetGuards();
        $this->withToken($student->createToken('test')->plainTextToken);
        $this->getJson('/api/v1/admin/student-imports')->assertForbidden();
        $this->getJson('/api/v1/admin/dashboard')->assertForbidden();
    }

    private function authenticateAdministrator(): User
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('Administrador');
        $this->withToken($admin->createToken('test')->plainTextToken);

        return $admin;
    }

    private function createSolicitud(User $student, string $state): Solicitud
    {
        $solicitud = Solicitud::query()->create([
            'estudiante_id' => $student->id,
            'tramite_proceso_id' => TramiteProceso::query()->firstOrFail()->id,
            'procedencia_estudios' => 'Universidad de origen',
        ]);
        HistorialEstadoSolicitud::query()->create([
            'solicitud_id' => $solicitud->id,
            'estado_solicitud_id' => EstadoSolicitud::query()->where('nombre', $state)->firstOrFail()->id,
        ]);

        return $solicitud;
    }
}
