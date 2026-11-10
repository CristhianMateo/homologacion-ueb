<?php

namespace Tests\Feature;

use App\Models\AntecedenteAcademico;
use App\Models\Carrera;
use App\Models\DocumentoRequeridoProceso;
use App\Models\Facultad;
use App\Models\Modalidad;
use App\Models\Role;
use App\Models\Solicitud;
use App\Models\StudentRegister;
use App\Models\TramiteProceso;
use App\Models\User;
use App\Notifications\AccountActivationNotification;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\PreparesOfficialReports;
use Tests\TestCase;

class EndToEndHomologacionTest extends TestCase
{
    use PreparesOfficialReports;
    use RefreshDatabase;

    public function test_http_flow_from_account_activation_to_academic_analysis_waits_for_signature(): void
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

        $faculty = Facultad::create(['nombre' => 'Facultad integral', 'activa' => true]);
        $career = Carrera::query()->create(['nombre' => 'Ingeniería Integral', 'facultad_id' => $faculty->id]);
        $secretary = User::factory()->create();
        $secretary->assignRole('secretaria');
        $secretary->carrerasSecretaria()->attach($career);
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
            'procedencia' => 'interna', 'carrera_origen_id' => $career->id, 'universidad_origen' => AntecedenteAcademico::UEB_NAME, 'carrera_origen' => 'Tecnologías',
            'tipo_institucion' => 'publica', 'periodo_cursado' => 'Primer ciclo / semestre',
        ])->assertCreated()->json('data.id');
        $student = User::findOrFail($studentId);
        $request = $student->solicitudesComoEstudiante()->sole();
        $solicitudId = $request->id;
        $this->assertSame(0, $request->documentos()->count());
        $this->assertSame('en_proceso', $request->ultimoHistorialEstado->estadoSolicitud->nombre);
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
        $register = StudentRegister::where('user_id', $studentId)->sole();
        $this->putJson('/api/v1/coordinator/academic-grades/'.$register->id, ['malla_id' => $originCurriculumId, 'ciclo' => 1, 'version' => 0, 'notas' => [$originSubjectId => 8.5], 'completar' => true])->assertOk();
        $this->postJson("/api/v1/coordinator/solicitudes/{$solicitudId}/comparisons", [
            'asignaturas_origen_ids' => [$originSubjectId], 'asignatura_destino_id' => $destinationSubjectId,
            'porcentaje_coincidencia' => 100, 'observacion' => 'Contenidos revisados manualmente.',
        ])->assertCreated();
        $this->postJson("/api/v1/coordinator/solicitudes/{$solicitudId}/compare-curricula", [
            'malla_origen_id' => $originCurriculumId, 'malla_destino_id' => $destinationCurriculumId,
        ])->assertCreated()->assertJsonPath('data.total_creditos_reconocidos', 4);
        Solicitud::findOrFail($solicitudId)->carrera->update(['nombre' => 'Administración de Empresas']);
        $this->publishOfficialReportViaHttp($solicitudId)->assertCreated();
        $this->assertSame('decanato_informe_pendiente_firma', Solicitud::query()->findOrFail($solicitudId)->ultimoHistorialEstado->estadoSolicitud->nombre);
        $this->asUser($student);
        $this->get("/api/v1/student/solicitudes/{$solicitudId}/informe/download", ['Accept' => 'application/json'])
            ->assertStatus(409);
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
            $activationToken = null;
            Notification::assertSentTo($user, AccountActivationNotification::class, function ($notification) use (&$activationToken): bool {
                $activationToken = $notification->token;

                return true;
            });
            $this->postJson('/api/v1/reset-password', ['email' => $user->email, 'token' => $activationToken, 'password' => 'Permanent123456!', 'password_confirmation' => 'Permanent123456!'])->assertOk();
            Auth::forgetGuards();
        }
        $this->withToken($user->createToken('test')->plainTextToken);
    }
}
