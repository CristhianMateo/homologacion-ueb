<?php

namespace Tests\Feature\Coordinator;

use App\Models\EstadoDocumento;
use App\Models\MallaCurricular;
use App\Models\TramiteProceso;
use App\Services\InstitutionalTemplateService;
use App\Services\RecognitionReportPdf;
use Illuminate\Support\Facades\Storage;
use Tests\PreparesOfficialReports;

class TechnicalReportTest extends CoordinatorWorkflowTestCase
{
    use PreparesOfficialReports;

    public function test_recognition_reports_order_comparisons_by_numeric_destination_cycle(): void
    {
        $c = $this->scenario('revisado');
        $s = $c['solicitud'];
        $s->update(['tramite_proceso_id' => TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'reconocimiento'))->firstOrFail()->id]);
        $origin = MallaCurricular::create(['nombre' => 'Anterior', 'tipo' => 'origen', 'estudiante_id' => $c['student']->id, 'creador_id' => $c['coordinator']->id]);
        $destination = MallaCurricular::create(['nombre' => 'Vigente', 'tipo' => 'institucional', 'carrera_id' => $c['career']->id, 'creador_id' => $c['coordinator']->id]);
        foreach ([10, 2, 1] as $cycle) {
            $source = $origin->asignaturas()->create(['codigo_asignatura' => 'O'.$cycle, 'nombre_asignatura' => 'Origen '.$cycle, 'numero_creditos' => 4, 'nivel_ciclo' => $cycle]);
            $target = $destination->asignaturas()->create(['codigo_asignatura' => 'D'.$cycle, 'nombre_asignatura' => 'Destino '.$cycle, 'numero_creditos' => 4, 'nivel_ciclo' => $cycle]);
            $s->comparacionesAsignaturas()->create(['asignatura_origen_id' => $source->id, 'asignatura_destino_id' => $target->id, 'porcentaje_coincidencia' => 95]);
        }
        $s->resultado()->create(['coordinador_id' => $c['coordinator']->id, 'malla_origen_id' => $origin->id, 'malla_destino_id' => $destination->id, 'conclusion_general' => 'total', 'total_creditos_reconocidos' => 12]);
        $s = $s->fresh()->load(['comparacionesAsignaturas.asignaturasOrigen', 'comparacionesAsignaturas.asignaturaOrigen', 'comparacionesAsignaturas.asignaturaDestino', 'tramiteProceso.tipoTramite']);
        $rows = app(InstitutionalTemplateService::class)->rows($s);
        $this->assertSame(['1', '2', '10'], array_column($rows, 'ciclo'));
        $html = app(RecognitionReportPdf::class)->html($s, 'TEST');
        $this->assertTrue(strpos($html, 'Destino 1</') < strpos($html, 'Destino 2</'));
        $this->assertTrue(strpos($html, 'Destino 2</') < strpos($html, 'Destino 10</'));
    }

    public function test_recognition_report_uses_reference_format_and_registered_data(): void
    {
        $context = $this->scenario('revisado');
        $context['career']->update(['nombre' => 'Administración de Empresas']);
        $solicitud = $context['solicitud'];
        $context['student']->update(['nombres_completos' => 'Estudiante Prueba', 'cedula' => 'ABC123456']);
        $solicitud->update(['tramite_proceso_id' => TramiteProceso::whereHas('tipoTramite', fn ($query) => $query->where('nombre', 'reconocimiento'))->firstOrFail()->id, 'documentacion_versionada' => true]);
        $origin = MallaCurricular::create(['nombre' => 'Plan anterior', 'tipo' => 'origen', 'estudiante_id' => $context['student']->id, 'creador_id' => $context['coordinator']->id]);
        $destination = MallaCurricular::create(['nombre' => 'Plan vigente', 'tipo' => 'institucional', 'carrera_id' => $context['career']->id, 'creador_id' => $context['coordinator']->id]);
        $source = $origin->asignaturas()->create(['codigo_asignatura' => 'ORI', 'nombre_asignatura' => 'Materia anterior', 'numero_creditos' => 4, 'nivel_ciclo' => 1]);
        $target = $destination->asignaturas()->create(['codigo_asignatura' => 'DES', 'nombre_asignatura' => 'Materia vigente', 'numero_creditos' => 4, 'nivel_ciclo' => 1]);
        $destination->asignaturas()->create(['codigo_asignatura' => 'PEN', 'nombre_asignatura' => 'Materia pendiente', 'numero_creditos' => 3, 'nivel_ciclo' => 2]);
        $solicitud->comparacionesAsignaturas()->create(['asignatura_origen_id' => $source->id, 'asignatura_destino_id' => $target->id, 'porcentaje_coincidencia' => 95, 'calificacion_origen' => 8.5, 'calificacion_destino' => 8.5]);
        $solicitud->resultado()->create(['coordinador_id' => $context['coordinator']->id, 'malla_origen_id' => $origin->id, 'malla_destino_id' => $destination->id, 'conclusion_general' => 'parcial', 'total_creditos_reconocidos' => 4, 'criterios_aplicados' => ['asignaturas' => [['destino' => 'DES · Materia vigente', 'creditos_reconocidos' => 4]]]]);
        $html = app(RecognitionReportPdf::class)->html($solicitud->fresh(), '008-RECO');
        foreach (['008-RECO', 'Estudiante Prueba', 'ABC123456', 'Materia anterior', 'Materia vigente', 'Materia pendiente', '8.50', 'CONCLUSIONES Y RECOMENDACIONES', 'No registrado'] as $value) {
            $this->assertStringContainsString($value, $html);
        }
        $this->assertStringNotContainsString('Angie', $html);
        $this->assertStringNotContainsString('RPC-SO-13-No.228-2026', $html);
        $url = '/api/v1/coordinator/solicitudes/'.$solicitud->id.'/technical-report';
        $this->publishOfficialReportViaHttp($solicitud->id, '008-RECO')->assertCreated();
        $document = $solicitud->documentosGenerados()->firstOrFail();
        $this->assertSame('word_original_reconocimiento', $document->contenido['formato']);
        $this->assertStringStartsWith('%PDF-', Storage::disk('local')->get($document->ruta_pdf));
        $this->postJson($url.'/format', ['numero_oficio' => '009-RECO'])->assertStatus(409);
        $this->publishOfficialReportViaHttp($solicitud->id, '009-RECO')->assertCreated();
        $this->assertSame(2, $solicitud->documentosGenerados()->count());
        Storage::disk('local')->assertExists($document->ruta_pdf);
    }

    public function test_report_requires_and_contains_the_official_number(): void
    {
        $context = $this->scenario('aprobado');
        $solicitud = $context['solicitud'];
        $solicitud->resultado()->create(['coordinador_id' => $context['coordinator']->id, 'conclusion_general' => 'total', 'total_creditos_reconocidos' => 0]);
        $url = '/api/v1/coordinator/solicitudes/'.$solicitud->id.'/technical-report';
        $this->postJson($url, ['numero_oficio' => ''])->assertUnprocessable()->assertJsonValidationErrors('numero_oficio');
        $this->postJson($url, ['numero_oficio' => '01-2026-HOM-PAOII-AE'])->assertCreated();
        $pdf = $this->get($url)->assertOk()->streamedContent();
        $this->assertStringStartsWith('%PDF-', $pdf);
        $html = app(RecognitionReportPdf::class)->html($solicitud->fresh(), '01-2026-HOM-PAOII-AE');
        $this->assertStringContainsString('Oficio No. 01-2026-HOM-PAOII-AE', $html);
    }

    public function test_report_contains_all_pages_long_observations_and_spanish_characters(): void
    {
        $context = $this->scenario('aprobado');
        $solicitud = $context['solicitud'];
        $context['student']->update(['nombres_completos' => 'María Muñoz']);
        $solicitud->resultado()->create([
            'coordinador_id' => $context['coordinator']->id,
            'conclusion_general' => 'total', 'total_creditos_reconocidos' => 4,
        ]);
        $curriculum = MallaCurricular::query()->create([
            'nombre' => 'Malla', 'tipo' => 'institucional', 'carrera_id' => $context['career']->id,
            'creador_id' => $context['coordinator']->id,
        ]);
        $attributes = ['nombre_asignatura' => 'Asignatura', 'numero_creditos' => 4, 'nivel_ciclo' => 'primero', 'hr_carga_horaria' => 64];
        $origin = $curriculum->asignaturas()->create([...$attributes, 'codigo_asignatura' => 'ORI']);
        $destination = $curriculum->asignaturas()->create([...$attributes, 'codigo_asignatura' => 'DES']);
        $solicitud->comparacionesAsignaturas()->create([
            'asignatura_origen_id' => $origin->id, 'asignatura_destino_id' => $destination->id,
            'porcentaje_coincidencia' => 90,
            'observacion' => str_repeat("Contenido completo (álgebra) y revisión.\n", 90)
                .'INICIO-LARGO '.str_repeat('explicacion ', 30).'FIN-OBSERVACION',
        ]);
        $url = '/api/v1/coordinator/solicitudes/'.$solicitud->id.'/technical-report';
        $this->postJson($url)->assertCreated()->assertJsonPath('data.informe_tecnico_disponible', true);
        $result = $solicitud->fresh()->resultado;
        $this->assertSame('terminado', $solicitud->fresh()->ultimoHistorialEstado->estadoSolicitud->nombre);
        $this->assertNotNull($result->informe_generado_at);
        $pdf = $this->get($url, ['Accept' => 'application/json'])->assertOk()->assertHeader('content-type', 'application/pdf')->streamedContent();

        preg_match('/\/Count (\d+)/', $pdf, $pageCount);
        $this->assertGreaterThan(1, (int) $pageCount[1]);
        $this->assertStringContainsString(mb_convert_encoding('María Muñoz', 'Windows-1252', 'UTF-8'), $pdf);
        $this->assertStringContainsString('FIN-OBSERVACION', $pdf);
        $this->assertStringContainsString(mb_convert_encoding('Créditos reconocidos: 4', 'Windows-1252', 'UTF-8'), $pdf);
        $this->assertStringContainsString(mb_convert_encoding('Página '.$pageCount[1].' de '.$pageCount[1], 'Windows-1252', 'UTF-8'), $pdf);
        $this->assertStringContainsString('/BaseFont /Times-Bold', $pdf);
        $this->assertStringContainsString('/MediaBox [0 0 595 842]', $pdf);
        $this->assertSame(90, substr_count($pdf, 'Contenido completo'));
        $this->assertSame(30, substr_count($pdf, 'explicacion'));
        Storage::disk('local')->assertExists($result->ruta_informe_tecnico);

        $this->setState($solicitud, 'en_consejo', $context['coordinator']);
        $context['student']->update(['nombres_completos' => 'Nombre cambiado posteriormente']);
        $this->postJson($url)->assertCreated();
        $this->assertSame($pdf, Storage::disk('local')->get($result->ruta_informe_tecnico));
        $this->assertSame($result->informe_generado_at->toISOString(), $result->fresh()->informe_generado_at->toISOString());
    }

    public function test_recognition_without_equivalences_generates_and_preserves_enrollment_report(): void
    {
        $context = $this->scenario('en_proceso');
        $solicitud = $context['solicitud'];
        $solicitud->update(['tramite_proceso_id' => TramiteProceso::query()->whereHas('tipoTramite', fn ($query) => $query->where('nombre', 'reconocimiento'))->firstOrFail()->id]);
        $document = $solicitud->documentos()->firstOrFail();
        $document->update(['estado_documento_id' => EstadoDocumento::query()->where('nombre', 'aprobado')->firstOrFail()->id, 'validez' => true]);
        $document->verificaciones()->create(['coordinador_id' => $context['coordinator']->id, 'estado' => true]);
        $origin = MallaCurricular::query()->create(['nombre' => 'Malla anterior ocho ciclos', 'tipo' => 'origen', 'estudiante_id' => $context['student']->id, 'creador_id' => $context['coordinator']->id]);
        $destination = MallaCurricular::query()->create(['nombre' => 'Malla vigente nueve ciclos', 'tipo' => 'institucional', 'carrera_id' => $context['career']->id, 'creador_id' => $context['coordinator']->id]);
        $origin->asignaturas()->create(['codigo_asignatura' => 'CAL-ANT', 'nombre_asignatura' => 'Cálculo anterior', 'numero_creditos' => 4, 'nivel_ciclo' => 'primero']);
        $destination->asignaturas()->create(['codigo_asignatura' => 'CAL-1', 'nombre_asignatura' => 'Cálculo I', 'numero_creditos' => 4, 'nivel_ciclo' => 'primero']);
        $url = '/api/v1/coordinator/solicitudes/'.$solicitud->id;
        $this->postJson($url.'/compare-curricula', ['malla_origen_id' => $origin->id, 'malla_destino_id' => $destination->id, 'observacion' => 'No existen materias aprobadas de origen.'])
            ->assertCreated()->assertJsonPath('data.total_creditos_reconocidos', 0);
        $this->postJson($url.'/technical-report')->assertCreated();
        $pdf = $this->get($url.'/technical-report', ['Accept' => 'application/json'])->assertOk()->streamedContent();
        $this->assertStringContainsString('ESTUDIO DE RECONOCIMIENTO POR CAMBIO DE MALLA', $pdf);
        $this->assertStringNotContainsString('ESTUDIO DE HOMOLOGACI', $pdf);
        $this->assertStringNotContainsString('RECHAZADO', $pdf);
        $this->assertStringContainsString('Malla anterior ocho ciclos', $pdf);
        $this->assertStringContainsString('Malla vigente nueve ciclos', $pdf);
        $this->assertStringContainsString('CAL-1', $pdf);
        $this->assertStringContainsString(mb_convert_encoding('Cálculo I', 'Windows-1252', 'UTF-8'), $pdf);
        $this->assertStringContainsString('(1) Tj', $pdf);
        $this->assertStringContainsString('No existen materias aprobadas de origen.', $pdf);
        $this->assertStringContainsString('EJEMPLO-UEB-', $pdf);
        $this->assertSame('terminado', $solicitud->fresh()->ultimoHistorialEstado->estadoSolicitud->nombre);
        $result = $solicitud->fresh()->resultado;
        Storage::disk('local')->assertExists($result->ruta_informe_tecnico);
        $destination->asignaturas()->first()->update(['nombre_asignatura' => 'Cambio posterior']);
        $this->postJson($url.'/technical-report')->assertCreated();
        $this->assertSame($pdf, Storage::disk('local')->get($result->ruta_informe_tecnico));
    }

    public function test_homologation_uses_origin_snapshot_and_separates_recognized_from_pending_subjects(): void
    {
        $context = $this->scenario('revisado');
        $solicitud = $context['solicitud'];
        $solicitud->update(['carrera_origen' => 'Administración de Empresas', 'procedencia_estudios' => 'Universidad externa', 'tramite_proceso_id' => TramiteProceso::query()->whereHas('tipoProceso', fn ($query) => $query->where('nombre', 'otra_universidad'))->firstOrFail()->id]);
        $context['student']->antecedentesAcademicos()->create(['universidad_origen' => 'Otra universidad posterior', 'carrera_origen' => 'Carrera posterior', 'tipo_institucion' => 'publica', 'periodo_cursado' => '2025']);
        $solicitud->resultado()->create([
            'coordinador_id' => $context['coordinator']->id, 'conclusion_general' => 'parcial', 'total_creditos_reconocidos' => 3,
            'criterios_aplicados' => ['malla_origen' => 'Malla previa', 'malla_destino' => 'Malla destino', 'asignaturas' => [
                ['origen' => 'LENG-ORI', 'destino' => 'LENG-DES', 'creditos_origen' => 3, 'creditos_destino' => 3, 'coincidencia' => 90, 'creditos_reconocidos' => 3, 'ciclo' => 'primero'],
                ['origen' => 'Sin equivalencia', 'destino' => 'ALG-DES', 'creditos_origen' => 0, 'creditos_destino' => 4, 'coincidencia' => 0, 'creditos_reconocidos' => 0, 'ciclo' => 'segundo'],
            ]],
        ]);
        $url = '/api/v1/coordinator/solicitudes/'.$solicitud->id.'/technical-report';
        $this->postJson($url)->assertCreated();
        $pdf = $this->get($url, ['Accept' => 'application/json'])->assertOk()->streamedContent();
        $this->assertStringContainsString(mb_convert_encoding('ESTUDIO DE HOMOLOGACIÓN', 'Windows-1252', 'UTF-8'), $pdf);
        $this->assertStringNotContainsString('ESTUDIO DE RECONOCIMIENTO', $pdf);
        $this->assertStringContainsString('Universidad externa', $pdf);
        $this->assertStringContainsString(mb_convert_encoding('Administración', 'Windows-1252', 'UTF-8'), $pdf);
        $this->assertStringContainsString('de Empresas', $pdf);
        $this->assertStringNotContainsString('Carrera posterior', $pdf);
        $this->assertSame(2, substr_count($pdf, 'LENG-DES'));
        $this->assertSame(2, substr_count($pdf, 'ALG-DES'));
        $this->assertStringContainsString('N/R', $pdf);
        $this->assertStringContainsString('(Aprueba) Tj', $pdf);
        $this->assertStringContainsString('(No aprueba) Tj', $pdf);
        $this->assertStringContainsString('(Calif.) Tj', $pdf);
        $this->assertStringNotContainsString('MAYCO', $pdf);
        $this->assertStringNotContainsString('ANTHONY', $pdf);
    }

    public function test_large_grouped_equivalence_continues_across_pages_without_losing_text(): void
    {
        $context = $this->scenario('revisado');
        $solicitud = $context['solicitud'];
        $solicitud->resultado()->create([
            'coordinador_id' => $context['coordinator']->id, 'conclusion_general' => 'total', 'total_creditos_reconocidos' => 4,
            'criterios_aplicados' => ['asignaturas' => [[
                'origen' => 'INICIOGRUPO '.str_repeat('ASIGNATURALARGA ', 180).'FINGRUPO', 'destino' => 'DESTINO',
                'creditos_origen' => 4, 'creditos_destino' => 4, 'coincidencia' => 90, 'creditos_reconocidos' => 4, 'ciclo' => 'primero',
            ]]],
        ]);
        $url = '/api/v1/coordinator/solicitudes/'.$solicitud->id.'/technical-report';
        $this->postJson($url)->assertCreated();
        $pdf = $this->get($url, ['Accept' => 'application/json'])->assertOk()->streamedContent();
        $this->assertStringContainsString('INICIOGRUPO', $pdf);
        $this->assertStringContainsString('FINGRUPO', $pdf);
        $this->assertSame(180, substr_count($pdf, 'ASIGNATURALARGA'));
        preg_match_all('/Tf [0-9.]+ ([0-9.]+) Td/', $pdf, $positions);
        $this->assertGreaterThanOrEqual(76, min(array_filter(array_map('floatval', $positions[1]), fn ($y) => $y !== 43.0)));
    }

    public function test_student_report_is_hidden_and_blocked_until_the_process_is_finished(): void
    {
        $context = $this->scenario('revisado');
        $solicitud = $context['solicitud'];
        $path = 'informes-tecnicos/antiguo.pdf';
        Storage::disk('local')->put($path, "%PDF-1.4\ncontenido");
        $solicitud->resultado()->create([
            'coordinador_id' => $context['coordinator']->id,
            'conclusion_general' => 'total', 'total_creditos_reconocidos' => 4,
            'ruta_informe_tecnico' => $path,
        ]);
        $this->asUser($context['student']);
        $url = '/api/v1/student/solicitudes/'.$solicitud->id;
        foreach (['pendiente', 'en_revision', 'observado', 'en_proceso', 'revisado', 'aprobado', 'en_consejo', 'rechazado'] as $state) {
            $this->setState($solicitud, $state, $context['coordinator']);
            $this->getJson($url)->assertOk()->assertJsonPath('data.resultado.informe_download_url', null);
            $this->getJson($url.'/informe/download')->assertStatus(409)
                ->assertJsonPath('message', 'El informe estará disponible cuando el proceso esté finalizado.');
        }
        foreach (['terminado', 'listo'] as $state) {
            $this->setState($solicitud, $state, $context['coordinator']);
            $this->getJson($url)->assertOk()->assertJsonPath('data.resultado.informe_download_url', $url.'/informe/download');
            $this->get($url.'/informe/download', ['Accept' => 'application/json'])->assertOk()->assertHeader('content-type', 'application/pdf');
        }
        $this->asUser($context['otherStudent']);
        $this->getJson($url.'/informe/download')->assertNotFound();
        Storage::disk('local')->assertExists($path);
    }

    public function test_returns_409_without_recreating_a_missing_report_after_council_submission(): void
    {
        $context = $this->scenario('en_consejo');
        $context['solicitud']->resultado()->create([
            'coordinador_id' => $context['coordinator']->id,
            'conclusion_general' => 'parcial', 'total_creditos_reconocidos' => 2,
            'ruta_informe_tecnico' => 'informes-tecnicos/ausente.pdf',
        ]);

        $this->postJson('/api/v1/coordinator/solicitudes/'.$context['solicitud']->id.'/technical-report')->assertStatus(409);

        Storage::disk('local')->assertMissing('informes-tecnicos/ausente.pdf');
        $this->assertSame('en_consejo', $context['solicitud']->fresh()->ultimoHistorialEstado->estadoSolicitud->nombre);
    }
}
