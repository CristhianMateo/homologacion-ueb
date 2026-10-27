<?php

namespace Tests\Feature;

use App\Models\AntecedenteAcademico;
use App\Models\CoordinadorCarrera;
use App\Models\DocumentoRequeridoProceso;
use App\Models\MallaCurricular;
use App\Models\Modalidad;
use App\Models\TramiteProceso;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Coordinator\CoordinatorWorkflowTestCase;

class AutomaticAcademicWorkflowTest extends CoordinatorWorkflowTestCase
{
    public function test_coordinators_sharing_a_career_cannot_read_or_mutate_each_others_requests(): void
    {
        $c = $this->scenario();
        CoordinadorCarrera::create(['coordinador_id' => $c['otherCoordinator']->id, 'carrera_id' => $c['career']->id]);
        $c['otherSolicitud']->update(['carrera_id' => $c['career']->id]);
        $foreign = $c['otherSolicitud']->id;
        $document = $c['otherSolicitud']->documentos()->firstOrFail();
        $this->getJson('/api/v1/coordinator/solicitudes?carrera='.$c['career']->id)->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/coordinator/reports/solicitudes?carrera='.$c['career']->id)->assertOk()->assertJsonPath('data.total', 1);
        foreach (['', '/documents', '/comparisons', '/result', '/technical-report'] as $suffix) {
            $this->getJson('/api/v1/coordinator/solicitudes/'.$foreign.$suffix)->assertNotFound();
        }
        $this->patchJson('/api/v1/coordinator/documents/'.$document->id.'/review', ['estado' => 'aprobado'])->assertNotFound();
        $this->postJson('/api/v1/coordinator/solicitudes/'.$foreign.'/technical-report')->assertNotFound();
        $this->getJson('/api/v1/coordinator/students/'.$c['otherStudent']->id)->assertNotFound();
        $this->asUser($c['otherCoordinator']);
        $this->getJson('/api/v1/coordinator/solicitudes?carrera='.$c['career']->id)->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $foreign);
        $this->getJson('/api/v1/coordinator/solicitudes/'.$c['solicitud']->id)->assertNotFound();
    }

    public function test_registration_creates_one_private_request_per_procedure_and_updates_do_not_duplicate_it(): void
    {
        Notification::fake();
        $c = $this->scenario();
        $modality = Modalidad::firstOrFail();
        $c['career']->modalidades()->attach($modality);
        foreach (TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'reconocimiento'))->get() as $index => $process) {
            DocumentoRequeridoProceso::firstOrCreate(['tramite_proceso_id' => $process->id, 'carrera_id' => $c['career']->id], ['nombre_documento' => 'Requisito '.$index, 'origen_configuracion' => 'coordinador']);
            $identification = ['0100000009', '0200000008', '0300000007'][$index];
            $payload = ['nombres_completos' => 'Nuevo '.$index, 'tipo_identificacion' => 'cedula', 'cedula' => $identification,
                'email' => 'nuevo'.$index.'@example.test', 'numero_celular' => '0991234567',
                'carrera_id' => $c['career']->id, 'modalidad_id' => $modality->id, 'tramite_proceso_id' => $process->id,
                'procedencia' => 'interna', 'carrera_origen_id' => $c['career']->id, 'universidad_origen' => AntecedenteAcademico::UEB_NAME, 'carrera_origen' => 'Sistemas',
                'tipo_institucion' => 'publica', 'periodo_cursado' => 'Primer ciclo / semestre'];
            if ($process->tipoProceso->nombre === 'carreras_facultad') {
                $payload['procedencia'] = 'interna';
                $payload['carrera_origen_id'] = $c['career']->id;
                $payload['universidad_origen'] = 'Universidad Estatal de Bolívar';
            }
            $id = $this->postJson('/api/v1/coordinator/students', $payload)->assertCreated()->json('data.id');
            $student = User::findOrFail($id);
            $request = $student->solicitudesComoEstudiante()->sole();
            $this->assertTrue($student->must_change_password);
            $this->assertFalse(Hash::check($identification, $student->password));
            $this->assertSame($c['coordinator']->id, $request->coordinador_id);
            $this->assertSame($process->id, $request->tramite_proceso_id);
            $this->assertSame(0, $request->documentos()->count());
            $this->assertSame('en_proceso', $request->ultimoHistorialEstado->estadoSolicitud->nombre);
            $this->assertSame($c['coordinator']->id, $request->ultimoHistorialEstado->usuario_responsable_id);
            $this->putJson('/api/v1/coordinator/students/'.$id, [...$payload, 'nombres_completos' => 'Actualizado'])->assertOk();
            $this->assertSame(1, $student->solicitudesComoEstudiante()->count());
        }
    }

    public function test_coordinator_cannot_start_homologation_or_leave_partial_accounts(): void
    {
        $c = $this->scenario();
        Notification::fake();
        $modality = Modalidad::firstOrFail();
        $c['career']->modalidades()->attach($modality);
        $process = TramiteProceso::orderByDesc('id')->firstOrFail();
        $this->postJson('/api/v1/coordinator/students', [
            'nombres_completos' => 'Sin requisitos', 'tipo_identificacion' => 'cedula', 'cedula' => '0100000009',
            'email' => 'sin-requisitos@example.test', 'numero_celular' => '0991234567', 'carrera_id' => $c['career']->id,
            'modalidad_id' => $modality->id, 'tramite_proceso_id' => $process->id, 'procedencia' => 'externa',
            'universidad_origen' => 'Universidad de Cuenca', 'carrera_origen' => 'Sistemas', 'tipo_institucion' => 'publica',
            'periodo_cursado' => 'Primer ciclo / semestre',
        ])->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'sin-requisitos@example.test']);
        $this->assertDatabaseCount('solicitudes', 2);
        Notification::assertNothingSent();
    }

    public function test_invalid_cedula_is_rejected_on_administrator_and_coordinator_create_and_update_endpoints(): void
    {
        $c = $this->scenario();
        $admin = User::factory()->create();
        $admin->assignRole('administrador');
        $this->asUser($admin);
        $this->postJson('/api/v1/admin/users', ['cedula' => '0160000000', 'tipo_identificacion' => 'cedula'])->assertUnprocessable()->assertJsonValidationErrors('cedula');
        $this->patchJson('/api/v1/admin/users/'.$c['student']->id, ['cedula' => '0160000000'])->assertUnprocessable()->assertJsonValidationErrors('cedula');
        $this->asUser($c['coordinator']);
        foreach (['POST' => '/api/v1/coordinator/students', 'PUT' => '/api/v1/coordinator/students/'.$c['student']->id] as $method => $url) {
            $response = $this->json($method, $url, ['cedula' => '0160000000', 'tipo_identificacion' => 'cedula']);
            $response->assertUnprocessable()->assertJsonValidationErrors('cedula');
            $this->assertStringContainsString('tercer dígito', $response->json('errors.cedula.0'));
        }
        $this->assertSame($c['student']->cedula, $c['student']->fresh()->cedula);
    }

    #[DataProvider('coverageCases')]
    public function test_manual_comparisons_calculate_credits_coverage_and_outcome(int $matches, int $destinationCount, string $conclusion, int $credits): void
    {
        $c = $this->scenario();
        $document = $c['solicitud']->documentos()->firstOrFail();
        $this->patchJson('/api/v1/coordinator/documents/'.$document->id.'/review', ['estado' => 'aprobado'])->assertOk();
        [$origin, $destination] = $this->curricula($c, $matches, $destinationCount);
        $url = '/api/v1/coordinator/solicitudes/'.$c['solicitud']->id;
        $this->registerManual($c, $origin, $destination, $matches);
        $this->postJson($url.'/compare-curricula', ['malla_origen_id' => $origin->id, 'malla_destino_id' => $destination->id, 'conclusion_general' => 'total', 'total_creditos_reconocidos' => 999, 'observacion' => 'Revisión manual: materias sin equivalencia registradas.'])
            ->assertCreated()->assertJsonPath('data.conclusion_general', $conclusion)
            ->assertJsonPath('data.total_creditos_reconocidos', $credits)->assertJsonPath('data.total_creditos_destino', $destinationCount * 4);
        $request = $c['solicitud']->fresh();
        $this->assertSame('revisado', $request->ultimoHistorialEstado->estadoSolicitud->nombre);
        $this->assertSame($matches, $request->comparacionesAsignaturas()->count());
        $this->assertSame(round(100 * $matches / $destinationCount, 2), $request->resultado->porcentaje_cobertura);
        $this->postJson($url.'/compare-curricula', ['malla_origen_id' => $origin->id, 'malla_destino_id' => $destination->id])->assertStatus(409);
        $this->postJson($url.'/state', ['estado' => 'terminado'])->assertStatus(409);
        $this->postJson($url.'/technical-report')->assertCreated();
        $request->refresh();
        $this->assertSame('terminado', $request->ultimoHistorialEstado->estadoSolicitud->nombre);
        $this->assertSame($c['coordinator']->id, $request->ultimoHistorialEstado->usuario_responsable_id);
        $this->assertSame('revisado', $request->ultimoHistorialEstado->etapa_origen);
        $this->assertNotNull($request->ultimoHistorialEstado->created_at);
        $count = $request->historialEstados()->count();
        $this->postJson($url.'/technical-report')->assertCreated();
        $this->assertSame($count, $request->historialEstados()->count());
        $pdf = Storage::disk('local')->get($request->resultado->ruta_informe_tecnico);
        $this->assertStringContainsString('%PDF-1.4', $pdf);
        $this->assertStringContainsString('UNIVERSIDAD ESTATAL DE BOL', $pdf);
        $this->assertStringContainsString('RESULTADO:', $pdf);
        $this->asUser($c['student']);
        $this->get('/api/v1/student/solicitudes/'.$request->id.'/informe/download')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->getJson('/api/v1/student/solicitudes/'.$request->id)->assertOk()->assertJsonPath('data.puede_editar', false)->assertJsonPath('data.estado_actual', 'terminado');
        $this->postJson('/api/v1/student/solicitudes', [])->assertForbidden();
        $this->patchJson('/api/v1/student/solicitudes/'.$request->id, ['procedencia_estudios' => 'Manipulada'])->assertForbidden();
        $this->asUser($c['otherStudent']);
        $this->get('/api/v1/student/solicitudes/'.$request->id.'/informe/download', ['Accept' => 'application/json'])->assertNotFound();
    }

    public static function coverageCases(): array
    {
        return [[0, 3, 'rechazada', 0], [1, 4, 'rechazada', 4], [3, 10, 'parcial', 12], [2, 3, 'parcial', 8], [3, 3, 'total', 12]];
    }

    public function test_manual_matching_does_not_duplicate_destination_with_same_name(): void
    {
        $c = $this->scenario();
        $this->patchJson('/api/v1/coordinator/documents/'.$c['solicitud']->documentos()->first()->id.'/review', ['estado' => 'aprobado'])->assertOk();
        [$origin, $destination] = $this->curricula($c, 1, 1);
        $origin->asignaturas()->first()->update(['nombre_asignatura' => 'ÁLGEBRA   LINEAL', 'numero_creditos' => 9]);
        $destination->asignaturas()->first()->update(['nombre_asignatura' => 'Algebra lineal']);
        $destination->asignaturas()->create(['codigo_asignatura' => 'DUP', 'nombre_asignatura' => 'Algebra lineal', 'numero_creditos' => 4, 'nivel_ciclo' => 'primero']);
        $this->registerManual($c, $origin, $destination, 1);
        $this->postJson('/api/v1/coordinator/solicitudes/'.$c['solicitud']->id.'/compare-curricula', ['malla_origen_id' => $origin->id, 'malla_destino_id' => $destination->id])
            ->assertCreated()->assertJsonPath('data.total_creditos_reconocidos', 4)->assertJsonPath('data.porcentaje_cobertura', 50)->assertJsonPath('data.conclusion_general', 'parcial');
        $this->assertSame(1, $c['solicitud']->comparacionesAsignaturas()->count());
    }

    public function test_comparison_requires_document_approval_and_correct_student_career_and_role(): void
    {
        $c = $this->scenario();
        [$origin, $destination] = $this->curricula($c, 1, 1);
        $url = '/api/v1/coordinator/solicitudes/'.$c['solicitud']->id.'/compare-curricula';
        $payload = ['malla_origen_id' => $origin->id, 'malla_destino_id' => $destination->id];
        $this->postJson($url, $payload)->assertStatus(409);
        $this->patchJson('/api/v1/coordinator/documents/'.$c['solicitud']->documentos()->first()->id.'/review', ['estado' => 'aprobado'])->assertOk();
        $origin->update(['estudiante_id' => $c['otherStudent']->id]);
        $this->postJson($url, $payload)->assertNotFound();
        $origin->update(['estudiante_id' => $c['student']->id]);
        $this->postJson($url, ['malla_origen_id' => $destination->id, 'malla_destino_id' => $origin->id])->assertUnprocessable();
        $this->postJson($url, [])->assertUnprocessable()->assertJsonValidationErrors(['malla_origen_id', 'malla_destino_id']);
        $this->asUser($c['student']);
        $this->postJson($url, $payload)->assertForbidden();
        Auth::forgetGuards();
        $this->withToken('invalid')->postJson($url, $payload)->assertUnauthorized();
    }

    public function test_manual_finalization_without_equivalences_requires_a_reason(): void
    {
        $c = $this->scenario();
        $this->patchJson('/api/v1/coordinator/documents/'.$c['solicitud']->documentos()->first()->id.'/review', ['estado' => 'aprobado'])->assertOk();
        [$origin, $destination] = $this->curricula($c, 1, 1);
        $origin->asignaturas()->first()->update(['nombre_asignatura' => 'Matemática I']);
        $destination->asignaturas()->first()->update(['nombre_asignatura' => 'Matemática II']);
        $this->postJson('/api/v1/coordinator/solicitudes/'.$c['solicitud']->id.'/compare-curricula', ['malla_origen_id' => $origin->id, 'malla_destino_id' => $destination->id])->assertUnprocessable();
        $this->postJson('/api/v1/coordinator/solicitudes/'.$c['solicitud']->id.'/compare-curricula', ['malla_origen_id' => $origin->id, 'malla_destino_id' => $destination->id])
            ->assertUnprocessable();
        $this->postJson('/api/v1/coordinator/solicitudes/'.$c['solicitud']->id.'/compare-curricula', ['malla_origen_id' => $origin->id, 'malla_destino_id' => $destination->id, 'observacion' => 'No existen contenidos equivalentes.'])->assertCreated()->assertJsonPath('data.total_creditos_reconocidos', 0);
        $this->assertSame(0, $c['solicitud']->comparacionesAsignaturas()->count());
    }

    public function test_thresholds_are_configurable_and_report_snapshot_preserves_the_applied_values(): void
    {
        $c = $this->scenario();
        $this->patchJson('/api/v1/coordinator/documents/'.$c['solicitud']->documentos()->first()->id.'/review', ['estado' => 'aprobado'])->assertOk();
        [$origin, $destination] = $this->curricula($c, 1, 2);
        $this->registerManual($c, $origin, $destination, 1);
        config(['homologacion.cobertura_parcial_minima' => 60]);
        $this->postJson('/api/v1/coordinator/solicitudes/'.$c['solicitud']->id.'/compare-curricula', ['malla_origen_id' => $origin->id, 'malla_destino_id' => $destination->id])
            ->assertCreated()->assertJsonPath('data.conclusion_general', 'rechazada')
            ->assertJsonPath('data.criterios_aplicados.cobertura_parcial_minima', 60);
        $destination->asignaturas()->first()->update(['numero_creditos' => 99]);
        config(['homologacion.cobertura_parcial_minima' => 30]);
        $url = '/api/v1/coordinator/solicitudes/'.$c['solicitud']->id.'/technical-report';
        $this->postJson($url)->assertCreated();
        $result = $c['solicitud']->fresh()->resultado;
        $this->assertSame(4, $result->total_creditos_reconocidos);
        $this->assertSame(60, $result->criterios_aplicados['cobertura_parcial_minima']);
        $pdf = Storage::disk('local')->get($result->ruta_informe_tecnico);
        $this->assertStringContainsString('60%', $pdf);
        $this->assertStringContainsString('La cobertura registrada no alcanza', $pdf);
    }

    private function registerManual(array $context, MallaCurricular $origin, MallaCurricular $destination, int $count): void
    {
        $sources = $origin->asignaturas()->orderBy('id')->get();
        $targets = $destination->asignaturas()->orderBy('id')->get();
        for ($index = 0; $index < $count; $index++) {
            $this->postJson('/api/v1/coordinator/solicitudes/'.$context['solicitud']->id.'/comparisons', [
                'asignatura_origen_id' => $sources[$index]->id, 'asignatura_destino_id' => $targets[$index]->id,
                'porcentaje_coincidencia' => 100, 'observacion' => 'Contenidos revisados manualmente.',
            ])->assertCreated();
        }
    }

    /** @return array{MallaCurricular, MallaCurricular} */
    private function curricula(array $c, int $matches, int $destinationCount): array
    {
        $origin = MallaCurricular::create(['nombre' => 'Origen', 'tipo' => 'origen', 'carrera_id' => $c['career']->id, 'creador_id' => $c['coordinator']->id, 'estudiante_id' => $c['student']->id]);
        $destination = MallaCurricular::create(['nombre' => 'Destino', 'tipo' => 'institucional', 'carrera_id' => $c['career']->id, 'creador_id' => $c['coordinator']->id]);
        for ($i = 0; $i < $destinationCount; $i++) {
            $destination->asignaturas()->create(['codigo_asignatura' => 'DES-'.$i, 'nombre_asignatura' => 'Materia '.$i, 'numero_creditos' => 4, 'nivel_ciclo' => 'primero']);
            if ($i < $matches) {
                $origin->asignaturas()->create(['codigo_asignatura' => 'ORI-'.$i, 'nombre_asignatura' => 'Materia '.$i, 'numero_creditos' => 7, 'nivel_ciclo' => 'primero']);
            }
        }
        if (! $matches) {
            $origin->asignaturas()->create(['codigo_asignatura' => 'ORI-X', 'nombre_asignatura' => 'Zoología experimental', 'numero_creditos' => 4, 'nivel_ciclo' => 'primero']);
        }

        return [$origin, $destination];
    }
}
