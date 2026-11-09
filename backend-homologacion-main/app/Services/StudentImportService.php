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

    public const HEADERS_WITH_PARALLEL = [...self::HEADERS_WITH_CYCLE, 'paralelo'];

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

            return StudentRegister::create([...collect($data)->only(['tipo_identificacion', 'cedula', 'nombres', 'apellidos', 'email', 'numero_celular', 'carrera_id', 'ciclo_academico', 'paralelo'])->all(), 'user_id' => $user?->id, 'importado_por_id' => $actor->id]);
        });
    }

    public function preview(UploadedFile $file, ?int $careerId, User $actor, bool $parallelOnly = false, ?array $destination = null): StudentImport
    {
        abort_unless($actor->hasRole(['administrador', 'coordinador']), 403);
        if ($destination !== null) {
            abort_unless($actor->hasRole('administrador'), 403);
            $destination = $this->resolveDestination($destination);
            $careerId = $destination['carrera_id'];
        }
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
            if ($parallelOnly) {
                abort_unless(count($header) === count(array_unique($header)) && array_diff(['cedula', 'paralelo'], $header) === [], 422, 'El archivo debe incluir las columnas identificacion o cedula y paralelo, sin encabezados repetidos.');
                $rows = $this->previewParallels($handle, $header, $delimiter, $actor);

                return StudentImport::create(['usuario_id' => $actor->id, 'filas' => $rows, 'expires_at' => now()->addHour()]);
            }
            $legacy = $careerId !== null;
            $required = ['tipo_identificacion', 'cedula', 'nombres', 'apellidos', ...($legacy ? [] : ['carrera'])];
            abort_unless(count($header) === count(array_unique($header)) && array_diff($required, $header) === [] && array_diff($header, self::HEADERS_WITH_PARALLEL) === [], 422, 'Revise las columnas del CSV. Se requieren tipo_identificacion, cedula, nombres, apellidos y carrera. Correo, celular, ciclo y paralelo son opcionales; puede descargar la plantilla actual.');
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
                if ($destination !== null && blank($data['carrera'] ?? null)) {
                    $data['carrera'] = $destination['carrera'];
                }
                $careerName = mb_strtolower(trim($data['carrera'] ?? ''));
                $matches = $careers->filter(fn (Carrera $career): bool => $legacy ? $career->id === $careerId : mb_strtolower(trim($career->nombre)) === $careerName);
                $careerMismatch = $legacy && $careerName !== '' && $matches->count() === 1 && $careerName !== mb_strtolower(trim($matches->first()->nombre));
                if ($legacy && $matches->count() === 1 && ! $careerMismatch) {
                    $data['carrera'] = $matches->first()->nombre;
                }
                $data['carrera_id'] = $matches->count() === 1 ? $matches->first()->id : null;
                if ($destination !== null) {
                    $data['modalidad_id'] = $destination['modalidad_id'];
                }
                $data['cedula'] = strtoupper($data['cedula'] ?? '');
                $data['email'] = strtolower($data['email'] ?? '') ?: null;
                $data['paralelo'] = strtoupper(trim($data['paralelo'] ?? ''));
                $data['paralelo'] = $data['paralelo'] === '' ? null : $data['paralelo'];
                [$data, $warnings] = $this->normalizeOptionalFields($data, $matches->count() === 1 ? $matches->first() : null);
                $result = $careerMismatch
                    ? ['estado' => 'error', 'errores' => ['La carrera de la fila no coincide con la carrera seleccionada.']]
                    : $this->validateRow($data, $actor, true);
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

        return StudentImport::create(['usuario_id' => $actor->id, 'filas' => $rows, 'destino' => $destination, 'expires_at' => now()->addHour()]);
    }

    /** @param array{facultad_id: int|string, carrera_id: int|string, modalidad_id: int|string} $destination */
    private function resolveDestination(array $destination): array
    {
        $career = Carrera::with(['facultad', 'modalidades'])->find($destination['carrera_id']);
        if (! $career || ! $career->activa || ! $career->facultad?->activa || $career->facultad_id !== (int) $destination['facultad_id']) {
            throw ValidationException::withMessages(['carrera_id' => 'Seleccione una carrera activa de la facultad elegida.']);
        }
        $modality = $career->modalidades->firstWhere('id', (int) $destination['modalidad_id']);
        if (! $modality || ! $modality->activa) {
            throw ValidationException::withMessages(['modalidad_id' => 'La modalidad debe estar activa y pertenecer a la carrera seleccionada.']);
        }

        return ['facultad_id' => (int) $career->facultad_id, 'facultad' => $career->facultad->nombre,
            'carrera_id' => (int) $career->id, 'carrera' => $career->nombre,
            'modalidad_id' => (int) $modality->id, 'modalidad' => $modality->nombre];
    }

    private function previewParallels($handle, array $header, string $delimiter, User $actor): array
    {
        $rows = [];
        $seen = [];
        $line = 1;
        while (($values = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
            $line++;
            if (count($values) === 1 && blank($values[0])) {
                continue;
            }
            abort_if(count($rows) >= 1000, 422, 'El límite es de 1000 estudiantes por archivo.');
            if (count($values) > count($header)) {
                $rows[] = ['fila' => $line, 'solo_paralelo' => true, 'datos' => [], 'estado' => 'error', 'errores' => ['La fila tiene más columnas que el encabezado.']];

                continue;
            }
            $data = array_combine($header, array_map(fn ($value) => trim((string) $value), array_pad($values, count($header), '')));
            $identification = strtoupper($data['cedula']);
            $parallel = strtoupper($data['paralelo']);
            $record = StudentRegister::query()->with('carrera:id,nombre')
                ->when(! $actor->hasRole('administrador'), fn ($query) => $query->whereIn('carrera_id', $actor->carrerasCoordinadas()->select('carreras.id')))
                ->where('cedula', $identification)->first();
            $error = match (true) {
                $identification === '' => 'Falta la identificación.',
                isset($seen[$identification]) => 'La identificación se repite en el archivo.',
                ! $record => 'No se encontró un estudiante autorizado con esa identificación.',
                $parallel !== '' && ! preg_match('/\A[A-Z0-9]{1,10}\z/', $parallel) => 'El paralelo debe tener hasta 10 letras o números.',
                default => null,
            };
            $seen[$identification] = true;
            $rows[] = [
                'fila' => $line, 'solo_paralelo' => true, 'registro_id' => $record?->id,
                'datos' => ['cedula' => $identification, 'nombres' => $record?->nombres, 'apellidos' => $record?->apellidos, 'carrera' => $record?->carrera?->nombre, 'email' => $record?->email, 'ciclo_academico' => $record?->ciclo_academico, 'paralelo' => $parallel === '' ? null : $parallel],
                'estado' => $error ? 'error' : 'existente', 'errores' => $error ? [$error] : [],
                'paralelo_actual' => $record?->paralelo, 'actualizar_paralelo' => ! $error && $parallel !== '' && $parallel !== $record->paralelo,
            ];
        }
        abort_unless(count($rows) > 0, 422, 'No hay estudiantes en el archivo.');

        return $rows;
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

    public function validateRow(array $data, ?User $actor = null, bool $allowUpdates = false): array
    {
        $data['email'] = ($data['email'] ?? '') ?: null;
        $career = isset($data['carrera_id']) && filter_var($data['carrera_id'], FILTER_VALIDATE_INT) !== false ? Carrera::find($data['carrera_id']) : null;
        $v = Validator::make($data, [
            'tipo_identificacion' => ['required', 'in:cedula,pasaporte'],
            'cedula' => ['required', 'string', new IdentificationNumber($data['tipo_identificacion'] ?? 'cedula')],
            'nombres' => ['required', 'string', 'max:120'], 'apellidos' => ['required', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:255'], 'numero_celular' => ['nullable', 'regex:/\A[0-9]{10}\z/'],
            'carrera_id' => ['required', 'integer', 'exists:carreras,id'],
            'modalidad_id' => ['nullable', 'integer', 'exists:modalidades,id'],
            'ciclo_academico' => ['nullable', 'integer', 'between:1,'.($career?->numero_ciclos ?? 10)],
            'paralelo' => ['nullable', 'string', 'regex:/\A[A-Z0-9]{1,10}\z/']], [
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
        $existing = StudentRegister::where('cedula', $data['cedula'])->first();
        if ($existing && isset($data['modalidad_id']) && $existing->modalidad_id !== null && (int) $existing->modalidad_id !== (int) $data['modalidad_id']) {
            return ['estado' => 'error', 'errores' => ['El estudiante ya está registrado en otra modalidad. No se cambió su destino.']];
        }
        if ($allowUpdates && $existing) {
            if ($existing->tipo_identificacion !== $data['tipo_identificacion'] || (int) $existing->carrera_id !== (int) $data['carrera_id']) {
                return ['estado' => 'error', 'errores' => ['El tipo de identificación o la carrera no coincide con el padrón. Revise la fila antes de importar.']];
            }
            $account = $existing->user_id ? User::find($existing->user_id) : User::where('cedula', $existing->cedula)->first();
            if ($account && ($account->cedula !== $existing->cedula || $account->tipo_identificacion !== $existing->tipo_identificacion || ! $account->hasRole('estudiante') || $account->roles()->count() !== 1)) {
                return ['estado' => 'error', 'errores' => ['La cuenta vinculada no coincide con el estudiante. Solicite revisión al administrador.']];
            }
            if ($data['email'] !== null && (StudentRegister::whereRaw('LOWER(email) = ?', [$data['email']])->whereKeyNot($existing->id)->exists() || User::whereRaw('LOWER(email) = ?', [$data['email']])->when($account, fn ($query) => $query->whereKeyNot($account->id))->exists())) {
                return ['estado' => 'error', 'errores' => ['El correo ya pertenece a otro estudiante o cuenta.']];
            }
            $changes = [];
            foreach (['nombres', 'apellidos', 'email', 'numero_celular', 'ciclo_academico', 'paralelo', 'modalidad_id'] as $field) {
                $value = $data[$field] ?? null;
                if ($value !== null && (string) $value !== (string) ($existing->$field ?? '')) {
                    $changes[$field] = ['antes' => $existing->$field, 'despues' => $value];
                }
            }

            $accountFields = array_intersect(array_keys($changes), ['nombres', 'apellidos', 'email', 'numero_celular']);
            if (in_array('nombres', $accountFields, true) || in_array('apellidos', $accountFields, true)) {
                $accountFields = array_unique([...$accountFields, 'nombres', 'apellidos', 'nombres_completos']);
            }

            return ['estado' => 'existente', 'errores' => [], 'registro_id' => $existing->id, 'cambios' => $changes,
                'cuenta_actual' => $account ? ['id' => $account->id, 'datos' => $account->only($accountFields)] : null,
                'completar_ciclo' => isset($changes['ciclo_academico']) && $existing->ciclo_academico === null,
                'completar_email' => isset($changes['email']) && $existing->email === null,
                'actualizar_paralelo' => isset($changes['paralelo']), 'paralelo_actual' => $existing->paralelo];
        }
        $existing ??= StudentRegister::when($data['email'] !== null, fn ($q) => $q->where('email', $data['email']), fn ($q) => $q->whereRaw('1 = 0'))->first();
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

            $incomingParallel = $data['paralelo'] ?? null;

            return ['estado' => 'existente', 'errores' => [], 'completar_ciclo' => $existing->ciclo_academico === null && $incomingCycle !== null, 'completar_email' => $existing->email === null && $data['email'] !== null, 'actualizar_paralelo' => $incomingParallel !== null && $incomingParallel !== $existing->paralelo, 'paralelo_actual' => $existing->paralelo];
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
            abort_if($batch->expires_at->isPast(), 409, 'La vista previa caducó. Cargue nuevamente el archivo.');
            if ($batch->destino !== null) {
                abort_unless($actor->hasRole('administrador'), 403);
                $this->resolveDestination($batch->destino);
            }
            if (! $acceptWarnings && collect($batch->filas)->contains(fn ($row) => $row['estado'] !== 'error' && ! empty($row['advertencias']))) {
                throw ValidationException::withMessages(['aceptar_advertencias' => 'Revise y acepte las advertencias antes de importar datos opcionales pendientes.']);
            }
            $counts = ['creados' => 0, 'existentes' => 0, 'errores' => 0, 'ciclos_completados' => 0, 'correos_completados' => 0, 'paralelos_actualizados' => 0];
            $rows = [];
            foreach ($batch->filas as $row) {
                if ($row['estado'] === 'error') {
                    $counts['errores']++;
                    $rows[] = $row;

                    continue;
                }
                $data = $row['datos'];
                if ($row['solo_paralelo'] ?? false) {
                    $existing = StudentRegister::query()
                        ->when(! $actor->hasRole('administrador'), fn ($query) => $query->whereIn('carrera_id', $actor->carrerasCoordinadas()->select('carreras.id')))
                        ->whereKey($row['registro_id'])->where('cedula', $data['cedula'])->lockForUpdate()->first();
                    if (! $existing || ($existing->paralelo !== $row['paralelo_actual'] && $existing->paralelo !== $data['paralelo'])) {
                        $counts['errores']++;
                        $rows[] = [...$row, 'estado' => 'error', 'errores' => ['El registro o su paralelo cambió desde la vista previa. Cargue nuevamente el archivo.']];

                        continue;
                    }
                    if (($row['actualizar_paralelo'] ?? false) && $existing->paralelo !== $data['paralelo']) {
                        $existing->update(['paralelo' => $data['paralelo']]);
                        $counts['paralelos_actualizados']++;
                    }
                    $counts['existentes']++;
                    $rows[] = $row;

                    continue;
                }
                $existing = StudentRegister::where('cedula', $data['cedula'])->lockForUpdate()->first();
                if ($existing) {
                    $existing->user_id ? User::whereKey($existing->user_id)->lockForUpdate()->first() : User::where('cedula', $existing->cedula)->lockForUpdate()->first();
                }
                $result = $this->validateRow($data, $actor, true);
                if (($row['estado'] === 'existente' || $result['estado'] === 'existente') && (($row['registro_id'] ?? null) !== ($result['registro_id'] ?? null) || ($row['cambios'] ?? []) != ($result['cambios'] ?? []) || ($row['cuenta_actual'] ?? null) != ($result['cuenta_actual'] ?? null))) {
                    $result = ['estado' => 'error', 'errores' => ['Los datos cambiaron desde la vista previa. Cargue nuevamente el archivo para revisarlos.']];
                }
                if (($result['actualizar_paralelo'] ?? false) && (! ($row['actualizar_paralelo'] ?? false) || ($row['paralelo_actual'] ?? null) !== $existing?->paralelo)) {
                    $result = ['estado' => 'error', 'errores' => ['El paralelo cambió desde la vista previa. Cargue nuevamente el archivo para revisar el cambio.']];
                }
                if ($result['estado'] === 'nuevo') {
                    $user = User::where('cedula', $data['cedula'])->first();
                    StudentRegister::create([...collect($data)->except('carrera')->all(), 'paralelo' => $data['paralelo'] ?? 'A', 'user_id' => $user?->id, 'importado_por_id' => $actor->id]);
                    $counts['creados']++;
                } elseif ($result['estado'] === 'existente') {
                    $changes = $result['cambios'];
                    $updates = collect($changes)->map(fn ($change) => $change['despues'])->all();
                    if ($updates) {
                        $account = $existing->user_id ? User::whereKey($existing->user_id)->lockForUpdate()->first() : User::where('cedula', $existing->cedula)->lockForUpdate()->first();
                        $existing->update($updates);
                        if ($account) {
                            $accountUpdates = collect($updates)->only(['nombres', 'apellidos', 'email', 'numero_celular'])->all();
                            if (isset($updates['nombres']) || isset($updates['apellidos'])) {
                                $accountUpdates['nombres'] = $existing->nombres;
                                $accountUpdates['apellidos'] = $existing->apellidos;
                                $accountUpdates['nombres_completos'] = trim($existing->nombres.' '.$existing->apellidos);
                            }
                            if (isset($updates['email'])) {
                                $accountUpdates['email_verified_at'] = null;
                            }
                            if ($accountUpdates) {
                                $account->forceFill($accountUpdates)->save();
                            }
                        }
                    }
                    if ($result['actualizar_paralelo'] ?? false) {
                        $counts['paralelos_actualizados']++;
                    }
                    if ($result['completar_ciclo'] ?? false) {
                        $counts['ciclos_completados']++;
                    }
                    if ($result['completar_email'] ?? false) {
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
