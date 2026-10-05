<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Tests\TestCase;

class DeploymentConfigurationTest extends TestCase
{
    public function test_does_not_overwrite_existing_backup_or_expose_credentials(): void
    {
        Process::fake();
        $this->artisan('deployment:export', ['--directory' => base_path()])
            ->expectsOutput('La carpeta ya existe. Usa otra para no sobrescribir respaldos.')
            ->assertFailed();
        Process::assertNothingRan();
    }

    public function test_exports_private_files_and_never_passes_password_as_command_argument(): void
    {
        $directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'ueb-export-test-'.Str::uuid();
        config(['database.default' => 'pgsql', 'database.connections.pgsql.password' => 'private-password-for-test']);
        Process::fake(function ($process) use ($directory) {
            if ($process->command[0] === 'pg_dump') {
                $this->assertNotContains('private-password-for-test', $process->command);
                file_put_contents($directory.DIRECTORY_SEPARATOR.'database.dump', 'dump-simulado');
            } else {
                file_put_contents($directory.DIRECTORY_SEPARATOR.'documents.tar', 'tar-simulado');
            }

            return Process::result();
        });
        try {
            $this->artisan('deployment:export', ['--directory' => $directory])->assertSuccessful();
            $this->assertSame(config('app.key').PHP_EOL, File::get($directory.DIRECTORY_SEPARATOR.'app-key.txt'));
            $manifest = json_decode(File::get($directory.DIRECTORY_SEPARATOR.'manifest.json'), true);
            $this->assertSame(hash('sha256', 'dump-simulado'), $manifest['files']['database.dump']);
            $this->assertSame(hash('sha256', 'tar-simulado'), $manifest['files']['documents.tar']);
            $this->assertStringNotContainsString('private-password-for-test', File::get($directory.DIRECTORY_SEPARATOR.'manifest.json'));
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function test_failed_dump_does_not_create_key_or_document_archive(): void
    {
        $directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'ueb-export-test-'.Str::uuid();
        config(['database.default' => 'pgsql']);
        Process::fake(['*' => Process::result(errorOutput: 'fallo de prueba', exitCode: 1)]);
        try {
            $this->artisan('deployment:export', ['--directory' => $directory])->assertFailed();
            $this->assertFileDoesNotExist($directory.DIRECTORY_SEPARATOR.'app-key.txt');
            $this->assertFileDoesNotExist($directory.DIRECTORY_SEPARATOR.'documents.tar');
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function test_trusted_proxy_generates_https_download_urls(): void
    {
        config(['trustedproxy.proxies' => ['10.0.0.10']]);
        $this->app['router']->get('/deployment-proxy-test', fn () => ['url' => url('/api/v1/student/solicitudes/1/informe/download')]);
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.10'])
            ->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'api.example.test'])
            ->get('/deployment-proxy-test')
            ->assertJsonPath('url', 'https://api.example.test/api/v1/student/solicitudes/1/informe/download');
    }
}
