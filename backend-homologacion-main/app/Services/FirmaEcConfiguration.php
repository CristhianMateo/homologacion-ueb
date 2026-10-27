<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class FirmaEcConfiguration
{
    private const PATH = 'signatures/firmaec/configuration.enc';

    public function read(): array
    {
        $defaults = config('signatures.firmaec');
        if (! Storage::disk('local')->exists(self::PATH)) {
            return $defaults;
        }
        try {
            return [...$defaults, ...json_decode(Crypt::decryptString(Storage::disk('local')->get(self::PATH)), true, 32, JSON_THROW_ON_ERROR)];
        } catch (\Throwable) {
            abort(503, 'No se puede leer la configuración protegida de FirmaEC. Debe revisarla el Administrador.');
        }
    }

    public function fingerprint(): string
    {
        return hash('sha256', json_encode($this->read(), JSON_THROW_ON_ERROR));
    }

    public function status(): array
    {
        $data = $this->read();
        $runtime = is_file((string) config('signatures.python'));
        $missing = [];
        foreach (['service_url', 'system', 'api_key', 'callback_key'] as $key) {
            if (blank($data[$key] ?? null)) {
                $missing[] = $key;
            }
        }
        if (($data['mode'] ?? '') === 'descentralizada' && blank($data['api_url'] ?? null)) {
            $missing[] = 'api_url';
        }
        $callback = rtrim(config('app.url'), '/').route('firmaec.callback', [], false);
        $secure = $this->secureUrl($callback);
        $valid = $this->secureUrl($data['service_url'] ?? '') && (($data['mode'] ?? '') !== 'descentralizada' || $this->secureUrl($data['api_url'] ?? ''));
        $valid = $valid && in_array($data['mode'], ['centralizada', 'descentralizada'], true) && in_array($data['environment'], ['pruebas', 'produccion'], true) && preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_-]{0,79}$/D', $data['system']);
        foreach (['api_key', 'callback_key'] as $key) {
            $valid = $valid && is_string($data[$key]) && strlen($data[$key]) >= 16 && strlen($data[$key]) <= 512 && ! preg_match('/[\x00-\x20\x7f]/', $data[$key]);
        }
        $valid = $valid && ! hash_equals($data['api_key'], $data['callback_key']);
        $ready = count($missing) === 0 && $runtime && $secure && $valid;

        return [
            'enabled' => (bool) $data['enabled'], 'configured' => $ready,
            'available' => (bool) $data['enabled'] && $ready,
            'mode' => $data['mode'], 'environment' => $data['environment'],
            'service_url' => $data['service_url'], 'api_url' => $data['api_url'], 'system' => $data['system'],
            'api_key_configured' => filled($data['api_key']), 'callback_key_configured' => filled($data['callback_key']),
            'callback_url' => $callback, 'callback_https' => $secure, 'runtime_ready' => $runtime,
            'missing' => $missing,
            'reason' => ! $data['enabled'] ? 'FirmaEC todavía no está habilitado por el Administrador.' : (! $ready ? 'Completa los datos del servicio FirmaEC y configura una URL HTTPS pública del sistema para recibir el documento firmado.' : null),
            'updated_at' => $data['updated_at'] ?? null,
        ];
    }

    public function save(#[\SensitiveParameter] array $data, int $actor): array
    {
        $previous = $this->read();
        $data['api_key'] = filled($data['api_key'] ?? null) ? $data['api_key'] : $previous['api_key'];
        $data['callback_key'] = filled($data['callback_key'] ?? null) ? $data['callback_key'] : $previous['callback_key'];
        if ($data['enabled']) {
            $errors = [];
            foreach (['api_key', 'callback_key'] as $key) {
                if (strlen($data[$key]) < 16 || strlen($data[$key]) > 512 || preg_match('/[\x00-\x20\x7f]/', $data[$key])) {
                    $errors[$key] = 'Introduce una clave institucional de al menos 16 caracteres, sin espacios ni saltos de línea.';
                }
            }
            if (! $this->secureUrl($data['service_url'])) {
                $errors['service_url'] = 'Utiliza la URL HTTPS del servicio FirmaEC, sin credenciales, parámetros ni fragmentos.';
            }
            if ($data['mode'] === 'descentralizada' && ! $this->secureUrl($data['api_url'] ?? '')) {
                $errors['api_url'] = 'La modalidad descentralizada necesita la URL HTTPS del componente API de FirmaEC.';
            }
            if (hash_equals($data['api_key'], $data['callback_key'])) {
                $errors['callback_key'] = 'Utiliza una clave de retorno diferente de la clave de envío.';
            }
            if ($errors) {
                throw ValidationException::withMessages($errors);
            }
        }
        $disk = Storage::disk('local');
        $disk->makeDirectory('signatures/firmaec');
        $settings = [...$data, 'updated_by' => $actor, 'updated_at' => now()->toIso8601String()];
        File::replace($disk->path(self::PATH), Crypt::encryptString(json_encode($settings, JSON_THROW_ON_ERROR)), 0600);

        return $this->status();
    }

    private function secureUrl(string $url): bool
    {
        $parts = parse_url($url);

        return filter_var($url, FILTER_VALIDATE_URL) && ($parts['scheme'] ?? '') === 'https' && isset($parts['host']) && ! isset($parts['query']) && ! isset($parts['fragment']) && ! isset($parts['user']) && ! isset($parts['pass']);
    }
}
