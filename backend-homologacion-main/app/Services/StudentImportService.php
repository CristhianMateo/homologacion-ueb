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

class StudentImportService
{
    public const HEADERS = ['tipo_identificacion', 'cedula', 'nombres', 'apellidos', 'email', 'numero_celular'];

    public function preview(UploadedFile $file, int $careerId, User $actor): StudentImport
    {
        $career = Carrera::query()->with('facultad')->findOrFail($careerId);
        abort_unless($career->activa && (! $career->facultad || $career->facultad->activa), 422, 'Seleccione una carrera activa.');
        abort_unless(mb_check_encoding(file_get_contents($file->getRealPath()), 'UTF-8'), 422, 'Guarde el archivo como CSV UTF-8 e intente nuevamente.');
        $handle = fopen($file->getRealPath(), 'r');
        try {
            $first = fgets($handle);
            abort_unless($first !== false, 422, 'El archivo está vacío.');
            $first = preg_replace('/^\xEF\xBB\xBF/', '', $first);
            $delimiter = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
            $header = array_map('trim', str_getcsv($first, $delimiter, '"', ''));
            abort_unless($header === self::HEADERS, 422, 'Use la plantilla CSV y conserve el orden de las columnas.');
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
                $data = count($values) === count($header) ? array_combine($header, array_map(fn ($v) => trim((string) $v), $values)) : [];
                $data['carrera_id'] = $careerId;
                $data['cedula'] = strtoupper($data['cedula'] ?? '');
                $data['email'] = strtolower($data['email'] ?? '');
                $data['numero_celular'] = ($data['numero_celular'] ?? '') ?: null;
                $result = $this->validateRow($data);
                if (isset($seenIds[$data['cedula']]) || isset($seenEmails[$data['email']])) {
                    $result = ['estado' => 'error', 'errores' => ['La identificación o el correo se repite dentro del archivo.']];
                }
                $seenIds[$data['cedula']] = true;
                $seenEmails[$data['email']] = true;
                $rows[] = ['fila' => $line, 'datos' => $data, ...$result];
            }
            abort_unless(count($rows) > 0, 422, 'No hay estudiantes en el archivo.');
        } finally {
            fclose($handle);
        }

        return StudentImport::create(['usuario_id' => $actor->id, 'filas' => $rows, 'expires_at' => now()->addHour()]);
    }

    public function validateRow(array $data): array
    {
        $v = Validator::make($data, [
            'tipo_identificacion' => ['required', 'in:cedula,pasaporte'],
            'cedula' => ['required', 'string', new IdentificationNumber($data['tipo_identificacion'] ?? 'cedula')],
            'nombres' => ['required', 'string', 'max:120'], 'apellidos' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'], 'numero_celular' => ['nullable', 'regex:/\A[0-9]{10}\z/'],
            'carrera_id' => ['required', 'integer', 'exists:carreras,id']]);
        if ($v->fails()) {
            return ['estado' => 'error', 'errores' => $v->errors()->all()];
        }
        $career = Carrera::with('facultad')->find($data['carrera_id']);
        if (! $career->activa || ($career->facultad && ! $career->facultad->activa)) {
            return ['estado' => 'error', 'errores' => ['La carrera o facultad está inactiva.']];
        }
        $existing = StudentRegister::where('cedula', $data['cedula'])->orWhere('email', $data['email'])->first();
        if ($existing) {
            $same = collect(['cedula', 'tipo_identificacion', 'email', 'nombres', 'apellidos', 'carrera_id'])->every(fn ($key) => (string) $existing->$key === (string) $data[$key]);

            return $same ? ['estado' => 'existente', 'errores' => []] : ['estado' => 'error', 'errores' => ['Existe un registro con esa identificación o correo y datos diferentes. No se sobrescribirá.']];
        }
        $user = User::where('cedula', $data['cedula'])->orWhere('email', $data['email'])->first();
        if ($user && (! $user->hasRole('estudiante') || $user->roles()->count() !== 1 || $user->cedula !== $data['cedula'] || strtolower($user->email) !== $data['email'] || $user->tipo_identificacion !== $data['tipo_identificacion'] || ! $user->cuenta_activa || ($user->nombres_completos !== trim($data['nombres'].' '.$data['apellidos'])))) {
            return ['estado' => 'error', 'errores' => ['La identificación o correo pertenece a una cuenta con datos diferentes o no disponible. Revise la cuenta existente.']];
        }

        return ['estado' => 'nuevo', 'errores' => []];
    }

    public function confirm(int $id, User $actor): StudentImport
    {
        return DB::transaction(function () use ($id, $actor) {
            $batch = StudentImport::where('usuario_id', $actor->id)->lockForUpdate()->findOrFail($id);
            if ($batch->confirmado_at) {
                return $batch;
            }
            abort_if($batch->expires_at->isPast(), 409, 'La vista previa caducó. Cargue nuevamente el archivo.');
            $counts = ['creados' => 0, 'existentes' => 0, 'errores' => 0];
            $rows = [];
            foreach ($batch->filas as $row) {
                if ($row['estado'] === 'error') {
                    $counts['errores']++;
                    $rows[] = $row;

                    continue;
                }
                $data = $row['datos'];
                $result = $this->validateRow($data);
                if ($result['estado'] === 'nuevo') {
                    $user = User::where('cedula', $data['cedula'])->first();
                    StudentRegister::create([...$data, 'user_id' => $user?->id, 'importado_por_id' => $actor->id]);
                    $counts['creados']++;
                } elseif ($result['estado'] === 'existente') {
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
