<?php

namespace App\Services;

use App\Models\Solicitud;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\TemplateProcessor;
use ZipArchive;

class OfficialReportService
{
    public function schema(Solicitud $s): array
    {
        $s->loadMissing(['estudiante', 'carrera.facultad', 'coordinador', 'resultado.mallaOrigen.modalidad', 'resultado.mallaDestino.modalidad', 'resultado.mallaDestino.asignaturas', 'comparacionesAsignaturas.asignaturasOrigen', 'comparacionesAsignaturas.asignaturaOrigen', 'comparacionesAsignaturas.asignaturaDestino']);
        $field = fn (string $key, string $label, string $group, string $type = 'text', mixed $value = ''): array => compact('key', 'label', 'group', 'type', 'value');
        $deans = User::role('decano')->where('cuenta_activa', true)->whereHas('facultadesDecano', fn ($q) => $q->where('facultades.id', $s->carrera->facultad_id))->limit(2)->get();
        $fields = [
            $field('tratamiento_estudiante', 'Tratamiento del estudiante en el documento', 'Estudiante', 'student_title', 'estudiante'),
            $field('numero_oficio', 'Número de oficio del informe', 'Oficio', 'text', 'INF-'.($s->isRecognition() ? 'REC' : 'HOM').'-'.now('America/Guayaquil')->year.'-'.$s->id),
            $field('fecha_informe', 'Fecha del informe', 'Oficio', 'date', now('America/Guayaquil')->toDateString()),
            $field('decano_tratamiento', 'Tratamiento del decano (Dr., Ing., etc.)', 'Destinatario'),
            $field('decano_nombre', 'Nombre del decano destinatario', 'Destinatario', 'text', $deans->count() === 1 ? $deans->first()->nombres_completos : ''),
            $field('coordinador_tratamiento', 'Tratamiento del coordinador (Ing., Mgtr., etc.)', 'Responsable'),
        ];
        if (! filled($s->resultado?->mallaDestino?->modalidad?->nombre)) {
            $fields[] = $field('modalidad', 'Modalidad de destino (no registrada en la malla)', 'Estudios de destino');
        }
        $specific = $s->isRecognition() ? [
            ['tipo_comunicacion', 'Tipo de comunicación recibida', 'Antecedentes', 'communication_type', 'oficio'],
            ['oficio_solicitud', 'Número del oficio o memorando recibido', 'Antecedentes'],
            ['fecha_oficio_solicitud', 'Fecha del oficio o memorando recibido', 'Antecedentes', 'date'],
            ['resolucion_ces', 'Resolución del CES sobre cambios sustantivos', 'Plan de transición'],
            ['fecha_resolucion_ces', 'Fecha de la resolución del CES', 'Plan de transición', 'date'],
            ['acuerdo_ajustes', 'Acuerdo sobre ajustes curriculares', 'Plan de transición'],
            ['fecha_acuerdo_ajustes', 'Fecha del acuerdo de ajustes curriculares', 'Plan de transición', 'date'],
            ['referencia_plan_transicion', 'Resolución del Consejo que aprobó el plan de transición', 'Plan de transición'],
            ['ciclos_malla', 'Número de ciclos del plan de transición', 'Plan de transición', 'number'],
        ] : [
            ['fecha_solicitud', 'Fecha de recepción del pedido', 'Antecedentes', 'date', $s->created_at?->timezone('America/Guayaquil')->toDateString()],
            ['ciclos_cursados', 'Ciclos cursados (ej.: un ciclo)', 'Estudios de origen'],
            ['periodo_origen', 'Período de las asignaturas de origen', 'Estudios de origen'],
            ['ciclo_periodo', 'Ciclo y período certificado (tabla de ciclos cursados)', 'Estudios de origen'],
            ['modalidad_origen', 'Modalidad de origen', 'Estudios de origen', 'text', $s->resultado?->mallaOrigen?->modalidad?->nombre ?? ''],
            ['puntaje_admision', 'Puntaje de admisión del estudiante', 'Movilidad', 'number'],
            ['puntaje_cohorte', 'Puntaje de cohorte de la carrera receptora', 'Movilidad', 'number'],
            ['referencia_movilidad', 'Número del informe o resolución de movilidad', 'Movilidad'],
            ['fecha_movilidad', 'Fecha del informe de movilidad', 'Movilidad', 'date'],
            ['periodo_academico', 'Período Académico Ordinario de la recomendación', 'Recomendación'],
        ];
        foreach ($specific as $definition) {
            $fields[] = $field(...$definition);
        }
        $fields[] = $field('recomendacion_matricula', 'Indicación de matrícula y asignaturas pendientes', 'Recomendación', 'textarea', 'Continuar el trámite conforme al resultado del informe técnico y a las asignaturas aprobadas y pendientes detalladas en la comparativa.');
        foreach ($fields as &$definition) {
            if ($definition['key'] === 'modalidad_origen') {
                $definition['automatico'] = filled($definition['value']);
            }
            if ($definition['key'] === 'ciclos_malla') {
                $levels = $s->resultado?->mallaDestino?->asignaturas->pluck('nivel_ciclo')->filter(fn ($level) => is_numeric($level) && (int) $level > 0);
                if ($levels?->isNotEmpty() && $levels->count() === $s->resultado->mallaDestino->asignaturas->count()) {
                    $definition['value'] = (int) $levels->max();
                    $definition['automatico'] = true;
                }
            }
            $definition['required'] = ! in_array($definition['key'], ['decano_tratamiento', 'coordinador_tratamiento'], true);
            $definition['automatico'] = $definition['automatico'] ?? in_array($definition['key'], ['numero_oficio', 'fecha_informe', 'fecha_solicitud', 'tratamiento_estudiante', 'decano_tratamiento', 'coordinador_tratamiento', 'recomendacion_matricula'], true);
            if ($definition['key'] === 'decano_nombre') {
                $definition['automatico'] = filled($definition['value']);
            }
        }
        unset($definition);
        $defaults = collect($fields)->mapWithKeys(fn ($f) => [$f['key'] => $f['value']])->all();
        $defaults['calificaciones'] = $s->comparacionesAsignaturas->mapWithKeys(fn ($c) => [(string) $c->id => ['origen' => $c->calificacion_origen ?? '', 'destino' => $c->calificacion_destino ?? '', 'estado_origen' => 'Aprobado']])->all();
        $saved = $s->resultado?->informe_borrador ?? [];
        $latest = $s->documentosGenerados()->where('tipo', 'informe')->orderByDesc('version')->first();

        $reference = ! (Str::contains(Str::lower(Str::ascii($s->carrera->nombre)), 'administracion de empresas') && Str::contains(Str::lower(Str::ascii($s->carrera->facultad?->nombre ?? '')), 'ciencias administrativas'));

        return [
            'referencia_pendiente_validacion' => $reference,
            'disponible' => true,
            'modelo_original_asignado' => Str::contains(Str::lower(Str::ascii($s->carrera->nombre)), 'administracion de empresas') && Str::contains(Str::lower(Str::ascii($s->carrera->facultad?->nombre ?? '')), 'ciencias administrativas'),
            'modelo' => $s->isRecognition() ? 'Informe de Reconocimiento — Administración de Empresas' : 'Informe técnico de Homologación — Administración de Empresas',
            'aviso' => $reference ? 'REFERENCIA PENDIENTE DE VALIDACIÓN INSTITUCIONAL: se utiliza temporalmente el modelo de Administración de Empresas para esta carrera.' : 'Modelo de Administración de Empresas. Se conserva el Word original; cambian únicamente los campos y las regiones de datos.',
            'campos' => $fields,
            'automaticos' => ['Estudiante' => $s->estudiante->nombres_completos, 'Identificación' => $s->estudiante->cedula, 'Carrera' => $s->carrera->nombre, 'Facultad' => $s->carrera->facultad?->nombre, 'Coordinador' => $s->coordinador->nombres_completos, 'Institución de origen' => $s->procedencia_estudios, 'Carrera de origen' => $s->carrera_origen, 'Malla de origen' => $s->resultado?->mallaOrigen?->nombre, 'Malla de destino' => $s->resultado?->mallaDestino?->nombre],
            'comparaciones' => $s->comparacionesAsignaturas->map(fn ($c) => ['id' => $c->id, 'origen' => ($c->asignaturasOrigen->isNotEmpty() ? $c->asignaturasOrigen : collect([$c->asignaturaOrigen]))->pluck('nombre_asignatura')->implode(' + '), 'destino' => $c->asignaturaDestino->nombre_asignatura, 'nota_origen_registrada' => $c->calificacion_origen !== null, 'nota_destino_registrada' => $c->calificacion_destino !== null])->values(),
            'datos' => array_replace($defaults, $saved['datos'] ?? $latest?->contenido['datos_preparacion'] ?? []),
            'copiar_nota_origen' => $s->isRecognition(),
            'revision' => $saved['revision'] ?? null,
            'version_base' => $latest?->id,
            'editable' => ! $latest?->firma_verificada_at && ! $latest?->demostracion_autorizada_at && (! $s->decanatoExpediente || $s->decanatoExpediente->estado === 'informe_pendiente_firma'),
        ];
    }

