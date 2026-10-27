<?php

namespace Database\Seeders;

use App\Models\AntecedenteAcademico;
use App\Models\CoordinadorCarrera;
use App\Models\DocumentoRequeridoProceso;
use App\Models\InstitutionalTemplate;
use App\Models\MallaCurricular;
use App\Models\Role;
use App\Models\StudentRegister;
use App\Models\TramiteProceso;
use App\Models\User;
use App\Services\InstitutionalTemplateService;
use App\Services\StudentImportService;
use App\Services\UserService;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use RuntimeException;
use Throwable;

class WorkflowPracticeSeeder extends Seeder
{
    public const INITIAL_PASSWORD = 'PruebaFlujo2026!';

    public const STUDENTS = [
        ['nombres' => 'Valeria', 'apellidos' => 'Torres Prueba', 'cedula' => 'HOMO2026001', 'email' => 'homologacion.prueba@example.test', 'numero_celular' => '0991234501', 'ciclo_academico' => 3, 'tramite' => 'homologacion'],
        ['nombres' => 'Mateo', 'apellidos' => 'Perez Prueba', 'cedula' => 'RECO2026002', 'email' => 'reconocimiento.prueba@example.test', 'numero_celular' => null, 'ciclo_academico' => 4, 'tramite' => 'reconocimiento'],
    ];

