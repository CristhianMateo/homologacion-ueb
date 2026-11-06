<?php

namespace Database\Seeders;

use App\Models\Carrera;
use App\Models\CoordinadorCarrera;
use App\Models\TramiteProceso;
use App\Models\User;
use App\Services\StudentImportService;
use App\Services\StudentSolicitudService;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class RichDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Los datos de demostración solo se permiten en local/testing.');
        }

        $this->call(WorkflowPracticeSeeder::class);

        $admin = User::where('email', 'administrador.demo@example.test')->role('administrador')->firstOrFail();
        $coordinator = User::where('email', 'coordinador.demo@example.test')->role('coordinador')->firstOrFail();
        $secretary = User::where('email', 'secretaria.demo@example.test')->role('secretaria')->firstOrFail();
        $career = Carrera::where('nombre', 'Contabilidad y Auditoría')->with(['facultad', 'modalidades'])->firstOrFail();
        $modality = $career->modalidades->firstWhere('nombre', 'Presencial');
        if (! $career->facultad?->activa || ! $modality?->activa) {
            throw new RuntimeException('La carrera de Contabilidad y su modalidad presencial deben estar activas.');
        }

        [$csvPath, $expected] = $this->prepareStudentCsv((int) $career->numero_ciclos);
        try {
            $counts = DB::transaction(function () use ($admin, $coordinator, $secretary, $career, $modality, $csvPath, $expected): array {
                CoordinadorCarrera::firstOrCreate(['coordinador_id' => $coordinator->id, 'carrera_id' => $career->id]);
                $secretary->carrerasSecretaria()->syncWithoutDetaching([$career->id]);

                $service = app(StudentImportService::class);
                $preview = $service->preview(
                    new UploadedFile($csvPath, 'contabilidad-demo.csv', 'text/csv', null, true),
                    $career->id,
                    $admin,
                    false,
                    ['facultad_id' => $career->facultad_id, 'carrera_id' => $career->id, 'modalidad_id' => $modality->id],
                );
                $errors = collect($preview->filas)->filter(fn (array $row): bool => $row['estado'] === 'error');
                if ($errors->isNotEmpty()) {
                    throw new RuntimeException('CSV demo no importado: '.$errors->count().' filas inválidas. Primera fila: '.implode(' ', $errors->first()['errores']));
                }

                $batch = $service->confirm($preview->id, $admin);
                $counts = $batch->resultado;
                if ($counts['errores'] !== 0 || $expected !== $counts['creados'] + $counts['existentes']) {
                    throw new RuntimeException('La importación demo quedó incompleta; se revirtieron sus cambios.');
                }

                $this->createPracticeRequests($coordinator, $secretary);

                return $counts;
            });
        } finally {
            unlink($csvPath);
        }

        $this->command?->info('Padrón demo de Contabilidad: '.$counts['creados'].' estudiantes nuevos y '.$counts['existentes'].' ya existentes; ciclos y paralelos A, B y C.');
        $this->command?->info('También hay dos estudiantes de práctica, tres mallas, materias, sílabos, plantillas y solicitudes de ambos tipos.');
    }

    /** @return array{string, int} */
    private function prepareStudentCsv(int $maximumCycle): array
    {
        $sourcePath = base_path('../contabilidad_300_estudiantes_coordinador.csv');
        if (! is_file($sourcePath) || $maximumCycle < 1) {
            throw new RuntimeException('Falta el CSV de estudiantes de Contabilidad o la carrera no tiene ciclos.');
        }

        $csvPath = tempnam(sys_get_temp_dir(), 'ueb-demo-students-');
        if ($csvPath === false) {
            throw new RuntimeException('No se pudo preparar el CSV de demostración.');
        }

        $source = fopen($sourcePath, 'r');
        $destination = fopen($csvPath, 'w');
        if ($source === false || $destination === false) {
            if (is_resource($source)) {
                fclose($source);
            }
            if (is_resource($destination)) {
                fclose($destination);
            }
            unlink($csvPath);
            throw new RuntimeException('No se pudo abrir el CSV de demostración.');
        }

        try {
            $header = fgetcsv($source, 0, ',', '"', '');
            if ($header !== false) {
                $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]);
            }
            if ($header !== StudentImportService::HEADERS) {
                throw new RuntimeException('El CSV de demostración tiene columnas inesperadas.');
            }
            fputcsv($destination, [...$header, 'ciclo_academico', 'paralelo'], ',', '"', '');
            $index = 0;
            while (($row = fgetcsv($source, 0, ',', '"', '')) !== false) {
                if (count($row) !== count($header)) {
                    throw new RuntimeException('El CSV de demostración contiene una fila incompleta.');
                }
                $cycle = $index % $maximumCycle + 1;
                $parallel = ['A', 'B', 'C'][intdiv($index, $maximumCycle) % 3];
                fputcsv($destination, [...$row, $cycle, $parallel], ',', '"', '');
                $index++;
            }

            return [$csvPath, $index];
        } catch (\Throwable $exception) {
            unlink($csvPath);
            throw $exception;
        } finally {
            fclose($source);
            fclose($destination);
        }
    }

    private function createPracticeRequests(User $coordinator, User $secretary): void
    {
        $assignment = CoordinadorCarrera::where('coordinador_id', $coordinator->id)
            ->whereHas('carrera', fn ($query) => $query->where('nombre', '[DEMO] Ingeniería de Software'))
            ->firstOrFail();
        foreach ([
            ['homologacion.prueba@example.test', 'homologacion', 'otra_universidad', $secretary],
            ['reconocimiento.prueba@example.test', 'reconocimiento', 'malla_a_malla', $coordinator],
        ] as [$email, $procedure, $type, $actor]) {
            $student = User::where('email', $email)->role('estudiante')->firstOrFail();
            $process = TramiteProceso::whereHas('tipoTramite', fn ($query) => $query->where('nombre', $procedure))
                ->whereHas('tipoProceso', fn ($query) => $query->where('nombre', $type))->firstOrFail();
            if (! $student->solicitudesComoEstudiante()->where('tramite_proceso_id', $process->id)->exists()) {
                app(StudentSolicitudService::class)->create($student, [
                    'coordinador_carrera_id' => $assignment->id,
                    'tramite_proceso_id' => $process->id,
                ], $actor);
            }
        }
    }
}