    public function validate(Solicitud $s, array $payload, bool $complete): array
    {
        $schema = $this->schema($s);
        abort_unless($schema['disponible'], 422, 'Esta carrera aún no tiene su modelo asignado. El formato de Administración de Empresas no se aplica automáticamente a otras carreras.');
        Validator::make($payload, ['datos' => ['required', 'array']])->validate();
        $payload['datos'] = array_replace($schema['datos'], $payload['datos']);
        $required = $complete ? 'required' : 'nullable';
        $rules = ['datos' => ['required', 'array:'.implode(',', [...array_column($schema['campos'], 'key'), 'calificaciones'])]];
        foreach ($schema['campos'] as $f) {
            $rules['datos.'.$f['key']] = [($f['required'] ?? true) ? $required : 'nullable', ...match ($f['type']) {
                'communication_type' => ['string', 'in:oficio,memorando'], 'student_title' => ['string', 'in:señorita,señor,estudiante'], 'date' => ['date_format:Y-m-d'], 'number' => ['numeric', 'between:0,1000'],
                default => ['string', 'max:'.($f['type'] === 'textarea' ? 4000 : 255)],
            }];
        }
        if ($s->isRecognition()) {
            $rules['datos.ciclos_malla'] = [$required, 'integer', 'between:1,20'];
        }
        $ids = $s->comparacionesAsignaturas->pluck('id')->map(fn ($id) => (string) $id)->all();
        $rules['datos.calificaciones'] = ['present', 'array:'.implode(',', $ids)];
        foreach ($ids as $id) {
            $rules['datos.calificaciones.'.$id] = [$required, 'array:origen,destino,estado_origen'];
            foreach (['origen', 'destino'] as $grade) {
                $rules['datos.calificaciones.'.$id.'.'.$grade] = [$required, 'numeric', 'between:0,10'];
            }
            if ($s->isRecognition()) {
                $rules['datos.calificaciones.'.$id.'.destino'][] = function (string $attribute, mixed $value, \Closure $fail) use ($payload, $id): void {
                    $origin = data_get($payload, 'datos.calificaciones.'.$id.'.origen');
                    if (is_numeric($origin) && is_numeric($value) && (float) $origin !== (float) $value) {
                        $fail('La calificación de destino debe conservar la calificación de origen registrada para Reconocimiento.');
                    }
                };
            }
            $rules['datos.calificaciones.'.$id.'.estado_origen'] = [$required, 'in:Aprobado,Reprobado'];
        }
        foreach ($s->comparacionesAsignaturas as $comparison) {
            foreach (['origen', 'destino'] as $side) {
                $registered = $comparison->{'calificacion_'.$side};
                if ($registered !== null) {
                    $rules['datos.calificaciones.'.$comparison->id.'.'.$side][] = function (string $attribute, mixed $value, \Closure $fail) use ($registered): void {
                        if ($value !== null && is_numeric($value) && (float) $value !== (float) $registered) {
                            $fail('Esta calificación ya está registrada en el análisis académico. No puede reemplazarla desde el informe.');
                        }
                    };
                }
            }
        }
        $attributes = collect($schema['campos'])->mapWithKeys(fn ($f) => ['datos.'.$f['key'] => $f['label']])->all();

        $data = Validator::make($payload, $rules, ['required' => 'Complete :attribute antes de generar el informe.', 'date_format' => 'Ingrese una fecha válida para :attribute.', 'numeric' => 'Ingrese un número válido para :attribute.', 'between.numeric' => ':attribute debe estar entre :min y :max.', 'in' => 'Seleccione una opción válida para :attribute.', 'max.string' => ':attribute permite hasta :max caracteres.'], $attributes)->validate()['datos'];
        if ($complete) {
            foreach ($schema['automaticos'] as $label => $value) {
                if ($s->isRecognition() && in_array($label, ['Institución de origen', 'Carrera de origen'], true)) {
                    continue;
                }
                if (! filled($value)) {
                    throw ValidationException::withMessages(['datos' => 'Complete '.$label.' en el expediente antes de generar el informe.']);
                }
            }
        }

        return $data;
    }

