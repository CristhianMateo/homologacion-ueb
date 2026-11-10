<?php

namespace Tests\Feature;

use App\Models\Facultad;
use App\Models\MallaCurricular;
use App\Models\TramiteProceso;
use App\Services\OfficePdfConverter;
use App\Services\OfficialReportService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Feature\Coordinator\CoordinatorWorkflowTestCase;
use ZipArchive;

class OfficialReportTest extends CoordinatorWorkflowTestCase
{
    private function prepared(bool $recognition = false): array
    {
        $c = $this->scenario('revisado');
        $faculty = Facultad::firstOrCreate(['nombre' => 'Facultad de Ciencias Administrativas, Gestión Empresarial e Informática'], ['activa' => true]);
        $c['career']->update(['nombre' => 'Administración de Empresas', 'facultad_id' => $faculty->id]);
        $s = $c['solicitud'];
        $s->update(['carrera_origen' => 'Carrera de origen', 'procedencia_estudios' => 'Institución de origen', 'documentacion_versionada' => true, 'tramite_proceso_id' => TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', $recognition ? 'reconocimiento' : 'homologacion'))->firstOrFail()->id]);
        $origin = MallaCurricular::create(['nombre' => 'Malla de origen', 'tipo' => 'origen', 'estudiante_id' => $c['student']->id, 'creador_id' => $c['coordinator']->id]);
        $destination = MallaCurricular::create(['nombre' => 'Malla de destino', 'tipo' => 'institucional', 'carrera_id' => $c['career']->id, 'creador_id' => $c['coordinator']->id]);
        $first = $origin->asignaturas()->create(['codigo_asignatura' => 'ORI', 'nombre_asignatura' => 'Asignatura de origen', 'numero_creditos' => 4, 'nivel_ciclo' => 'primero']);
        $target = $destination->asignaturas()->create(['codigo_asignatura' => 'DEST', 'nombre_asignatura' => 'Asignatura de destino', 'numero_creditos' => 4, 'nivel_ciclo' => 'primero']);
        $destination->asignaturas()->create(['codigo_asignatura' => 'PEND', 'nombre_asignatura' => 'Materia pendiente', 'numero_creditos' => 3, 'nivel_ciclo' => 'primero']);
        $comparison = $s->comparacionesAsignaturas()->create(['asignatura_origen_id' => $first->id, 'asignatura_destino_id' => $target->id, 'porcentaje_coincidencia' => 85, 'calificacion_origen' => 8, 'calificacion_destino' => 8]);
        $comparison->asignaturasOrigen()->attach($first);
        $s->resultado()->create(['coordinador_id' => $c['coordinator']->id, 'conclusion_general' => 'parcial', 'malla_origen_id' => $origin->id, 'malla_destino_id' => $destination->id, 'total_creditos_reconocidos' => 4]);
        $s = $s->fresh();
        $schema = app(OfficialReportService::class)->schema($s);
        $data = $schema['datos'];
        foreach ($schema['campos'] as $field) {
            $data[$field['key']] = match ($field['type']) {
                'communication_type' => 'oficio', 'student_title' => 'señorita', 'date' => '2026-11-02', 'number' => 8, default => 'Referencia de prueba <&>',
            };
        }
        $data['numero_oficio'] = 'OFICIO-PRUEBA-001';
        if (array_key_exists('modalidad', $data)) {
            $data['modalidad'] = 'Presencial';
        }
        $data['recomendacion_matricula'] = 'Se sugiere la matrícula en la asignatura Materia pendiente.';

        return [...$c, 'solicitud' => $s, 'data' => $data, 'url' => '/api/v1/coordinator/solicitudes/'.$s->id.'/technical-report'];
    }

    public function test_automatic_fields_do_not_need_to_be_submitted_again(): void
    {
        $c = $this->prepared();
        $service = app(OfficialReportService::class);
        $schema = $service->schema($c['solicitud']);
        $data = $c['data'];
        foreach ($schema['campos'] as $field) {
            if ($field['automatico']) {
                unset($data[$field['key']]);
            }
        }
        unset($data['calificaciones']);
        $validated = $service->validate($c['solicitud'], ['datos' => $data], true);
        $this->assertSame('estudiante', $validated['tratamiento_estudiante']);
        $this->assertSame('', $validated['coordinador_tratamiento']);
        $this->assertStringStartsWith('INF-HOM-', $validated['numero_oficio']);
        $this->assertSame(now('America/Guayaquil')->toDateString(), $validated['fecha_informe']);
        $this->assertNotEmpty($validated['recomendacion_matricula']);
    }

    public function test_recognition_and_homologation_request_different_missing_information(): void
    {
        $c = $this->prepared(true);
        $service = app(OfficialReportService::class);
        $recognition = $service->schema($c['solicitud']);
        $keys = array_column($recognition['campos'], 'key');
        $this->assertContains('resolucion_ces', $keys);
        $this->assertNotContains('puntaje_admision', $keys);
        $this->assertStringStartsWith('INF-REC-', $recognition['datos']['numero_oficio']);
        $c['solicitud']->update(['tramite_proceso_id' => TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'homologacion'))->firstOrFail()->id]);
        $homologation = $service->schema($c['solicitud']->fresh());
        $this->assertContains('puntaje_admision', array_column($homologation['campos'], 'key'));
        $this->assertNotContains('resolucion_ces', array_column($homologation['campos'], 'key'));
    }

