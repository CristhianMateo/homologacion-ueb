<?php

namespace Database\Seeders;

use App\Models\Carrera;
use App\Models\User;
use App\Services\StudentImportService;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ComunicacionHibridaStudentsSeeder extends Seeder
{
    public function __construct(private ?string $csvPath = null) {}

    public function run(StudentImportService $service): void
    {
        $path = $this->csvPath ?? storage_path('app/private/comunicacion-hibrida-estudiantes.csv');
        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException('Coloque el CSV verificado en storage/app/private/comunicacion-hibrida-estudiantes.csv.');
        }

        $career = Carrera::query()->whereRaw('LOWER(nombre) = ?', ['comunicación'])
            ->where('activa', true)
            ->whereHas('modalidades', fn ($query) => $query->whereRaw('LOWER(nombre) = ?', ['híbrida'])->where('activa', true))
            ->first();
        if (! $career) {
            throw new RuntimeException('Se requiere la carrera activa Comunicación con modalidad Híbrida activa.');
        }
        $admin = User::role('administrador')->where('cuenta_activa', true)->orderBy('id')->first();
        if (! $admin) {
            throw new RuntimeException('Se requiere una cuenta activa de Administrador para registrar la importación.');
        }

        $result = DB::transaction(function () use ($path, $career, $admin, $service): array {
            $preview = $service->preview(new UploadedFile($path, basename($path), 'text/csv', null, true), $career->id, $admin, false, [
                'facultad_id' => $career->facultad_id, 'carrera_id' => $career->id,
                'modalidad_id' => $career->modalidades()->whereRaw('LOWER(nombre) = ?', ['híbrida'])->where('activa', true)->firstOrFail()->id,
            ]);
            $issues = [];
            foreach ($preview->filas as $row) {
                $messages = [...($row['errores'] ?? []), ...($row['advertencias'] ?? [])];
                if ((int) ($row['datos']['carrera_id'] ?? 0) !== $career->id) {
                    $messages[] = 'La carrera debe ser Comunicación, modalidad Híbrida.';
                }
                if ($messages) {
                    $issues[] = 'Fila '.$row['fila'].': '.implode(' ', $messages);
                }
            }
            if ($issues) {
                throw new RuntimeException("No se importó ningún registro. Revise el CSV:\n".implode("\n", $issues));
            }

            $confirmed = $service->confirm($preview->id, $admin);
            $counts = $confirmed->resultado;
            if ($counts['errores'] !== 0 || count($preview->filas) !== $counts['creados'] + $counts['existentes']) {
                throw new RuntimeException('La importación no pudo completarse íntegramente. Se revirtieron sus cambios.');
            }

            return $counts;
        });

        $this->command?->info('Comunicación · Híbrida: '.$result['creados'].' estudiantes creados y '.$result['existentes'].' existentes.');
        $this->command?->info('Se conservaron ciclos y paralelos. No se crearon cuentas de acceso ni solicitudes.');
    }
}