    public function assertEditable(Solicitud $s, ?int $base = null): void
    {
        abort_unless($s->resultado, 409, 'Finalice primero el análisis académico.');
        abort_unless(in_array(app(SolicitudWorkflowService::class)->currentState($s), ['revisado', 'aprobado', 'informe_pendiente_firma', 'decanato_informe_pendiente_firma'], true), 409, 'El expediente no está en una etapa que permita preparar el informe.');
        $latest = $s->documentosGenerados()->where('tipo', 'informe')->orderByDesc('version')->first();
        abort_unless($latest?->id === $base, 409, 'El informe cambió. Recargue la preparación.');
        abort_if($latest?->firma_verificada_at || $latest?->demostracion_autorizada_at || ($s->decanatoExpediente && $s->decanatoExpediente->estado !== 'informe_pendiente_firma'), 409, 'No puede reemplazar una versión firmada o remitida desde este formulario.');
    }

    public function saveDraft(User $actor, Solicitud $s, array $payload): array
    {
        return DB::transaction(function () use ($actor, $s, $payload): array {
            $s = app(CoordinatorAccessService::class)->solicitud($actor, $s->id, true);
            $this->assertEditable($s, $payload['version_base'] ?? null);
            abort_unless(($s->resultado->informe_borrador['revision'] ?? null) === ($payload['revision'] ?? null), 409, 'Otro cambio actualizó el borrador. Recargue antes de guardarlo.');
            $data = $this->validate($s, $payload, false);
            $s->resultado->update(['informe_borrador' => ['datos' => $data, 'revision' => (string) Str::uuid(), 'usuario_id' => $actor->id, 'guardado_at' => now()->toISOString()]]);

            return $this->schema($s->fresh());
        });
    }