    private function converter(): void
    {
        $mock = \Mockery::mock(OfficePdfConverter::class);
        $mock->shouldReceive('convert')->andReturn("%PDF-1.4\npreview-test");
        $this->app->instance(OfficePdfConverter::class, $mock);
    }

    private function xml(string $docx): string
    {
        $path = storage_path('framework/cache/test-'.uniqid().'.docx');
        file_put_contents($path, $docx);
        $zip = new ZipArchive;
        $zip->open($path);
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        unlink($path);

        return $xml;
    }

    public function test_draft_can_be_incomplete_but_preview_requires_every_manual_field(): void
    {
        $c = $this->prepared();
        $this->putJson($c['url'].'/preparation', ['datos' => ['numero_oficio' => 'Borrador', 'calificaciones' => []]])->assertOk()->assertJsonPath('data.datos.numero_oficio', 'Borrador');
        $this->assertNull($c['solicitud']->resultado->ruta_informe_tecnico);
        $this->postJson($c['url'].'/preview', ['datos' => $c['data']])->assertStatus(409);
        $revision = $c['solicitud']->fresh()->resultado->informe_borrador['revision'];
        $this->postJson($c['url'].'/preview', ['revision' => $revision, 'datos' => ['numero_oficio' => 'Borrador', 'calificaciones' => []]])->assertUnprocessable()->assertJsonValidationErrors('datos.periodo_origen')->assertJsonMissingValidationErrors(['datos.fecha_informe', 'datos.fecha_solicitud', 'datos.numero_oficio', 'datos.coordinador_tratamiento']);
    }

    public function test_original_word_templates_keep_legal_texts_and_dynamic_tables(): void
    {
        $this->converter();
        $c = $this->prepared();
        $result = app(OfficialReportService::class)->render($c['solicitud'], $c['data']);
        $xml = $this->xml($result['docx']);
        foreach (['FUNDAMENTACIÓN LEGAL', 'EQUIVALENCIA DE HOMOLOGACIÓN', 'puntaje', 'Asignatura de origen', 'Asignatura de destino', 'OFICIO-PRUEBA-001', 'Status', 'Periodo', 'No. de asignaturas'] as $text) {
            $this->assertStringContainsString($text, html_entity_decode(strip_tags($xml), ENT_QUOTES, 'UTF-8'));
        }
        $this->assertStringNotContainsString('CHANAGUANO', $xml);
        $this->assertStringNotContainsString('${', $xml);
        $this->assertStringContainsString('Referencia de prueba &lt;&amp;&gt;', $xml);
        $this->assertSame('word_original_homologacion', $result['snapshot']['formato']);
    }

    public function test_recognition_keeps_transition_paragraphs_and_required_references(): void
    {
        $this->converter();
        $c = $this->prepared(true);
        $this->assertArrayHasKey('resolucion_ces', $c['data']);
        $xml = $this->xml(app(OfficialReportService::class)->render($c['solicitud'], $c['data'])['docx']);
        $plain = html_entity_decode(strip_tags($xml), ENT_QUOTES, 'UTF-8');
        foreach (['CONCLUSIONES Y RECOMENDACIONES', 'Los derechos de los estudiantes', 'plataforma EVEA', 'Adj:', 'Resolución del CES', 'Materia pendiente'] as $text) {
            $this->assertStringContainsString($text, html_entity_decode(strip_tags($xml), ENT_QUOTES, 'UTF-8'));
        }
        $this->assertStringNotContainsString('Similitud', $plain);
        $this->assertStringNotContainsString('Angie', $xml);
        $this->assertStringNotContainsString('${', $xml);
    }

