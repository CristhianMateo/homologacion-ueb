<?php

namespace Tests\Feature;

use App\Models\DocumentoRequeridoProceso;
use App\Models\Facultad;
use App\Models\MallaCurricular;
use App\Models\Modalidad;
use App\Models\Solicitud;
use App\Models\StudentRegister;
use App\Models\TramiteProceso;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Coordinator\CoordinatorWorkflowTestCase;
use Tests\PreparesOfficialReports;

class ProcessSeparationTest extends CoordinatorWorkflowTestCase
{
    use PreparesOfficialReports;

    public function test_new_recognition_without_checklist_uses_registered_grades_and_prepares_decanato_report(): void
    {
        $c = $this->scenario();
        $c['career']->update(['nombre' => 'Administración de Empresas']);
        [$record, $body] = $this->intake($c, true);
        $faculty = Facultad::create(['nombre' => 'Facultad de reconocimiento', 'activa' => true]);
        $c['career']->update(['facultad_id' => $faculty->id]);
        $secretary = User::factory()->create();
        $secretary->assignRole('secretaria');
        $secretary->carrerasSecretaria()->attach($c['career']);
        $id = $this->postJson('/api/v1/coordinator/student-register/solicitudes', $body)->assertCreated()->json('data.id');
        $solicitud = Solicitud::findOrFail($id);
        $origin = MallaCurricular::create(['nombre' => 'Origen de prueba', 'tipo' => 'origen', 'estudiante_id' => $solicitud->estudiante_id, 'carrera_id' => $c['career']->id, 'creador_id' => $c['coordinator']->id]);
        $destination = MallaCurricular::create(['nombre' => 'Destino de prueba', 'tipo' => 'institucional', 'carrera_id' => $c['career']->id, 'creador_id' => $c['coordinator']->id]);
        $source = $origin->asignaturas()->create(['codigo_asignatura' => 'OR-1', 'nombre_asignatura' => 'Programación', 'numero_creditos' => 4, 'nivel_ciclo' => 'primero']);
        $target = $destination->asignaturas()->create(['codigo_asignatura' => 'DE-1', 'nombre_asignatura' => 'Programación de destino', 'numero_creditos' => 4, 'nivel_ciclo' => 'primero']);
        $this->putJson('/api/v1/coordinator/academic-grades/'.$record->id, ['malla_id' => $origin->id, 'ciclo' => 1, 'version' => 0, 'notas' => [$source->id => 8.5], 'completar' => true])->assertOk();
        $url = '/api/v1/coordinator/solicitudes/'.$id;
        $this->postJson($url.'/comparisons', ['asignaturas_origen_ids' => [$source->id], 'asignatura_destino_id' => $target->id, 'porcentaje_coincidencia' => 90])->assertCreated();
        $this->postJson($url.'/compare-curricula', ['malla_origen_id' => $origin->id, 'malla_destino_id' => $destination->id])->assertCreated();
        $this->postJson($url.'/state', ['estado' => 'pendiente_entrega'])->assertStatus(409);
        $this->publishOfficialReportViaHttp($id)->assertCreated();
        $this->assertSame('decanato_informe_pendiente_firma', $solicitud->fresh()->ultimoHistorialEstado->estadoSolicitud->nombre);
        $this->assertSame($secretary->id, $solicitud->fresh()->secretaria_id);
        $this->assertSame(0, $solicitud->documentos()->count());
        $this->get($url.'/technical-report')->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    private function intake(array $c, bool $recognition): array
    {
        Notification::fake();
        if (! $recognition) {
            $faculty = Facultad::create(['nombre' => 'Facultad de prueba del proceso', 'activa' => true]);
            $c['career']->update(['facultad_id' => $faculty->id]);
        }
        $c['solicitud']->documentos()->firstOrFail()->documentoRequerido->update(['origen_configuracion' => 'administrador']);
        $record = StudentRegister::create(['tipo_identificacion' => 'pasaporte', 'cedula' => 'SEP001', 'nombres' => 'Ana', 'apellidos' => 'Perez', 'email' => 'separacion@example.test', 'carrera_id' => $c['career']->id, 'importado_por_id' => $c['coordinator']->id]);
        $modality = Modalidad::firstOrFail();
        $c['career']->modalidades()->syncWithoutDetaching([$modality->id]);
        $process = TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', $recognition ? 'reconocimiento' : 'homologacion'))->when(! $recognition, fn ($q) => $q->whereHas('tipoProceso', fn ($t) => $t->where('nombre', 'otra_universidad')))->firstOrFail();

        return [$record, [
            'registro_id' => $record->id, 'coordinador_carrera_id' => $c['assignment']->id,
            'tramite_proceso_id' => $process->id, 'modalidad_id' => $modality->id,
            'procedencia' => $recognition ? 'interna' : 'externa', 'carrera_origen_id' => $recognition ? $c['career']->id : null, 'universidad_origen' => 'Universidad de prueba',
            'carrera_origen' => 'Sistemas', 'tipo_institucion' => 'publica', 'periodo_cursado' => 'Primer ciclo / semestre',
        ]];
    }

    public function test_coordinator_starts_recognition_without_administrator_requirements_or_secretary(): void
    {
        $c = $this->scenario();
        [$record, $body] = $this->intake($c, true);
        $id = $this->postJson('/api/v1/coordinator/student-register/solicitudes', $body)->assertCreated()->json('data.id');
        $s = Solicitud::findOrFail($id);
        $this->assertNull($s->secretaria_id);
        $this->assertSame('en_proceso', $s->ultimoHistorialEstado->estadoSolicitud->nombre);
        $this->assertSame(0, $s->documentos()->count());
        $this->assertSame($record->fresh()->user_id, $s->estudiante_id);
        $this->assertSame($c['coordinator']->id, $s->coordinador_id);
        $this->postJson('/api/v1/coordinator/student-register/solicitudes', $body)->assertStatus(409);
        $this->getJson('/api/v1/coordinator/solicitudes?tipo_tramite=homologacion')->assertOk()->assertJsonCount(0, 'data');
        $this->assertDatabaseHas('movimientos_expediente', ['solicitud_id' => $id, 'usuario_id' => $c['coordinator']->id, 'tipo' => 'apertura']);
    }

    public function test_recognition_ignores_even_coordinator_requirements_and_starts_analysis_directly(): void
    {
        $c = $this->scenario();
        [, $body] = $this->intake($c, true);
        $custom = DocumentoRequeridoProceso::create(['nombre_documento' => 'Justificación del reconocimiento', 'carrera_id' => $c['career']->id, 'tramite_proceso_id' => $body['tramite_proceso_id'], 'origen_configuracion' => 'coordinador', 'obligatorio' => true, 'activo' => true]);
        $id = $this->postJson('/api/v1/coordinator/student-register/solicitudes', $body)->assertCreated()->json('data.id');
        $s = Solicitud::findOrFail($id);
        $this->assertSame('en_proceso', $s->ultimoHistorialEstado->estadoSolicitud->nombre);
        $this->assertSame(0, $s->documentos()->count());
        $this->assertDatabaseHas('documentos_requeridos_proceso', ['id' => $custom->id]);
    }

    public function test_wrong_role_and_foreign_assignment_do_not_create_partial_accounts(): void
    {
        $c = $this->scenario();
        [, $body] = $this->intake($c, false);
        $count = User::count();
        $this->postJson('/api/v1/coordinator/student-register/solicitudes', $body)->assertForbidden();
        $this->assertSame($count, User::count());
        $recognition = TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'reconocimiento'))->firstOrFail();
        $this->postJson('/api/v1/coordinator/student-register/solicitudes', [...$body, 'tramite_proceso_id' => $recognition->id, 'procedencia' => 'interna', 'carrera_origen_id' => $c['career']->id, 'coordinador_carrera_id' => $c['otherAssignment']->id])->assertForbidden();
        $secretary = User::factory()->create();
        $secretary->assignRole('secretaria');
        $secretary->carrerasSecretaria()->attach($c['career']);
        $this->asUser($secretary);
        $this->postJson('/api/v1/secretary/solicitudes', [...$body, 'tramite_proceso_id' => $recognition->id, 'procedencia' => 'interna', 'carrera_origen_id' => $c['career']->id])->assertForbidden();
        $this->assertNull(StudentRegister::sole()->user_id);
        $this->getJson('/api/v1/secretary/catalog')->assertOk()->assertJsonMissing(['tipo_tramite' => 'reconocimiento']);
    }

    public function test_secretary_starts_homologation_with_its_preconfigured_requirements(): void
    {
        $c = $this->scenario();
        [, $body] = $this->intake($c, false);
        DocumentoRequeridoProceso::create(['nombre_documento' => 'Certificado institucional', 'carrera_id' => $c['career']->id, 'tramite_proceso_id' => $body['tramite_proceso_id'], 'origen_configuracion' => 'administrador', 'activo' => true, 'obligatorio' => true]);
        $secretary = User::factory()->create();
        $secretary->assignRole('secretaria');
        $secretary->carrerasSecretaria()->attach($c['career']);
        $this->asUser($secretary);
        $id = $this->postJson('/api/v1/secretary/solicitudes', $body)->assertCreated()->json('data.id');
        $s = Solicitud::findOrFail($id);
        $this->assertSame($secretary->id, $s->secretaria_id);
        $this->assertSame('en_recepcion', $s->ultimoHistorialEstado->estadoSolicitud->nombre);
        $this->assertSame(1, $s->documentos()->count());
    }
}