    public function render(Solicitud $s, array $data): array
    {
        $schema = $this->schema($s);
        $kind = $s->isRecognition() ? 'reconocimiento' : 'homologacion';
        $template = resource_path('official-reports/'.$kind.'.docx');
        $manifest = json_decode(file_get_contents(resource_path('official-reports/manifest.json')), true, flags: JSON_THROW_ON_ERROR)[$kind];
        abort_unless(hash_equals($manifest['template_sha256'], hash_file('sha256', $template)), 409, 'La plantilla institucional cambió. Revise su integridad.');
        $directory = storage_path('framework/cache/official-'.Str::uuid());
        File::makeDirectory($directory, 0700, true);
        $oldTemp = Settings::getTempDir();
        Settings::setTempDir($directory);
        Settings::setOutputEscapingEnabled(true);
        try {
            $processor = new TemplateProcessor($template);
            [$values, $rows, $approved, $pending] = $this->values($s, $data);
            $processor->cloneRowAndSetValues('fila', $rows);
            if ($s->isRecognition()) {
                $processor->cloneRowAndSetValues('pendiente_ciclo', $pending);
            } else {
                $processor->cloneRowAndSetValues('aprobado_ciclo', $approved);
                $processor->cloneRowAndSetValues('ciclo_fila', [['ciclo_fila' => '1', 'ciclo_periodo' => $data['ciclo_periodo']]]);
            }
            $processor->setValues($values);
            $path = $directory.'/informe.docx';
            $processor->saveAs($path);
            $archive = new ZipArchive;
            $archive->open($path);
            $xml = $archive->getFromName('word/document.xml');
            $xml = $this->summaryLists($xml);
            if ($s->isRecognition()) {
                $xml = $this->withoutSimilarityColumn($xml);
            }
            if ($schema['referencia_pendiente_validacion']) {
                $notice = '<w:p><w:pPr><w:spacing w:after="120"/></w:pPr><w:r><w:rPr><w:b/><w:color w:val="9C3500"/></w:rPr><w:t>REFERENCIA PENDIENTE DE VALIDACIÓN INSTITUCIONAL — modelo adaptado de Administración de Empresas.</w:t></w:r></w:p>';
                $xml = str_replace('<w:body>', '<w:body>'.$notice, $xml);
            }
            $archive->addFromString('word/document.xml', $xml);
            $archive->close();
            if (preg_match_all('/\$\{([^}]+)\}/', $xml, $missing)) {
                throw ValidationException::withMessages(['datos' => 'Campos pendientes de la plantilla: '.implode(', ', array_unique($missing[1]))]);
            }

            return ['docx' => file_get_contents($path), 'pdf' => app(OfficePdfConverter::class)->convert($path, $directory), 'snapshot' => ['formato' => 'word_original_'.$kind, 'modelo' => $schema['modelo'], 'referencia_pendiente_validacion' => $schema['referencia_pendiente_validacion'], 'archivo_referencia' => $manifest['source_name'], 'source_sha256' => $manifest['source_sha256'], 'template_sha256' => $manifest['template_sha256'], 'datos_preparacion' => $data, 'valores_automaticos' => $values, 'comparaciones' => $rows]];
        } finally {
            Settings::setTempDir($oldTemp);
            File::deleteDirectory($directory);
        }
    }

