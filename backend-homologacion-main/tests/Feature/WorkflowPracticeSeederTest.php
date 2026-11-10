<?php

namespace Tests\Feature;

use App\Models\AsignaturaCredito;
use App\Models\Carrera;
use App\Models\CoordinadorCarrera;
use App\Models\Facultad;
use App\Models\InstitutionalTemplate;
use App\Models\MallaCurricular;
use App\Models\Modalidad;
use App\Models\Role;
use App\Models\Solicitud;
use App\Models\StudentRegister;
use App\Models\TramiteProceso;
use App\Models\User;
use Database\Seeders\EstadoDocumentoSeeder;
use Database\Seeders\EstadoSolicitudSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TipoProcesoSeeder;
use Database\Seeders\TipoTramiteSeeder;
use Database\Seeders\TramiteProcesoSeeder;
use Database\Seeders\WorkflowPracticeSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class WorkflowPracticeSeederTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function staff(): array
    {
        Storage::fake('local');
        $this->seed([RoleSeeder::class, TipoTramiteSeeder::class, TipoProcesoSeeder::class, EstadoDocumentoSeeder::class, EstadoSolicitudSeeder::class, TramiteProcesoSeeder::class]);
        $admin = User::factory()->create();
        $admin->assignRole('administrador');
        $coordinator = User::factory()->create();
        $coordinator->assignRole('coordinador');
        $secretary = User::factory()->create();
        $secretary->assignRole('secretaria');
        $faculty = Facultad::create(['nombre' => 'Facultad de prueba', 'activa' => true]);
        $career = Carrera::create(['nombre' => 'Administracion de Empresas', 'facultad_id' => $faculty->id, 'activa' => true]);
        $modality = Modalidad::firstOrCreate(['nombre' => 'Presencial'], ['activa' => true]);
        $career->modalidades()->attach($modality);
        $assignment = CoordinadorCarrera::create(['coordinador_id' => $coordinator->id, 'carrera_id' => $career->id]);
        $secretary->carrerasSecretaria()->attach($career);

        return compact('admin', 'coordinator', 'secretary', 'career', 'modality', 'assignment');
    }

    public function test_preload_keeps_existing_staff_and_roles_and_does_not_send_mail_or_finish_processes(): void
    {
        $staff = $this->staff();
        Notification::fake();
        $roles = Role::orderBy('id')->get()->toJson();
        $accounts = User::orderBy('id')->get()->map(fn ($u) => $u->getRawOriginal())->all();
        $this->seed(WorkflowPracticeSeeder::class);

        $this->assertSame($roles, Role::orderBy('id')->get()->toJson());
        foreach ($accounts as $account) {
            $this->assertSame($account, User::findOrFail($account['id'])->getRawOriginal());
        }
        $this->assertDatabaseCount('users', 5);
        $this->assertDatabaseCount('student_registers', 2);
        $this->assertDatabaseCount('mallas_curriculares', 3);
        $this->assertDatabaseCount('asignaturas_creditos', 14);
        $this->assertDatabaseCount('temas_silabo_asignaturas', 39);
        $this->assertDatabaseCount('institutional_templates', 3);
        $this->assertSame(0, InstitutionalTemplate::whereNotNull('validado_at')->count());
        $this->assertDatabaseCount('solicitudes', 0);
        $this->assertDatabaseCount('resultados_solicitud', 0);
        $this->assertDatabaseCount('expediente_documentos', 0);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseHas('student_registers', ['cedula' => 'RECO2026002', 'numero_celular' => null, 'carrera_id' => $staff['career']->id]);
        Storage::disk('local')->assertExists(['pruebas-flujo/estudiantes.csv', 'pruebas-flujo/materias-destino.csv', 'pruebas-flujo/materias-homologacion.csv', 'pruebas-flujo/materias-reconocimiento.csv']);
        Notification::assertNothingSent();
        $this->postJson('/api/v1/login', ['email' => 'homologacion.prueba@example.test', 'password' => WorkflowPracticeSeeder::INITIAL_PASSWORD])->assertOk()->assertJsonPath('user.must_change_password', true);
    }

    public function test_students_can_start_both_procedures_and_use_the_preloaded_comparison_subjects(): void
    {
        $staff = $this->staff();
        Notification::fake();
        $this->seed(WorkflowPracticeSeeder::class);
        $records = StudentRegister::get()->keyBy('cedula');
        $base = ['coordinador_carrera_id' => $staff['assignment']->id, 'modalidad_id' => $staff['modality']->id, 'periodo_cursado' => '3'];
        $homologation = TramiteProceso::whereHas('tipoProceso', fn ($q) => $q->where('nombre', 'otra_universidad'))->firstOrFail();
        $this->withToken($staff['secretary']->createToken('test')->plainTextToken);
        $hId = $this->postJson('/api/v1/secretary/solicitudes', [...$base, 'registro_id' => $records['HOMO2026001']->id, 'tramite_proceso_id' => $homologation->id, 'procedencia' => 'externa', 'universidad_origen' => 'Universidad de Prueba Academica', 'carrera_origen' => $staff['career']->nombre, 'tipo_institucion' => 'publica'])->assertCreated()->json('data.id');
        $this->assertSame('en_recepcion', Solicitud::findOrFail($hId)->ultimoHistorialEstado->estadoSolicitud->nombre);
        $this->assertSame(3, Solicitud::findOrFail($hId)->documentos()->count());

        Auth::forgetGuards();
        $this->withToken($staff['coordinator']->createToken('test')->plainTextToken);
        $recognition = TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'reconocimiento'))->firstOrFail();
        $rId = $this->postJson('/api/v1/coordinator/student-register/solicitudes', [...$base, 'registro_id' => $records['RECO2026002']->id, 'tramite_proceso_id' => $recognition->id, 'procedencia' => 'interna', 'carrera_origen_id' => $staff['career']->id])->assertCreated()->json('data.id');
        $this->assertSame('en_proceso', Solicitud::findOrFail($rId)->ultimoHistorialEstado->estadoSolicitud->nombre);
        $this->assertSame(0, Solicitud::findOrFail($rId)->documentos()->count());
        $origin = MallaCurricular::where('estudiante_id', $records['RECO2026002']->user_id)->firstOrFail();
        $destination = MallaCurricular::where('tipo', 'institucional')->firstOrFail();
        $economics = $origin->asignaturas()->whereIn('codigo_asignatura', ['PF-ORI-103', 'PF-ORI-105'])->pluck('id')->all();
        $target = $destination->asignaturas()->where('codigo_asignatura', 'PF-DES-103')->firstOrFail();
        foreach ($origin->asignaturas->groupBy('nivel_ciclo') as $cycle => $subjects) {
            $this->putJson('/api/v1/coordinator/academic-grades/'.$records['RECO2026002']->id, ['malla_id' => $origin->id, 'ciclo' => (int) $cycle, 'version' => 0, 'notas' => $subjects->mapWithKeys(fn ($subject) => [$subject->id => 8.5])->all(), 'completar' => true])->assertOk();
        }
        $this->postJson('/api/v1/coordinator/solicitudes/'.$rId.'/comparisons', ['asignaturas_origen_ids' => $economics, 'asignatura_destino_id' => $target->id, 'porcentaje_coincidencia' => 90])->assertCreated()->assertJsonPath('data.creditos_origen_total', 4);
        $this->postJson('/api/v1/coordinator/solicitudes/'.$rId.'/comparisons', ['asignaturas_origen_ids' => [$origin->asignaturas()->where('codigo_asignatura', 'PF-ORI-101')->value('id')], 'asignatura_destino_id' => $destination->asignaturas()->where('codigo_asignatura', 'PF-DES-101')->value('id'), 'porcentaje_coincidencia' => 100])->assertCreated();
    }

    public function test_repeating_the_preload_preserves_passwords_progress_and_customized_subjects(): void
    {
        $this->staff();
        Notification::fake();
        $this->seed(WorkflowPracticeSeeder::class);
        $student = User::where('email', 'homologacion.prueba@example.test')->firstOrFail();
        $student->forceFill(['password' => Hash::make('MiClaveNueva2026!'), 'must_change_password' => false])->save();
        $subject = AsignaturaCredito::firstOrFail();
        $subject->update(['nombre_asignatura' => 'Contenido ajustado durante la prueba']);
        $template = InstitutionalTemplate::firstOrFail();
        $template->update(['referencia_institucional' => 'Referencia local de prueba']);
        $this->seed(WorkflowPracticeSeeder::class);

        $this->assertDatabaseCount('users', 5);
        $this->assertDatabaseCount('asignaturas_creditos', 14);
        $this->assertDatabaseCount('institutional_templates', 3);
        $this->assertTrue(Hash::check('MiClaveNueva2026!', $student->fresh()->password));
        $this->assertFalse($student->fresh()->must_change_password);
        $this->assertSame('Contenido ajustado durante la prueba', $subject->fresh()->nombre_asignatura);
        $this->assertSame('Referencia local de prueba', $template->fresh()->referencia_institucional);
        Notification::assertNothingSent();
    }

    public function test_missing_existing_staff_stops_before_creating_data_or_roles(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('No se crean roles ni personal.');
        $this->seed(WorkflowPracticeSeeder::class);
    }
}
