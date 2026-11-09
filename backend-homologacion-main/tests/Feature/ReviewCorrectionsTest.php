<?php

namespace Tests\Feature;

use App\Models\AntecedenteAcademico;
use App\Models\Facultad;
use App\Models\Modalidad;
use App\Models\Solicitud;
use App\Models\StudentRegister;
use App\Models\TramiteProceso;
use App\Models\User;
use App\Services\StudentImportService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Coordinator\CoordinatorWorkflowTestCase;

class ReviewCorrectionsTest extends CoordinatorWorkflowTestCase
{
    private function manualBody(array $c): array
    {
        $faculty = Facultad::create(['nombre' => 'Facultad para revisión', 'activa' => true]);
        $c['career']->update(['facultad_id' => $faculty->id, 'numero_ciclos' => 8]);

        return ['tipo_identificacion' => 'pasaporte', 'cedula' => 'REVIEW001', 'nombres' => 'Ana', 'apellidos' => 'Pérez', 'email' => 'review@example.test', 'numero_celular' => null, 'facultad_id' => $faculty->id, 'carrera_id' => $c['career']->id, 'ciclo_academico' => 3, 'confirmar' => true];
    }

    private function intake(array $c): array
    {
        Notification::fake();
        $body = $this->manualBody($c);
        $record = StudentRegister::create([...collect($body)->except(['facultad_id', 'confirmar'])->all(), 'importado_por_id' => $c['coordinator']->id]);
        $modality = Modalidad::firstOrFail();
        $c['career']->modalidades()->syncWithoutDetaching([$modality->id]);
        $process = TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'reconocimiento'))->firstOrFail();

        return ['registro_id' => $record->id, 'coordinador_carrera_id' => $c['assignment']->id, 'tramite_proceso_id' => $process->id, 'modalidad_id' => $modality->id, 'procedencia' => 'interna', 'carrera_origen_id' => $c['career']->id, 'periodo_cursado' => '3'];
    }

    public function test_manual_registration_creates_only_one_register_without_accounts_or_processes(): void
    {
        $c = $this->scenario();
        Notification::fake();
        $body = $this->manualBody($c);
        $users = User::count();
        $processes = Solicitud::count();
        $url = '/api/v1/coordinator/student-register';
        $this->postJson($url, $body)->assertCreated()->assertJsonPath('data.ciclo_academico', 3)->assertJsonPath('data.numero_celular', null);
        $this->postJson($url, $body)->assertUnprocessable()->assertJsonValidationErrors('registro');
        $this->assertDatabaseCount('student_registers', 1);
        $this->assertSame($users, User::count());
        $this->assertSame($processes, Solicitud::count());
        Notification::assertNothingSent();
    }

    public function test_manual_registration_rejects_foreign_careers_wrong_faculties_and_invalid_cycles(): void
    {
        $c = $this->scenario();
        $body = $this->manualBody($c);
        $url = '/api/v1/coordinator/student-register';
        $this->postJson($url, [...$body, 'confirmar' => false])->assertUnprocessable()->assertJsonValidationErrors('confirmar');
        $this->postJson($url, [...$body, 'carrera_id' => $c['otherCareer']->id])->assertUnprocessable()->assertJsonValidationErrors('carrera_id');
        $otherFaculty = Facultad::create(['nombre' => 'Otra facultad de revisión']);
        $this->postJson($url, [...$body, 'facultad_id' => $otherFaculty->id])->assertUnprocessable()->assertJsonValidationErrors('carrera_id');
        $this->postJson($url, [...$body, 'ciclo_academico' => 9])->assertUnprocessable()->assertJsonValidationErrors('ciclo_academico');
        $this->assertDatabaseCount('student_registers', 0);
        $this->asUser($c['student']);
        $this->postJson($url, $body)->assertForbidden();
    }

    public function test_admin_manual_registration_accepts_active_career_and_optional_cycle(): void
    {
        $c = $this->scenario();
        $body = $this->manualBody($c);
        $admin = User::factory()->create();
        $admin->assignRole('administrador');
        $this->asUser($admin);
        $this->postJson('/api/v1/admin/student-register', [...$body, 'ciclo_academico' => null])->assertCreated()->assertJsonPath('data.ciclo_academico', null);
    }

    public function test_csv_optional_cycle_preserves_old_files_and_existing_assignments(): void
    {
        $c = $this->scenario();
        $this->manualBody($c);
        $service = app(StudentImportService::class);
        $row = 'pasaporte,CSVREV01,Ana,Perez,csvreview@example.test,,Software';
        $old = $service->preview(UploadedFile::fake()->createWithContent('old.csv', implode(',', StudentImportService::HEADERS)."\n".$row), null, $c['coordinator']);
        $this->assertSame('nuevo', $old->filas[0]['estado']);
        $new = $service->preview(UploadedFile::fake()->createWithContent('new.csv', implode(',', StudentImportService::HEADERS_WITH_CYCLE)."\n".$row.',8'), null, $c['coordinator']);
        $service->confirm($new->id, $c['coordinator']);
        $this->assertEquals(8, StudentRegister::sole()->ciclo_academico);
        $repeat = $service->preview(UploadedFile::fake()->createWithContent('repeat.csv', implode(',', StudentImportService::HEADERS_WITH_CYCLE)."\n".$row.',2'), null, $c['coordinator']);
        $this->assertSame('existente', $repeat->filas[0]['estado']);
        $this->assertEquals(8, $repeat->filas[0]['cambios']['ciclo_academico']['antes']);
        $this->assertEquals(2, $repeat->filas[0]['cambios']['ciclo_academico']['despues']);
        $service->confirm($repeat->id, $c['coordinator']);
        $this->assertEquals(2, StudentRegister::sole()->ciclo_academico);
        foreach (['9', '0', 'abc'] as $cycle) {
            $bad = $service->preview(UploadedFile::fake()->createWithContent('invalid.csv', implode(',', StudentImportService::HEADERS_WITH_CYCLE)."\n".$row.','.$cycle), null, $c['coordinator']);
            $this->assertSame('existente', $bad->filas[0]['estado']);
            $this->assertNotEmpty($bad->filas[0]['advertencias']);
            $service->confirm($bad->id, $c['coordinator'], true);
            $this->assertEquals(2, StudentRegister::sole()->ciclo_academico);
        }
    }

    public function test_recognition_rejects_external_studies_and_unassigned_origins_without_partial_accounts(): void
    {
        $c = $this->scenario();
        $body = $this->intake($c);
        $users = User::count();
        $url = '/api/v1/coordinator/student-register/solicitudes';
        $this->postJson($url, [...$body, 'procedencia' => 'externa', 'universidad_origen' => 'Otra universidad'])->assertUnprocessable()->assertJsonValidationErrors('procedencia');
        $this->postJson($url, [...$body, 'carrera_origen_id' => $c['otherCareer']->id])->assertUnprocessable()->assertJsonValidationErrors('carrera_origen_id');
        $this->assertSame($users, User::count());
        $this->assertNull(StudentRegister::sole()->user_id);
        $this->getJson('/api/v1/coordinator/student-register/catalog')->assertOk()->assertJsonCount(1, 'data.carreras')->assertJsonCount(1, 'data.carreras_origen')->assertJsonPath('data.carreras_origen.0.id', $c['career']->id);
        $id = $this->postJson($url, $body)->assertCreated()->json('data.id');
        $this->assertDatabaseHas('solicitudes', ['id' => $id, 'procedencia_origen' => 'interna', 'procedencia_estudios' => AntecedenteAcademico::UEB_NAME]);
    }

    public function test_secretary_filters_faculty_and_career_inside_assigned_scope(): void
    {
        $c = $this->scenario();
        $this->intake($c);
        $faculty = $c['career']->fresh()->facultad_id;
        $otherFaculty = Facultad::create(['nombre' => 'Facultad ajena']);
        $c['otherCareer']->update(['facultad_id' => $otherFaculty->id]);
        $secretary = User::factory()->create();
        $secretary->assignRole('secretaria');
        $secretary->carrerasSecretaria()->attach($c['career']);
        $this->asUser($secretary);
        $this->getJson('/api/v1/secretary/catalog')->assertOk()->assertJsonCount(1, 'data.facultades')->assertJsonPath('data.carreras.0.facultad_id', $faculty);
        $this->getJson('/api/v1/secretary/students?facultad_id='.$faculty.'&carrera_id='.$c['career']->id)->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/secretary/students?facultad_id='.$otherFaculty->id)->assertUnprocessable()->assertJsonValidationErrors('facultad_id');
        $this->getJson('/api/v1/secretary/students?facultad_id='.$faculty.'&carrera_id='.$c['otherCareer']->id)->assertUnprocessable()->assertJsonValidationErrors('carrera_id');
    }

    public function test_only_administration_manages_document_requirements_and_only_for_homologation(): void
    {
        $c = $this->scenario();
        $recognition = TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'reconocimiento'))->firstOrFail();
        $homologation = TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'homologacion'))->firstOrFail();
        $body = ['nombre' => 'Documento revisado', 'tramite_proceso_id' => $homologation->id, 'carrera_id' => $c['career']->id, 'activa' => true, 'obligatorio' => true];
        $this->postJson('/api/v1/coordinator/requirements', $body)->assertForbidden();
        $this->putJson('/api/v1/coordinator/requirements/'.$c['solicitud']->documentos()->first()->documento_requerido_proceso_id, $body)->assertForbidden();
        $this->getJson('/api/v1/coordinator/requirements')->assertOk()->assertJsonMissing(['tipo_tramite' => 'reconocimiento']);
        $admin = User::factory()->create();
        $admin->assignRole('administrador');
        $this->asUser($admin);
        $this->postJson('/api/v1/admin/catalogs/requisitos', $body)->assertCreated();
        $this->postJson('/api/v1/admin/catalogs/requisitos', [...$body, 'tramite_proceso_id' => $recognition->id])->assertUnprocessable()->assertJsonValidationErrors('tramite_proceso_id');
    }

    public function test_comparison_modality_cannot_be_supplied_by_client(): void
    {
        $c = $this->scenario('en_proceso');
        $this->postJson('/api/v1/coordinator/solicitudes/'.$c['solicitud']->id.'/comparisons', ['comparison_mode' => '1:2'])->assertUnprocessable()->assertJsonValidationErrors('comparison_mode');
    }

    public function test_legacy_new_request_route_cannot_bypass_internal_recognition_requirement(): void
    {
        $c = $this->scenario('terminado');
        $c['student']->antecedentesAcademicos()->create(['procedencia' => 'externa', 'universidad_origen' => 'Otra universidad', 'carrera_origen' => 'Software', 'tipo_institucion' => 'publica', 'periodo_cursado' => '3']);
        $this->postJson('/api/v1/coordinator/students/'.$c['student']->id.'/solicitudes', ['carrera_id' => $c['career']->id, 'tramite_proceso_id' => $c['solicitud']->tramite_proceso_id])->assertUnprocessable()->assertJsonValidationErrors('procedencia');
        $this->assertSame(1, $c['student']->solicitudesComoEstudiante()->count());
    }

    public function test_external_homologation_cannot_be_changed_to_recognition(): void
    {
        $c = $this->scenario('en_proceso');
        $recognition = $c['solicitud']->tramite_proceso_id;
        $homologation = TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'homologacion'))->firstOrFail();
        $c['solicitud']->update(['tramite_proceso_id' => $homologation->id, 'procedencia_origen' => 'externa', 'carrera_origen' => 'Software']);
        $this->patchJson('/api/v1/coordinator/solicitudes/'.$c['solicitud']->id.'/procedure', ['tramite_proceso_id' => $recognition, 'motivo' => 'Intento de cambiar origen externo', 'confirmar' => true])->assertUnprocessable()->assertJsonValidationErrors('procedencia');
        $this->assertEquals($homologation->id, $c['solicitud']->fresh()->tramite_proceso_id);
        $this->assertSame(1, $c['solicitud']->documentos()->count());
    }

    public function test_homologation_start_rejects_a_mismatched_faculty_atomically(): void
    {
        $c = $this->scenario();
        $body = $this->intake($c);
        $secretary = User::factory()->create();
        $secretary->assignRole('secretaria');
        $secretary->carrerasSecretaria()->attach($c['career']);
        $this->asUser($secretary);
        $wrong = Facultad::create(['nombre' => 'Facultad incorrecta']);
        $process = TramiteProceso::whereHas('tipoProceso', fn ($q) => $q->where('nombre', 'otra_universidad'))->firstOrFail();
        $users = User::count();
        $this->postJson('/api/v1/secretary/solicitudes', [...$body, 'tramite_proceso_id' => $process->id, 'facultad_id' => $wrong->id, 'procedencia' => 'externa', 'universidad_origen' => 'Otra universidad', 'carrera_origen' => 'Software', 'tipo_institucion' => 'publica'])->assertUnprocessable();
        $this->assertSame($users, User::count());
        $this->assertNull(StudentRegister::sole()->user_id);
    }
}