    public function preview(User $actor, Solicitud $s, array $payload): array
    {
        $this->assertEditable($s, $payload['version_base'] ?? null);
        abort_unless(($s->resultado->informe_borrador['revision'] ?? null) === ($payload['revision'] ?? null), 409, 'El borrador cambió. Recargue antes de previsualizar.');
        $data = $this->validate($s, $payload, true);
        $rendered = $this->render($s, $data);
        $token = (string) Str::uuid();
        Cache::put('official-preview:'.$token, [...$rendered, 'actor' => $actor->id, 'solicitud' => $s->id, 'version_base' => $payload['version_base'] ?? null, 'revision' => $payload['revision'] ?? null], now()->addMinutes(30));

        return ['vista_previa' => $token, 'pdf_base64' => base64_encode($rendered['pdf']), 'caduca_en_minutos' => 30];
    }

    public function publish(User $actor, Solicitud $record, string $token): string
    {
        $paths = [];
        try {
            return DB::transaction(function () use ($actor, $record, $token, &$paths): string {
                $s = app(CoordinatorAccessService::class)->solicitud($actor, $record->id, true);
                $existing = $s->documentosGenerados()->where('tipo', 'informe')->orderByDesc('version')->first();
                if (($existing?->contenido['vista_previa'] ?? null) === $token) {
                    return $existing->ruta_pdf;
                }
                $preview = Cache::get('official-preview:'.$token);
                abort_unless($preview && $preview['actor'] === $actor->id && $preview['solicitud'] === $s->id, 409, 'La vista previa caducó o no pertenece a este expediente. Vuelva a previsualizar.');
                $kind = $s->isRecognition() ? 'reconocimiento' : 'homologacion';
                $manifest = json_decode(file_get_contents(resource_path('official-reports/manifest.json')), true, flags: JSON_THROW_ON_ERROR)[$kind];
                abort_unless(hash_equals($manifest['template_sha256'], $preview['snapshot']['template_sha256']), 409, 'El modelo institucional cambió después de la vista previa. Vuelva a previsualizar.');
                $this->assertEditable($s, $preview['version_base']);
                abort_unless(($s->resultado->informe_borrador['revision'] ?? null) === $preview['revision'], 409, 'El borrador cambió después de la vista previa. Vuelva a revisarlo.');
                $this->validate($s, ['datos' => $preview['snapshot']['datos_preparacion']], true);
                // Preserve any historical report before assigning the next version.
                $old = $s->resultado->ruta_informe_tecnico;
                if (! $existing && $old && Storage::disk('local')->exists($old)) {
                    $s->documentosGenerados()->create(['tipo' => 'informe', 'version' => 1, 'autor_id' => $actor->id, 'ruta_pdf' => $old, 'sha256' => hash('sha256', Storage::disk('local')->get($old)), 'contenido' => ['origen' => 'Informe histórico conservado']]);
                }
                $base = 'documentos-generados/'.$s->id.'-'.Str::uuid();
                foreach (['pdf', 'docx'] as $extension) {
                    $paths[] = $path = $base.'.'.$extension;
                    abort_unless(Storage::disk('local')->put($path, $preview[$extension]), 500, 'No fue posible guardar el informe.');
                }
                $gradesByDestination = [];
                foreach ($s->comparacionesAsignaturas as $comparison) {
                    $grades = $preview['snapshot']['datos_preparacion']['calificaciones'][(string) $comparison->id];
                    $changes = [];
                    foreach (['origen', 'destino'] as $side) {
                        if ($comparison->{'calificacion_'.$side} === null) {
                            $changes['calificacion_'.$side] = $grades[$side];
                        }
                    }
                    if ($changes !== []) {
                        $comparison->update($changes);
                    }
                    $gradesByDestination[$comparison->asignaturaDestino->codigo_asignatura.' · '.$comparison->asignaturaDestino->nombre_asignatura] = $grades;
                }
                $criteria = $s->resultado->criterios_aplicados ?? [];
                foreach ($criteria['asignaturas'] ?? [] as $index => $subject) {
                    if (($subject['creditos_reconocidos'] ?? 0) > 0 && isset($gradesByDestination[$subject['destino']])) {
                        $grades = $gradesByDestination[$subject['destino']];
                        $criteria['asignaturas'][$index]['calificacion_origen'] = (float) $grades['origen'];
                        $criteria['asignaturas'][$index]['calificacion_destino'] = (float) $grades['destino'];
                    }
                }
                $version = (int) $s->documentosGenerados()->where('tipo', 'informe')->max('version') + 1;
                $document = $s->documentosGenerados()->create(['expediente_id' => $s->decanatoExpediente?->id, 'tipo' => 'informe', 'version' => $version, 'autor_id' => $actor->id, 'ruta_pdf' => $base.'.pdf', 'sha256' => hash('sha256', $preview['pdf']), 'contenido' => [...$preview['snapshot'], 'numero' => $preview['snapshot']['datos_preparacion']['numero_oficio'], 'archivo_docx' => $base.'.docx', 'generada_automaticamente' => true, 'vista_previa' => $token]]);
                $s->resultado->update([
                    'ruta_informe_tecnico' => $document->ruta_pdf, 'informe_generado_at' => now(),
                    'criterios_aplicados' => $criteria,
                    'informe_borrador' => ['datos' => $preview['snapshot']['datos_preparacion'], 'revision' => (string) Str::uuid(), 'usuario_id' => $actor->id, 'guardado_at' => now()->toISOString(), 'version_generada' => $version],
                ]);
                if ($s->circuito_electronico) {
                    app(DecanatoWorkflowService::class)->begin($actor, $s);
                } elseif ($s->isRecognition()) {
                    app(AcademicDocumentService::class)->prepareLegacyDraft($actor, $s);
                }
                DB::table('movimientos_expediente')->insert(['solicitud_id' => $s->id, 'usuario_id' => $actor->id, 'tipo' => 'documento', 'observacion' => 'Informe versión '.$version.' generado desde el Word original '.$preview['snapshot']['modelo'].'. Datos confirmados por el coordinador.', 'created_at' => now(), 'updated_at' => now()]);
                DB::afterCommit(fn () => Cache::forget('official-preview:'.$token));

                return $document->ruta_pdf;
            });
        } catch (\Throwable $exception) {
            foreach ($paths as $path) {
                Storage::disk('local')->delete($path);
            }
            throw $exception;
        }
    }