    public function test_only_confirmed_preview_can_be_published_and_repeated_submit_is_idempotent(): void
    {
        $this->converter();
        $c = $this->prepared(true);
        $this->postJson($c['url'], ['numero_oficio' => 'Número solo'])->assertUnprocessable();
        $preview = $this->postJson($c['url'].'/preview', ['datos' => $c['data']])->assertOk()->json('data');
        $this->assertNull($c['solicitud']->fresh()->resultado->ruta_informe_tecnico);
        $this->postJson($c['url'], ['vista_previa' => $preview['vista_previa'], 'confirmar' => false])->assertUnprocessable();
        $this->postJson($c['url'], ['vista_previa' => $preview['vista_previa'], 'confirmar' => true])->assertCreated();
        $document = $c['solicitud']->documentosGenerados()->firstOrFail();
        $this->assertSame(base64_decode($preview['pdf_base64']), Storage::disk('local')->get($document->ruta_pdf));
        Storage::disk('local')->assertExists($document->contenido['archivo_docx']);
        $this->postJson($c['url'], ['vista_previa' => $preview['vista_previa'], 'confirmar' => true])->assertCreated();
        $this->assertSame(1, $c['solicitud']->documentosGenerados()->count());
    }

    public function test_other_coordinators_are_blocked_and_other_careers_use_identified_reference(): void
    {
        $c = $this->prepared();
        $this->asUser($c['otherCoordinator']);
        $this->getJson($c['url'].'/preparation')->assertNotFound();
        $this->asUser($c['coordinator']);
        $c['career']->update(['nombre' => 'Otra carrera']);
        $this->getJson($c['url'].'/preparation')->assertOk()->assertJsonPath('data.disponible', true)->assertJsonPath('data.referencia_pendiente_validacion', true);
        $this->converter();
        $preview = $this->postJson($c['url'].'/preview', ['datos' => $c['data']])->assertOk()->json('data');
        $this->assertNotEmpty($preview['vista_previa']);
        $rendered = app(OfficialReportService::class)->render($c['solicitud']->fresh(), $c['data']);
        $this->assertTrue($rendered['snapshot']['referencia_pendiente_validacion']);
        $this->assertStringContainsString('REFERENCIA PENDIENTE DE VALIDACIÓN INSTITUCIONAL', $this->xml($rendered['docx']));
    }

    public function test_signed_reports_and_stale_drafts_cannot_be_overwritten(): void
    {
        $this->converter();
        $c = $this->prepared(true);
        $first = $this->putJson($c['url'].'/preparation', ['datos' => $c['data']])->assertOk()->json('data');
        $this->putJson($c['url'].'/preparation', ['datos' => $c['data']])->assertStatus(409);
        $preview = $this->postJson($c['url'].'/preview', ['datos' => $c['data'], 'revision' => $first['revision']])->assertOk()->json('data');
        $this->putJson($c['url'].'/preparation', ['datos' => $c['data'], 'revision' => $first['revision']])->assertOk();
        $this->postJson($c['url'], ['vista_previa' => $preview['vista_previa'], 'confirmar' => true])->assertStatus(409);
        $doc = $c['solicitud']->documentosGenerados()->create(['tipo' => 'informe', 'version' => 1, 'autor_id' => $c['coordinator']->id, 'ruta_pdf' => 'signed.pdf', 'sha256' => str_repeat('a', 64), 'firma_verificada_at' => now()]);
        $this->putJson($c['url'].'/preparation', ['datos' => $c['data'], 'version_base' => $doc->id])->assertStatus(409);
    }

    public function test_converter_failure_does_not_create_a_report_or_lose_the_draft(): void
    {
        $c = $this->prepared();
        $mock = \Mockery::mock(OfficePdfConverter::class);
        $mock->shouldReceive('convert')->andThrow(new HttpException(503, 'Conversor no disponible'));
        $this->app->instance(OfficePdfConverter::class, $mock);
        $draft = $this->putJson($c['url'].'/preparation', ['datos' => $c['data']])->assertOk()->json('data');
        $this->postJson($c['url'].'/preview', ['datos' => $c['data'], 'revision' => $draft['revision']])->assertStatus(503);
        $this->assertNull($c['solicitud']->fresh()->resultado->ruta_informe_tecnico);
        $this->assertSame($draft['revision'], $c['solicitud']->fresh()->resultado->informe_borrador['revision']);
        $this->assertSame(0, $c['solicitud']->documentosGenerados()->count());
    }

