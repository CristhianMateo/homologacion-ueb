<?php

namespace Tests\Feature;

use App\Models\Carrera;
use App\Models\DocumentoRequeridoProceso;
use App\Models\Modalidad;
use App\Models\Role;
use App\Models\Solicitud;
use App\Models\TramiteProceso;
use App\Models\User;
use App\Notifications\TemporaryPasswordNotification;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EndToEndHomologacionTest extends TestCase
{
    use RefreshDatabase;

    public function test_complete_http_flow_from_administration_to_student_and_coordinator(): void
    {
        Storage::fake('local');
        Notification::fake();
        $this->seed(DatabaseSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('administrador');
        $this->asUser($admin);

        $coordinatorId = $this->postJson('/api/v1/admin/users', $this->userPayload('coordinador', [
            'nombres_completos' => 'Coordinador Integral', 'cedula' => '0900000100',
            'email' => 'coordinador.integral@ueb.edu.ec',
        ]))->assertCreated()->json('data.id');

        $career = Carrera::query()->create(['nombre' => 'Ingeniería Integral']);
        $this->putJson("/api/v1/admin/coordinators/{$coordinatorId}/careers", ['carrera_ids' => [$career->id]])->assertOk();
        $process = TramiteProceso::query()->firstOrFail();
        DocumentoRequeridoProceso::query()->create([
            'tramite_proceso_id' => $process->id, 'carrera_id' => $career->id,
            'origen_configuracion' => 'coordinador', 'nombre_documento' => 'Certificado académico',
        ]);

        $modality = Modalidad::firstOrFail();
        $career->modalidades()->attach($modality);
        $coordinator = User::query()->findOrFail($coordinatorId);
        $this->asUser($coordinator);
        $studentId = $this->postJson('/api/v1/coordinator/students', [
            'nombres_completos' => 'Estudiante Integral', 'tipo_identificacion' => 'cedula', 'cedula' => '0900000118',
            'email' => 'estudiante.integral@example.com', 'numero_celular' => '0991234567',
            'carrera_id' => $career->id, 'modalidad_id' => $modality->id, 'tramite_proceso_id' => $process->id,
            'procedencia' => 'externa', 'universidad_origen' => 'Universidad de origen', 'carrera_origen' => 'Tecnologías',
            'tipo_institucion' => 'publica', 'periodo_cursado' => 'Primer ciclo / semestre',
        ])->assertCreated()->json('data.id');
        $student = User::findOrFail($studentId);
        $request = $student->solicitudesComoEstudiante()->sole();
        $solicitudId = $request->id;
        $documentId = $request->documentos()->firstOrFail()->id;
        $this->patchJson("/api/v1/coordinator/documents/{$documentId}/review", ['estado' => 'presentado'])->assertOk();
        $this->patchJson("/api/v1/coordinator/documents/{$documentId}/review", ['estado' => 'aprobado'])->assertOk();
        $originCurriculumId = $this->postJson('/api/v1/coordinator/curricula', [
            'nombre' => 'Malla de origen integral', 'tipo' => 'origen',
            'carrera_id' => $career->id, 'estudiante_id' => $studentId,
        ])->assertCreated()->json('data.id');
        $destinationCurriculumId = $this->postJson('/api/v1/coordinator/curricula', [
            'nombre' => 'Malla institucional integral', 'tipo' => 'institucional',
            'carrera_id' => $career->id, 'activa' => true,
        ])->assertCreated()->json('data.id');
        $originSubjectId = $this->postJson("/api/v1/coordinator/curricula/{$originCurriculumId}/subjects", $this->subjectPayload('ORI-101'))
            ->assertCreated()->json('data.id');
        $destinationSubjectId = $this->postJson("/api/v1/coordinator/curricula/{$destinationCurriculumId}/subjects", $this->subjectPayload('DES-101'))
            ->assertCreated()->json('data.id');
        $this->postJson("/api/v1/coordinator/solicitudes/{$solicitudId}/comparisons", [
            'asignaturas_origen_ids' => [$originSubjectId], 'asignatura_destino_id' => $destinationSubjectId,
            'porcentaje_coincidencia' => 100, 'observacion' => 'Contenidos revisados manualmente.',
        ])->assertCreated();
        $this->postJson("/api/v1/coordinator/solicitudes/{$solicitudId}/compare-curricula", [
            'malla_origen_id' => $originCurriculumId, 'malla_destino_id' => $destinationCurriculumId,
        ])->assertCreated()->assertJsonPath('data.total_creditos_reconocidos', 4);
        $this->postJson("/api/v1/coordinator/solicitudes/{$solicitudId}/technical-report")->assertCreated();
        $this->assertSame('terminado', Solicitud::query()->findOrFail($solicitudId)->ultimoHistorialEstado->estadoSolicitud->nombre);
        $this->asUser($student);
        $this->get("/api/v1/student/solicitudes/{$solicitudId}/informe/download", ['Accept' => 'application/json'])
            ->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    /** @param array<string, string> $overrides
     * @return array<string, mixed>
     */
    private function userPayload(string $role, array $overrides): array
    {
        return [
            'tipo_identificacion' => 'cedula',
            'nombres_completos' => 'Usuario Integral', 'cedula' => '0900000191',
            'email' => 'usuario.integral@example.com', 'numero_celular' => '0990000101',
            'rol_id' => Role::query()->where('nombre', $role)->firstOrFail()->id,
            ...$overrides,
        ];
    }

    /** @return array<string, int|string> */
    private function subjectPayload(string $code): array
    {
        return [
            'codigo_asignatura' => $code, 'nombre_asignatura' => 'Materia integral',
            'numero_creditos' => 4, 'nivel_ciclo' => 'primero', 'hr_carga_horaria' => 64,
        ];
    }

    private function asUser(User $user): void
    {
        Auth::forgetGuards();
        if ($user->fresh()->must_change_password) {
            $password = null;
            Notification::assertSentTo($user, TemporaryPasswordNotification::class, function ($notification) use (&$password): bool {
                $password = $notification->temporaryPassword;

                return true;
            });
            $this->withToken($user->createToken('activation')->plainTextToken)->postJson('/api/v1/change-password', ['current_password' => $password, 'password' => 'Permanent123456!', 'password_confirmation' => 'Permanent123456!'])->assertOk();
            Auth::forgetGuards();
        }
        $this->withToken($user->createToken('test')->plainTextToken);
    }
}