    private function values(Solicitud $s, array $data): array
    {
        $rows = [];
        $approved = collect();
        $comparisons = $s->comparacionesAsignaturas->sortBy(fn ($c) => is_numeric($c->asignaturaDestino?->nivel_ciclo) ? (int) $c->asignaturaDestino->nivel_ciclo : PHP_INT_MAX)->values();
        foreach ($comparisons as $i => $c) {
            $sources = $c->asignaturasOrigen->isNotEmpty() ? $c->asignaturasOrigen : collect([$c->asignaturaOrigen]);
            $destination = $c->asignaturaDestino;
            $accepts = $s->acceptsSimilarity((float) $c->porcentaje_coincidencia) && $sources->sum('numero_creditos') >= $destination->numero_creditos;
            if ($accepts) {
                $approved->push($destination);
            }
            $grades = $data['calificaciones'][(string) $c->id];
            $rows[] = ['fila' => (string) ($i + 1), 'numero_destino' => (string) ($i + 1), 'ciclo_origen' => $sources->pluck('nivel_ciclo')->implode(' / '), 'periodo_origen' => $data['periodo_origen'] ?? '', 'origen' => $sources->pluck('nombre_asignatura')->implode(' + '), 'creditos_origen' => (string) $sources->sum('numero_creditos'), 'calificacion_origen' => rtrim(rtrim(number_format((float) $grades['origen'], 2, ',', ''), '0'), ','), 'estado_origen' => $grades['estado_origen'], 'ciclo_destino' => (string) $destination->nivel_ciclo, 'destino' => $destination->nombre_asignatura, 'creditos_destino' => (string) $destination->numero_creditos, 'calificacion_destino' => rtrim(rtrim(number_format((float) $grades['destino'], 2, ',', ''), '0'), ','), 'coincidencia' => rtrim(rtrim(number_format((float) $c->porcentaje_coincidencia, 2, ',', ''), '0'), ','), 'resultado' => $accepts ? ($s->isRecognition() ? 'Aprueba' : 'Homologada') : ($s->isRecognition() ? 'No aprueba' : 'No homologada')];
        }
        $pending = ($s->resultado->mallaDestino?->asignaturas ?? collect())->whereNotIn('id', $approved->pluck('id'))->groupBy('nivel_ciclo');
        $values = [...$data, 'estudiante' => $s->estudiante->nombres_completos, 'estudiante_mayusculas' => mb_strtoupper($s->estudiante->nombres_completos), 'cedula' => $s->estudiante->cedula, 'carrera' => $s->carrera->nombre, 'carrera_origen' => $s->carrera_origen, 'universidad_origen' => $s->procedencia_estudios, 'modalidad' => $data['modalidad'] ?? $s->resultado->mallaDestino?->modalidad?->nombre ?? '', 'coordinador_con_tratamiento' => trim(($data['coordinador_tratamiento'] ?? '').' '.$s->coordinador->nombres_completos), 'decano_con_tratamiento' => trim(($data['decano_tratamiento'] ?? '').' '.$data['decano_nombre']), 'total_asignaturas' => (string) $approved->unique('id')->count()];
        $female = $data['tratamiento_estudiante'] === 'señorita';
        $neutral = $data['tratamiento_estudiante'] === 'estudiante';
        $values['articulo_estudiante'] = $neutral ? 'el/la' : ($female ? 'la' : 'el');
        $values['articulo_estudiante_mayuscula'] = $neutral ? 'El/la' : ($female ? 'La' : 'El');
        $values['portador_estudiante'] = $neutral ? 'portador/a' : ($female ? 'portadora' : 'portador');
        unset($values['calificaciones']);
        foreach ($data as $key => $value) {
            if (str_starts_with($key, 'fecha_') && is_string($value)) {
                $date = Carbon::createFromFormat('!Y-m-d', $value, 'America/Guayaquil');
                $values[$key.'_larga'] = $date->locale('es')->translatedFormat('j \d\e F \d\e\l Y');
                $values[$key.'_corta'] = $date->format('d/m/Y');
            }
        }
        $summary = $approved->groupBy('nivel_ciclo')->map(fn ($subjects, $cycle) => ['aprobado_ciclo' => (string) $cycle, 'aprobado_asignaturas' => $subjects->pluck('nombre_asignatura')->implode("\n"), 'aprobado_cantidad' => (string) $subjects->count()])->values()->all();
        $pendingRows = $pending->map(fn ($subjects, $cycle) => ['pendiente_ciclo' => (string) $cycle, 'pendiente_asignaturas' => $subjects->pluck('nombre_asignatura')->implode('; ')])->values()->all();

        if ($summary === []) {
            $summary = [['aprobado_ciclo' => '—', 'aprobado_asignaturas' => 'No se registran asignaturas homologadas.', 'aprobado_cantidad' => '0']];
        }
        if ($pendingRows === []) {
            $pendingRows = [['pendiente_ciclo' => '—', 'pendiente_asignaturas' => 'No existen asignaturas pendientes en la malla seleccionada.']];
        }

        return [$values, $rows, $summary, $pendingRows];
    }

