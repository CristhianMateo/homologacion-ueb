<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Throwable;

#[Signature('deployment:export {--directory= : Carpeta nueva para el respaldo privado} {--pg-dump=pg_dump : Ruta del ejecutable pg_dump}')]
#[Description('Exportar PostgreSQL, documentos y clave de Laravel sin modificar la instalación original')]
class DeploymentExport extends Command
{
    public function handle(): int
    {
        $directory = $this->option('directory');
        if (! is_string($directory) || $directory === '') {
            $this->error('Indica una carpeta nueva con --directory. El respaldo contiene datos privados.');

            return self::FAILURE;
        }
        if (file_exists($directory)) {
            $this->error('La carpeta ya existe. Usa otra para no sobrescribir respaldos.');

            return self::FAILURE;
        }
        if (config('database.default') !== 'pgsql' || ! config('app.key')) {
            $this->error('Se necesita una conexión PostgreSQL y APP_KEY configurada.');

            return self::FAILURE;
        }

        $connection = config('database.connections.pgsql');
        try {
            File::makeDirectory($directory, 0700, true);
            $directory = realpath($directory);
            $dump = Process::env([
                'PGPASSWORD' => (string) $connection['password'],
                'PGSSLMODE' => (string) ($connection['sslmode'] ?? 'prefer'),
            ])->timeout(600)->run([
                $this->option('pg-dump'), '--format=custom', '--no-owner', '--no-acl', '--no-password',
                '--host', (string) $connection['host'], '--port', (string) $connection['port'],
                '--username', (string) $connection['username'], '--dbname', (string) $connection['database'],
                '--file', $directory.DIRECTORY_SEPARATOR.'database.dump',
            ]);
            if (! $dump->successful()) {
                $this->error('No se pudo exportar PostgreSQL. Comprueba la ruta y versión de pg_dump y la conexión. La carpeta incompleta se conserva para revisión.');

                return self::FAILURE;
            }

            $archive = Process::timeout(600)->run([
                'tar', '-cf', $directory.DIRECTORY_SEPARATOR.'documents.tar', '-C', storage_path(), 'app',
            ]);
            if (! $archive->successful()) {
                $this->error('No se pudo archivar storage/app. Comprueba que tar esté disponible. El respaldo incompleto se conserva.');

                return self::FAILURE;
            }

            File::put($directory.DIRECTORY_SEPARATOR.'app-key.txt', config('app.key').PHP_EOL);
            @chmod($directory.DIRECTORY_SEPARATOR.'app-key.txt', 0600);
            $manifest = [
                'exported_at_utc' => now('UTC')->toIso8601String(),
                'database' => $connection['database'],
                'files' => [
                    'database.dump' => hash_file('sha256', $directory.DIRECTORY_SEPARATOR.'database.dump'),
                    'documents.tar' => hash_file('sha256', $directory.DIRECTORY_SEPARATOR.'documents.tar'),
                ],
                'notice' => 'Respaldo privado. No subir a GitHub ni compartir la clave por chat. Detener escrituras antes de la exportación definitiva.',
            ];
            File::put($directory.DIRECTORY_SEPARATOR.'manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        } catch (Throwable) {
            $this->error('No se pudo completar el respaldo. Comprueba permisos y ejecutables. No se modificaron los datos originales.');

            return self::FAILURE;
        }

        $this->info('Respaldo privado creado en: '.$directory);
        $this->line('Archivos: database.dump, documents.tar, app-key.txt y manifest.json.');
        $this->warn('No lo publiques en GitHub. No generes otra APP_KEY en el servidor.');

        return self::SUCCESS;
    }
}