    public function test_generating_after_editing_a_saved_draft_keeps_the_confirmed_values(): void
    {
        $this->converter();
        $c = $this->prepared(true);
        $saved = $this->putJson($c['url'].'/preparation', ['datos' => $c['data']])->assertOk()->json('data');
        $c['data']['numero_oficio'] = 'OFICIO-CORREGIDO';
        $preview = $this->postJson($c['url'].'/preview', ['datos' => $c['data'], 'revision' => $saved['revision']])->assertOk()->json('data');
        $this->postJson($c['url'], ['vista_previa' => $preview['vista_previa'], 'confirmar' => true])->assertCreated();
        $this->getJson($c['url'].'/preparation')->assertOk()->assertJsonPath('data.datos.numero_oficio', 'OFICIO-CORREGIDO');
        $this->assertSame('OFICIO-CORREGIDO', $c['solicitud']->fresh()->resultado->informe_borrador['datos']['numero_oficio']);
    }

    public function test_registered_grades_cannot_be_replaced_from_the_report_form(): void
    {
        $this->converter();
        $c = $this->prepared(true);
        $id = $c['solicitud']->comparacionesAsignaturas()->firstOrFail()->id;
        $c['data']['calificaciones'][$id]['origen'] = 9;
        $c['data']['calificaciones'][$id]['destino'] = 9;
        $this->postJson($c['url'].'/preview', ['datos' => $c['data']])->assertUnprocessable()->assertJsonValidationErrors('datos.calificaciones.'.$id.'.origen');
        $c['data']['calificaciones'][$id]['origen'] = '8.00';
        $c['data']['calificaciones'][$id]['destino'] = '8.0';
        $this->postJson($c['url'].'/preview', ['datos' => $c['data']])->assertOk();
    }

    public function test_template_replacement_invalidates_an_old_preview(): void
    {
        $this->converter();
        $c = $this->prepared(true);
        $preview = $this->postJson($c['url'].'/preview', ['datos' => $c['data']])->assertOk()->json('data');
        $key = 'official-preview:'.$preview['vista_previa'];
        $entry = Cache::get($key);
        $entry['snapshot']['template_sha256'] = str_repeat('0', 64);
        Cache::put($key, $entry, 60);
        $this->postJson($c['url'], ['vista_previa' => $preview['vista_previa'], 'confirmar' => true])->assertStatus(409);
        $this->assertSame(0, $c['solicitud']->documentosGenerados()->count());
    }

    public function test_missing_grades_are_completed_consistently_without_calculating_an_average(): void
    {
        $this->converter();
        $c = $this->prepared(true);
        $comparison = $c['solicitud']->comparacionesAsignaturas()->firstOrFail();
        $comparison->update(['calificacion_origen' => null, 'calificacion_destino' => null]);
        $key = $comparison->asignaturaDestino->codigo_asignatura.' · '.$comparison->asignaturaDestino->nombre_asignatura;
        $c['solicitud']->resultado->update(['criterios_aplicados' => ['asignaturas' => [['destino' => $key, 'creditos_reconocidos' => 4, 'calificacion_origen' => null, 'calificacion_destino' => null]]]]);
        $c['data']['calificaciones'][$comparison->id] = ['origen' => '8.5', 'destino' => '8.50', 'estado_origen' => 'Aprobado'];
        $preview = $this->postJson($c['url'].'/preview', ['datos' => $c['data']])->assertOk()->json('data');
        $this->postJson($c['url'], ['vista_previa' => $preview['vista_previa'], 'confirmar' => true])->assertCreated();
        $this->assertSame('8.50', $comparison->fresh()->calificacion_origen);
        $this->assertSame('8.50', $comparison->fresh()->calificacion_destino);
        $this->assertSame(8.5, $c['solicitud']->fresh()->resultado->criterios_aplicados['asignaturas'][0]['calificacion_destino']);
    }

    public function test_native_converter_produces_real_pdf_from_recognition_template(): void
    {
        if (! is_file(config('official_reports.office_binary'))) {
            $this->markTestSkipped('LibreOffice no está instalado en este entorno de pruebas.');
        }
        $previousLimit = (int) ini_get('max_execution_time');
        $c = $this->prepared(true);
        $result = app(OfficialReportService::class)->render($c['solicitud'], $c['data']);
        $this->assertStringStartsWith('%PDF-', $result['pdf']);
        $this->assertGreaterThan(15000, strlen($result['pdf']));
        $this->assertSame($previousLimit, (int) ini_get('max_execution_time'));
    }
}