    private function withoutSimilarityColumn(string $xml): string
    {
        $document = new \DOMDocument;
        $document->loadXML($xml, LIBXML_NONET);
        $xpath = new \DOMXPath($document);
        $namespace = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
        $xpath->registerNamespace('w', $namespace);
        $headers = iterator_to_array($xpath->query('//w:tc[normalize-space(.)="Similitud %" or normalize-space(.)="Similitud (%)"]'));
        foreach ($headers as $header) {
            $table = $xpath->query('ancestor::w:tbl[1]', $header)->item(0);
            $column = 0;
            foreach ($xpath->query('preceding-sibling::w:tc', $header) as $cell) {
                $column += (int) ($xpath->evaluate('string(w:tcPr/w:gridSpan/@w:val)', $cell) ?: 1);
            }
            foreach ($xpath->query('./w:tr', $table) as $row) {
                $position = 0;
                foreach (iterator_to_array($xpath->query('./w:tc', $row)) as $cell) {
                    $span = $xpath->query('./w:tcPr/w:gridSpan', $cell)->item(0);
                    $width = $span ? (int) $span->getAttributeNS($namespace, 'val') : 1;
                    if ($position <= $column && $column < $position + $width) {
                        if ($width > 1) {
                            $span->setAttributeNS($namespace, 'w:val', (string) ($width - 1));
                        } else {
                            $row->removeChild($cell);
                        }
                        break;
                    }
                    $position += $width;
                }
            }
            $grid = $xpath->query('./w:tblGrid/w:gridCol', $table)->item($column);
            $grid?->parentNode->removeChild($grid);
        }

        return $document->saveXML();
    }