    private array $createdFiles = [];

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('La precarga de pruebas solo se permite en local/testing.');
        }
        $role = Role::where('nombre', 'estudiante')->first();
        $admin = User::role('administrador')->where('cuenta_activa', true)->first();
        $assignment = CoordinadorCarrera::with(['coordinador', 'carrera.modalidades', 'carrera.facultad'])
            ->whereHas('coordinador', fn ($q) => $q->where('cuenta_activa', true)->role('coordinador'))
            ->whereHas('carrera', fn ($q) => $q->where('activa', true)->whereHas('facultad', fn ($f) => $f->where('activa', true)))
            ->orderBy('id')->first();
        if (! $role || ! $admin || ! $assignment) {
            throw new RuntimeException('Se necesitan el rol Estudiante y cuentas existentes de Administrador y Coordinador con carrera/facultad activa. No se crean roles ni personal.');
        }
        $career = $assignment->carrera;
        $modality = $career->modalidades->firstWhere('activa', true);
        $secretary = User::role('secretaria')->where('cuenta_activa', true)->whereHas('carrerasSecretaria', fn ($q) => $q->where('carreras.id', $career->id))->first();
        $homologation = TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'homologacion'))->whereHas('tipoProceso', fn ($q) => $q->where('nombre', 'otra_universidad'))->first();
        $recognition = TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'reconocimiento'))->whereHas('tipoProceso', fn ($q) => $q->where('nombre', 'malla_a_malla'))->first();
        if (! $secretary || ! $modality || ! $homologation || ! $recognition) {
            throw new RuntimeException('Faltan Secretaria asignada, modalidad activa o tipos de tramite existentes. No se alteraron datos.');
        }

        $this->createdFiles = [];
        try {
            DB::transaction(function () use ($role, $admin, $assignment, $career, $modality, $homologation): void {
                $destination = MallaCurricular::firstOrCreate(['nombre' => '[PRUEBA FLUJO] Administracion - Destino', 'carrera_id' => $career->id, 'tipo' => 'institucional'], ['creador_id' => $assignment->coordinador_id, 'activa' => true]);
                $this->subjects($destination, false, (int) $career->numero_ciclos);
                $csvRows = [];
                foreach (self::STUDENTS as $data) {
                    $user = User::where('email', $data['email'])->first();
                    if ($user && (! $user->hasRole('estudiante') || $user->roles()->count() !== 1 || $user->cedula !== $data['cedula'] || $user->tipo_identificacion !== 'pasaporte')) {
                        throw new RuntimeException('El correo reservado de prueba pertenece a otra cuenta. Se conserva sin cambios.');
                    }
                    if (! $user) {
                        $user = app(UserService::class)->create(['tipo_identificacion' => 'pasaporte', 'nombres' => $data['nombres'], 'apellidos' => $data['apellidos'], 'nombres_completos' => $data['nombres'].' '.$data['apellidos'], 'cedula' => $data['cedula'], 'email' => $data['email'], 'numero_celular' => $data['numero_celular'], 'rol_id' => $role->id], $admin, false);
                        $user->forceFill(['password' => Hash::make(self::INITIAL_PASSWORD), 'must_change_password' => true])->save();
                    }
                    $cycle = min($data['ciclo_academico'], (int) $career->numero_ciclos);
                    $record = StudentRegister::firstOrCreate(['cedula' => $data['cedula']], ['tipo_identificacion' => 'pasaporte', 'nombres' => $data['nombres'], 'apellidos' => $data['apellidos'], 'email' => $data['email'], 'numero_celular' => $data['numero_celular'], 'ciclo_academico' => $cycle, 'carrera_id' => $career->id, 'user_id' => $user->id, 'importado_por_id' => $admin->id]);
                    if ($record->user_id !== $user->id || $record->carrera_id !== $career->id) {
                        throw new RuntimeException('El registro de prueba ya esta vinculado a otra cuenta o carrera.');
                    }
                    $user->carrerasComoEstudiante()->firstOrCreate(['coordinador_carrera_id' => $assignment->id], ['modalidad_id' => $modality->id]);
                    $internal = $data['tramite'] === 'reconocimiento';
                    $university = $internal ? AntecedenteAcademico::UEB_NAME : 'Universidad de Prueba Academica';
                    $user->antecedentesAcademicos()->firstOrCreate(['universidad_origen' => $university], ['procedencia' => $internal ? 'interna' : 'externa', 'carrera_origen' => $career->nombre, 'carrera_origen_id' => $internal ? $career->id : null, 'tipo_institucion' => 'publica', 'periodo_cursado' => (string) $cycle]);
                    $origin = MallaCurricular::firstOrCreate(['nombre' => '[PRUEBA FLUJO] Origen - '.$data['cedula'], 'estudiante_id' => $user->id, 'tipo' => 'origen'], ['creador_id' => $assignment->coordinador_id, 'activa' => true]);
                    $this->subjects($origin, true, (int) $career->numero_ciclos);
                    $this->csv('materias-'.$data['tramite'].'.csv', ['codigo_asignatura', 'nombre_asignatura', 'numero_creditos', 'nivel_ciclo'], $origin->asignaturas()->orderBy('id')->get()->map(fn ($s) => [$s->codigo_asignatura, $s->nombre_asignatura, $s->numero_creditos, $s->nivel_ciclo])->all());
                    $csvRows[] = ['pasaporte', $data['cedula'], $data['nombres'], $data['apellidos'], $data['email'], $data['numero_celular'] ?? '', $career->nombre];
                }
                foreach (['Solicitud de homologacion - prueba', 'Certificado de calificaciones - prueba', 'Silabos de origen - prueba'] as $name) {
                    DocumentoRequeridoProceso::firstOrCreate(['tramite_proceso_id' => $homologation->id, 'carrera_id' => $career->id, 'nombre_documento' => $name], ['descripcion' => 'Requisito de demostracion para practicar recepcion, observaciones y validacion. Sin validez institucional.', 'origen_configuracion' => 'administrador', 'activo' => true, 'obligatorio' => true]);
                }
                foreach (['homologacion' => ['informe', 'comparativa', 'resolucion'], 'reconocimiento' => ['informe', 'comparativa']] as $procedure => $types) {
                    foreach ($types as $type) {
                        $this->template($career->id, $admin->id, $type, $procedure);
                    }
                }
                $this->csv('estudiantes.csv', StudentImportService::HEADERS, $csvRows);
                $this->csv('materias-destino.csv', ['codigo_asignatura', 'nombre_asignatura', 'numero_creditos', 'nivel_ciclo'], $destination->asignaturas()->orderBy('id')->get()->map(fn ($s) => [$s->codigo_asignatura, $s->nombre_asignatura, $s->numero_creditos, $s->nivel_ciclo])->all());
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($this->createdFiles);
            throw $exception;
        }
        $this->command?->info('Precarga lista en '.$career->nombre.': 2 estudiantes, 3 mallas, 14 materias con silabos y 5 plantillas de prueba sin validar.');
        $this->command?->info('No se crearon roles ni personal. No se enviaron correos ni se abrieron solicitudes. Los datos existentes conservan sus contrasenas.');
        $this->command?->info('Cuentas nuevas: homologacion.prueba@example.test y reconocimiento.prueba@example.test. Clave inicial local: '.self::INITIAL_PASSWORD.' (cambio obligatorio).');
        $this->command?->info('CSV: storage/app/private/pruebas-flujo. Para empezar: Secretaria inicia Homologacion; Coordinador inicia Reconocimiento.');
    }

    private function subjects(MallaCurricular $curriculum, bool $origin, int $maximumCycle): void
    {
        $subjects = [
            ['101', 'Fundamentos de Administracion', 4, 1, ['Proceso administrativo', 'Planificacion estrategica', 'Direccion y control']],
            ['102', 'Contabilidad General', 4, 1, ['Registro contable', 'Balance general', 'Estados financieros']],
            ['103', $origin ? 'Microeconomia' : 'Economia General', $origin ? 2 : 4, 2, $origin ? ['Oferta y demanda', 'Costos de produccion'] : ['Oferta y demanda', 'Costos de produccion', 'Inflacion', 'Politica monetaria']],
            ['104', 'Estadistica Aplicada', 4, 2, ['Tendencia central', 'Dispersion', 'Distribucion normal']],
        ];
        if ($origin) {
            $subjects[] = ['105', 'Macroeconomia', 2, 2, ['Inflacion', 'Politica monetaria']];
        }
        foreach ($subjects as [$code, $name, $credits, $cycle, $topics]) {
            $subject = $curriculum->asignaturas()->firstOrCreate(['codigo_asignatura' => ($origin ? 'PF-ORI-' : 'PF-DES-').$code], ['nombre_asignatura' => $name, 'numero_creditos' => $credits, 'nivel_ciclo' => min($cycle, $maximumCycle), 'hr_carga_horaria' => $credits * 40]);
            foreach ($topics as $index => $topic) {
                $subject->temasSilabo()->firstOrCreate(['tema' => $topic], ['unidad_analitica' => 'Unidad '.($index + 1)]);
            }
        }
    }

    private function template(int $careerId, int $authorId, string $type, string $procedure): void
    {
        $name = '[PRUEBA FLUJO] '.$procedure.' - '.$type;
        if (InstitutionalTemplate::where('carrera_id', $careerId)->where('nombre', $name)->exists()) {
            return;
        }
        $path = tempnam(sys_get_temp_dir(), 'ueb-practice-');
        try {
            $word = new PhpWord;
            $section = $word->addSection();
            $section->addText('SOLO PRUEBA - SIN VALIDEZ INSTITUCIONAL', ['bold' => true, 'color' => 'B91C1C']);
            $section->addText(ucfirst($procedure).' - '.ucfirst($type));
            foreach (['estudiante', 'cedula', 'carrera', 'coordinador', 'fecha', 'numero', 'antecedentes', 'analisis', 'conclusiones', 'recomendaciones', 'fundamentos', 'disposiciones', 'resultado_oficial', 'consejo_referencia'] as $field) {
                $section->addText(ucfirst(str_replace('_', ' ', $field)).': ${'.$field.'}');
            }
            if ($type === 'comparativa') {
                $table = $section->addTable();
                $table->addRow();
                foreach (InstitutionalTemplateService::ROWS as $field) {
                    $table->addCell()->addText('${'.$field.'}');
                }
            }
            IOFactory::createWriter($word, 'Word2007')->save($path);
            $template = app(InstitutionalTemplateService::class)->upload(new UploadedFile($path, $procedure.'-'.$type.'.docx', null, null, true), ['nombre' => $name, 'carrera_id' => $careerId, 'tipo' => $type, 'tramite' => $procedure], $authorId);
            $this->createdFiles[] = $template->ruta;
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    private function csv(string $name, array $headers, array $rows): void
    {
        $path = 'pruebas-flujo/'.$name;
        if (Storage::disk('local')->exists($path)) {
            return;
        }
        $stream = fopen('php://temp', 'w+');
        fwrite($stream, "\xEF\xBB\xBF");
        foreach ([$headers, ...$rows] as $row) {
            fputcsv($stream, $row, ';', '"', '');
        }
        rewind($stream);
        try {
            if (! Storage::disk('local')->put($path, stream_get_contents($stream))) {
                throw new RuntimeException('No se pudo guardar el CSV de practica.');
            }
            $this->createdFiles[] = $path;
        } finally {
            fclose($stream);
        }
    }
}
