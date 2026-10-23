<?php

namespace Database\Seeders;

use App\Models\Solicitud;
use App\Models\User;
use App\Services\StudentImportService;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use RuntimeException;

class StudentImportDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('La importación de demostración solo se permite en local/testing.');
        }
        $secretary = User::where('email', 'secretaria.demo@example.test')->role('secretaria')->firstOrFail();
        $career = $secretary->carrerasSecretaria()->where('activa', true)->firstOrFail();
        $admin = User::where('email', 'administrador.demo@example.test')->role('administrador')->where('cuenta_activa', true)->first() ?? User::role('administrador')->where('cuenta_activa', true)->firstOrFail();
        $path = base_path('../entregables/estudiantes-demo-secretaria.csv');
        if (! is_file($path)) {
            throw new RuntimeException('No se encontró el CSV de demostración.');
        }
        $users = User::count();
        $requests = Solicitud::count();
        $service = app(StudentImportService::class);
        $preview = $service->preview(new UploadedFile($path, 'estudiantes-demo-secretaria.csv', 'text/csv', null, true), $career->id, $admin);
        $this->command?->info('Carrera: '.$career->nombre.'. Importación #'.$preview->id);
        foreach ($preview->filas as $row) {
            $this->command?->info('Fila '.$row['fila'].': '.$row['estado'].'. '.implode(' | ', $row['errores']));
        }
        $result = $service->confirm($preview->id, $admin);
        $this->command?->info('Resultado: '.json_encode($result->resultado, JSON_UNESCAPED_UNICODE));
        if (User::count() !== $users || Solicitud::count() !== $requests) {
            throw new RuntimeException('La prueba detectó cambios inesperados en cuentas o solicitudes.');
        }
        $this->command?->info('Verificado: no se crearon cuentas ni solicitudes. La importación no envía correos.');
    }
}