    private function summaryLists(string $xml): string
    {
        $document = new \DOMDocument;
        $document->loadXML($xml, LIBXML_NONET);
        $xpath = new \DOMXPath($document);
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        foreach ($xpath->query('//w:tbl[w:tr[1]/w:tc[contains(string(.), "Asignaturas Homologadas")]]/w:tr[position()>1]/w:tc[2]') as $cell) {
            $paragraphs = iterator_to_array($xpath->query('./w:p', $cell));
            foreach ($paragraphs as $paragraph) {
                if (trim($paragraph->textContent) === '' && count($paragraphs) > 1) {
                    $cell->removeChild($paragraph);
                }
            }
            $first = $xpath->query('./w:p', $cell)->item(0);
            if (! $first) {
                continue;
            }
            $lines = [''];
            foreach ($xpath->query('.//w:t | .//w:br', $first) as $node) {
                if ($node->localName === 'br') {
                    $lines[] = '';
                } else {
                    $lines[array_key_last($lines)] .= $node->textContent;
                }
            }
            if (count($lines) > 1) {
                foreach ($lines as $line) {
                    $copy = $first->cloneNode(true);
                    $textNodes = iterator_to_array($xpath->query('.//w:t | .//w:br', $copy));
                    $written = false;
                    foreach ($textNodes as $node) {
                        if (! $written && $node->localName === 't') {
                            $node->nodeValue = $line;
                            $written = true;
                        } else {
                            $node->parentNode->removeChild($node);
                        }
                    }
                    $cell->insertBefore($copy, $first);
                }
                $cell->removeChild($first);
            }
        }

        return $document->saveXML();
    }
}
