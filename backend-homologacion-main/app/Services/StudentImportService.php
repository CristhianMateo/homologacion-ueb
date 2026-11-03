<?php

namespace App\Services;

use App\Models\Carrera;
use App\Models\StudentImport;
use App\Models\StudentRegister;
use App\Models\User;
use App\Rules\IdentificationNumber;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StudentImportService
{
    public const HEADERS = ['tipo_identificacion', 'cedula', 'nombres', 'apellidos', 'email', 'numero_celular', 'carrera'];

    public const HEADERS_WITH_CYCLE = [...self::HEADERS, 'ciclo_academico'];

    public function registerManually(array $data, User $actor): StudentRegister
    {
        abort_unless($actor->hasRole(['administrador', 'coordinador']), 403);

        return DB::transaction(function () use ($data, $actor): StudentRegister {
            Carrera::whereKey($data['carrera_id'])->lockForUpdate()->firstOrFail();
            $result = $this->validateRow($data, $actor);
            if ($result['estado'] !== 'nuevo') {
                throw ValidationException::withMessages(['registro' => $result['estado'] === 'existente' ? 'El estudiante ya está registrado en el padrón. Puedes seleccionarlo para iniciar su trámite.' : implode(' ', $result['errores'])]);
            }
            $user = User::where('cedula', $data['cedula'])->first();

            return StudentRegister::create([...collect($data)->only(['tipo_identificacion', 'cedula', 'nombres', 'apellidos', 'email', 'numero_celular', 'carrera_id', 'ciclo_academico'])->all(), 'user_id' => $user?->id, 'importado_por_id' => $actor->id]);
        });
    }

    public function preview(UploadedFile $file, ?int $careerId, User $actor): StudentImport
    {
        abort_unless($actor->hasRole(['administrador', 'coordinador']), 403);
        $careers = Carrera::query()->with('facultad')->get();
        abort_unless(mb_check_encoding(file_get_contents($file->getRealPath()), 'UTF-8'), 422, 'Guarde el archivo como CSV UTF-8 e intente nuevamente.');
        $handle = fopen($file->getRealPath(), 'r');
        try {
            $first = fgets($handle);
            abort_unless($first !== false, 422, 'El archivo está vacío.');
            $first = preg_replace('/^\xEF\xBB\xBF/', '', $first);
            $delimiter = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
            $aliases = ['correo' => 'email', 'correo_electronico' => 'email', 'celular' => 'numero_celular', 'ciclo' => 'ciclo_academico', 'identificacion' => 'cedula', 'tipo_de_identificacion' => 'tipo_identificacion', 'numero_de_celular' => 'numero_celular', 'numero_de_identificacion' => 'cedula'];
            $header = array_map(function ($value) use ($aliases): string {
                $name = str_replace(' ', '_', Str::lower(Str::ascii(trim($value))));

                return $aliases[$name] ?? $name;
            }, str_getcsv($first, $delimiter, '"', ''));
            $legacy = ! in_array('carrera', $header, true) && $careerId !== null;
            $required = ['tipo_identificacion', 'cedula', 'nombres', 'apellidos', ...($legacy ? [] : ['carrera'])];
            abort_unless(count($header) === count(array_unique($header)) && array_diff($required, $header) === [] && array_diff($header, self::HEADERS_WITH_CYCLE) === [], 422, 'Revise las columnas del CSV. Se requieren tipo_identificacion, cedula, nombres, apellidos y carrera. Correo, celular y ciclo son opcionales; puede descargar la plantilla actual.');
            $rows = [];
            $seenIds = [];
            $seenEmails = [];
            $line = 1;
            while (($values = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
                $line++;
                if (count($values) === 1 && blank($values[0])) {
                    continue;
                }
                abort_if(count($rows) >= 1000, 422, 'El límite es de 1000 estudiantes por archivo.');
                if (count($values) > count($header)) {
                    $rows[] = ['fila' => $line, 'datos' => [], 'estado' => 'error', 'errores' => ['La fila tiene más columnas que el encabezado. Revise el separador y use comillas para textos con comas.']];

                    continue;
                }
                $data = array_combine($header, array_map(fn ($v) => trim((string) $v), array_pad($values, count($header), '')));
                $careerName = mb_strtolower(trim($data['carrera'] ?? ''));
                $matches = $careers->filter(fn (Carrera $career): bool => $legacy ? $career->id === $careerId : mb_strtolower(trim($career->nombre)) === $careerName);
                $data['carrera_id'] = $matches->count() === 1 ? $matches->first()->id : null;
                $data['cedula'] = strtoupper($data['cedula'] ?? '');
                $data['email'] = strtolower($data['email'] ?? '') ?: null;
                [$data, $warnings] = $this->normalizeOptionalFields($data, $matches->count() === 1 ? $matches->first() : null);
                $result = $this->validateRow($data, $actor);
                if ($result['estado'] !== 'error' && (isset($seenIds[$data['cedula']]) || ($data['email'] !== null && isset($seenEmails[$data['email']])))) {
                    $result = ['estado' => 'error', 'errores' => ['La identificación o el correo se repite dentro del archivo.']];
                }
                $seenIds[$data['cedula']] = true;
                if ($data['email'] !== null) {
                    $seenEmails[$data['email']] = true;
                }
                $rows[] = ['fila' => $line, 'datos' => $data, 'advertencias' => $warnings, ...$result];
            }
            abort_unless(count($rows) > 0, 422, 'No hay estudiantes en el archivo.');
        } finally {
            fclose($handle);
        }

        return StudentImport::create(['usuario_id' => $actor->id, 'filas' => $rows, 'expires_at' => now()->addHour()]);
    }

    private function normalizeOptionalFields(array $data, ?Carrera $career): array
    {
        $warnings = [];
        foreach (['email', 'numero_celular', 'ciclo_academico'] as $field) {
            $data[$field] = ($data[$field] ?? '') === '' ? null : $data[$field];
        }
        if ($data['email'] !== null && Validator::make(['email' => $data['email']], ['email' => 'email|max:255'])->fails()) {
            $warnings[] = 'Correo no válido: se importará sin correo y deberá completarse antes de crear la cuenta.';
            $data['email'] = null;
        }
        if ($data['numero_celular'] !== null) {
            $phone = preg_replace('/[\s()\-]+/', '', $data['numero_celular']);
            if (! preg_match('/\A[0-9]{10}\z/', $phone)) {
                $warnings[] = 'Celular no válido: se importará sin celular. Puede completarlo después.';
                $data['numero_celular'] = null;
            } else {
                $data['numero_celular'] = $phone;
            }
        }
        if ($data['ciclo_academico'] !== null) {
            $cycle = (string) $data['ciclo_academico'];
            if (! ctype_digit($cycle) || (int) $cycle < 1 || (int) $cycle > ($career?->numero_ciclos ?? 10)) {
                $warnings[] = 'Ciclo no válido: se importará sin ciclo y aparecerá en el grupo Sin ciclo asignado.';
                $data['ciclo_academico'] = null;
            } else {
                $data['ciclo_academico'] = (int) $cycle;
            }
        }

        return [$data, $warnings];
    }

    public function validateRow(array $data, ?User $actor = null): array
    {
        $data['email'] = ($data['email'] ?? '') ?: null;
        $career = isset($data['carrera_id']) && filter_var($data['carrera_id'], FILTER_VALIDATE_INT) !== false ? Carrera::find($data['carrera_id']) : null;
        $v = Validator::make($data, [
            'tipo_identificacion' => ['required', 'in:cedula,pasaporte'],
            'cedula' => ['required', 'string', new IdentificationNumber($data['tipo_identificacion'] ?? 'cedula')],
            'nombres' => ['required', 'string', 'max:120'], 'apellidos' => ['required', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:255'], 'numero_celular' => ['nullable', 'regex:/\A[0-9]{10}\z/'],
            'carrera_id' => ['required', 'integer', 'exists:carreras,id'],
            'ciclo_academico' => ['nullable', 'integer', 'between:1,'.($career?->numero_ciclos ?? 10)]], [
                'required' => 'Complete :attribute.', 'in' => ':attribute no corresponde a una opción permitida.',
                'email' => 'El correo no tiene un formato válido.', 'regex' => 'Revise el formato de :attribute.',
                'integer' => ':attribute debe ser un número entero.', 'between' => ':attribute está fuera del rango permitido.',
                'max' => ':attribute supera el tamaño permitido.', 'exists' => 'La carrera no existe o no coincide con el nombre del catálogo.',
            ], ['tipo_identificacion' => 'el tipo de identificación', 'cedula' => 'la identificación', 'nombres' => 'los nombres', 'apellidos' => 'los apellidos', 'carrera_id' => 'la carrera', 'numero_celular' => 'el celular', 'ciclo_academico' => 'el ciclo académico', 'email' => 'el correo']);
        if ($v->fails()) {
            return ['estado' => 'error', 'errores' => $v->errors()->all()];
        }
        if ($actor && ! $actor->hasRole('administrador') && ! $actor->carrerasCoordinadas()->where('carreras.id', $data['carrera_id'])->exists()) {
            return ['estado' => 'error', 'errores' => ['La carrera no está asignada al coordinador que realiza la importación.']];
        }
        $career = Carrera::with('facultad')->find($data['carrera_id']);
        if (! $career->activa || ($career->facultad && ! $career->facultad->activa)) {
            return ['estado' => 'error', 'errores' => ['La carrera o facultad está inactiva.']];
        }
        $existing = StudentRegister::where('cedula', $data['cedula'])->when($data['email'] !== null, fn ($q) => $q->orWhere('email', $data['email']))->first();
        if ($existing) {
            $same = collect(['cedula', 'tipo_identificacion', 'nombres', 'apellidos', 'carrera_id'])->every(fn ($key) => (string) $existing->$key === (string) $data[$key]);

            if (! $same || ($data['email'] !== null && $existing->email !== null && $data['email'] !== $existing->email)) {
                return ['estado' => 'error', 'errores' => ['Existe un registro con esa identificación o correo y datos diferentes. No se sobrescribirá.']];
            }
            if ($existing->email === null && $data['email'] !== null && User::where(fn ($q) => $q->where('email', $data['email'])->orWhere('cedula', $data['cedula']))->where(fn ($q) => $q->where('cedula', '!=', $data['cedula'])->orWhere('email', '!=', $data['email']))->exists()) {
                return ['estado' => 'error', 'errores' => ['El correo o la identificación pertenece a otra cuenta. Revise el padrón antes de completar el correo.']];
            }
            $incomingCycle = $data['ciclo_academico'] ?? null;
            if ($incomingCycle !== null && $existing->ciclo_academico !== null && (int) $existing->ciclo_academico !== (int) $incomingCycle) {
                return ['estado' => 'error', 'errores' => ['El ciclo del CSV difiere del ciclo registrado. Revise y actualice el ciclo desde el padrón antes de importar; no se sobrescribirá.']];
            }

            return ['estado' => 'existente', 'errores' => [], 'completar_ciclo' => $existing->ciclo_academico === null && $incomingCycle !== null, 'completar_email' => $existing->email === null && $data['email'] !== null];
        }
        $user = User::where('cedula', $data['cedula'])->when($data['email'] !== null, fn ($q) => $q->orWhere('email', $data['email']))->first();
        if ($user && (! $user->hasRole('estudiante') || $user->roles()->count() !== 1 || $user->cedula !== $data['cedula'] || ($data['email'] !== null && strtolower($user->email) !== $data['email']) || $user->tipo_identificacion !== $data['tipo_identificacion'] || ! $user->cuenta_activa || ($user->nombres_completos !== trim($data['nombres'].' '.$data['apellidos'])))) {
            return ['estado' => 'error', 'errores' => ['La identificación o correo pertenece a una cuenta con datos diferentes o no disponible. Revise la cuenta existente.']];
        }

        return ['estado' => 'nuevo', 'errores' => []];
    }

    public function confirm(int $id, User $actor, bool $acceptWarnings = false): StudentImport
    {
        abort_unless($actor->hasRole(['administrador', 'coordinador']), 403);

        return DB::transaction(function () use ($id, $actor, $acceptWarnings) {
            $batch = StudentImport::where('usuario_id', $actor->id)->lockForUpdate()->findOrFail($id);
            if ($batch->confirmado_at) {
                return $batch;
            }
            if (! $acceptWarnings && collect($batch->filas)->contains(fn ($row) => $row['estado'] !== 'error' && ! empty($row['advertencias']))) {
                throw ValidationException::withMessages(['aceptar_advertencias' => 'Revise y acepte las advertencias antes de importar datos opcionales pendientes.']);
            }
            abort_if($batch->expires_at->isPast(), 409, 'La vista previa caducó. Cargue nuevamente el archivo.');
            $counts = ['creados' => 0, 'existentes' => 0, 'errores' => 0, 'ciclos_completados' => 0, 'correos_completados' => 0];
            $rows = [];
            foreach ($batch->filas as $row) {
                if ($row['estado'] === 'error') {
                    $counts['errores']++;
                    $rows[] = $row;

                    continue;
                }
                $data = $row['datos'];
                $existing = StudentRegister::where('cedula', $data['cedula'])->when(($data['email'] ?? null) !== null, fn ($q) => $q->orWhere('email', $data['email']))->lockForUpdate()->first();
                $result = $this->validateRow($data, $actor);
                if ($result['estado'] === 'nuevo') {
                    $user = User::where('cedula', $data['cedula'])->first();
                    StudentRegister::create([...collect($data)->except('carrera')->all(), 'user_id' => $user?->id, 'importado_por_id' => $actor->id]);
                    $counts['creados']++;
                } elseif ($result['estado'] === 'existente') {
                    if ($result['completar_ciclo'] ?? false) {
                        $existing->update(['ciclo_academico' => (int) $data['ciclo_academico']]);
                        $counts['ciclos_completados']++;
                    }
                    if ($result['completar_email'] ?? false) {
                        $existing->update(['email' => $data['email']]);
                        $counts['correos_completados']++;
                    }
                    $counts['existentes']++;
                } else {
                    $counts['errores']++;
                }
                $rows[] = [...$row, ...$result];
            }
            $batch->update(['confirmado_at' => now(), 'filas' => $rows, 'resultado' => $counts]);

            return $batch->refresh();
        }, 3);
    }
}
