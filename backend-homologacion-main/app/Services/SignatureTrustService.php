<?php

namespace App\Services;

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class SignatureTrustService
{
    public function paths(): ?array
    {
        $roots = (string) config('signatures.trust_roots');
        $crls = (string) config('signatures.crls');
        if ($roots !== '' || $crls !== '') {
            return is_file($roots) && is_readable($roots) && is_file($crls) && is_readable($crls) ? compact('roots', 'crls') : null;
        }
        $manifest = $this->manifest();
        if (! $manifest || Carbon::parse($manifest['valid_until'])->isPast()) {
            return null;
        }
        $disk = Storage::disk('local');
        foreach (['roots', 'crls'] as $key) {
            $path = 'signatures/trust/'.$manifest['version'].'/'.$key.'.pem';
            if (! $disk->exists($path) || ! hash_equals($manifest['hashes'][$key], hash('sha256', $disk->get($path)))) {
                return null;
            }
            $paths[$key] = $disk->path($path);
        }

        return $paths;
    }

    public function manifest(): ?array
    {
        $raw = Storage::disk('local')->get('signatures/trust/active.json');
        $data = $raw ? json_decode($raw, true) : null;
        if (! is_array($data) || ! Str::isUuid($data['version'] ?? '') || ! isset($data['valid_until'], $data['hashes']['roots'], $data['hashes']['crls'])) {
            return null;
        }

        try {
            Carbon::parse($data['valid_until']);
        } catch (\Throwable) {
            return null;
        }

        return $data;
    }

    public function status(): array
    {
        $enabled = (bool) config('signatures.enabled');
        $runtime = is_file((string) config('signatures.python'));
        $configured = $this->paths() !== null;

        return ['available' => $enabled && $runtime && $configured, 'enabled' => $enabled, 'runtime_ready' => $runtime, 'configured' => $configured, 'reason' => ! $enabled ? 'La firma está deshabilitada en el servidor.' : (! $runtime ? 'El motor de firma no está instalado.' : (! $configured ? 'Falta actualizar la confianza y las revocaciones de Security Data desde Administración → Firma electrónica.' : null)), 'configuration' => $this->manifest()];
    }

    public function ensureCurrent(): void
    {
        if (! config('signatures.enabled') || config('signatures.trust_roots') || config('signatures.crls')) {
            return;
        }
        $manifest = $this->manifest();
        if ($manifest && ($manifest['provider'] ?? '') !== 'Security Data CA-2') {
            return;
        }
        if (! $manifest || Carbon::parse($manifest['valid_until'])->lessThan(now()->addHour())) {
            try {
                $this->refresh();
            } catch (\Throwable $exception) {
                if ($this->paths() === null) {
                    throw $exception;
                }
            }
        }
    }

    public function refresh(?int $actorId = null): array
    {
        return $this->install(null, null, $actorId, 'Security Data CA-2: repositorios públicos oficiales');
    }

    public function install(?UploadedFile $roots, ?UploadedFile $crls, ?int $actorId, string $reference): array
    {
        $disk = Storage::disk('local');
        $version = (string) Str::uuid();
        $directory = 'signatures/trust/'.$version;
        $disk->makeDirectory($directory);
        try {
            $rootPath = $directory.'/roots.pem';
            $crlPath = $directory.'/crls.pem';
            if ($roots && $crls) {
                abort_unless($disk->put($rootPath, file_get_contents($roots->getRealPath())) && $disk->put($crlPath, file_get_contents($crls->getRealPath())), 500, 'No se pudo guardar la configuración.');
                $inspection = $this->worker(['action' => 'inspect_trust', 'roots' => $disk->path($rootPath), 'crls' => $disk->path($crlPath)]);
            } else {
                abort_unless($disk->put($rootPath, file_get_contents(resource_path('signing/trust/securitydata-ca2.pem'))), 500);
                $inspection = $this->worker(['action' => 'refresh_securitydata', 'output' => $disk->path($crlPath)]);
            }
            $manifest = [...$inspection, 'version' => $version, 'provider' => $roots ? 'Configuración administrativa' : 'Security Data CA-2', 'updated_by' => $actorId, 'updated_at' => now()->toIso8601String(), 'reference' => $reference, 'hashes' => ['roots' => hash('sha256', $disk->get($rootPath)), 'crls' => hash('sha256', $disk->get($crlPath))]];
            $json = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            abort_unless($disk->put($directory.'/manifest.json', $json), 500);
            File::replace($disk->path('signatures/trust/active.json'), $json);

            return $manifest;
        } catch (\Throwable $exception) {
            $disk->delete([$directory.'/roots.pem', $directory.'/crls.pem', $directory.'/manifest.json']);
            throw $exception;
        }
    }

    public function worker(#[\SensitiveParameter] array $payload): array
    {
        abort_unless(is_file((string) config('signatures.python')), 503, 'El motor de firma no está instalado.');
        $result = Process::env(config('signatures.process_environment', []))->timeout((int) config('signatures.timeout'))->input(json_encode($payload, JSON_THROW_ON_ERROR))->run([config('signatures.python'), resource_path('signing/pdf_signing.py')]);
        $data = json_decode($result->output(), true);
        if (($data['error_code'] ?? '') === 'TRUST_INTERMEDIATE_REVOCATION_MISSING') {
            throw new HttpResponseException(response()->json(['success' => false, 'code' => 'TRUST_INTERMEDIATE_REVOCATION_MISSING', 'message' => 'Falta una CRL o ARL vigente emitida por la CA raíz para comprobar la revocación de la CA intermedia. Solicita ese archivo o su enlace oficial a la entidad emisora. Se conserva la configuración anterior.'], 422));
        }
        abort_unless($result->successful() && ($data['ok'] ?? false), 422, 'No se pudo validar la configuración o consultar las revocaciones. Revisa la cadena de autoridades, su vigencia y la conexión con Security Data.');

        return $data['evidence'];
    }
}
