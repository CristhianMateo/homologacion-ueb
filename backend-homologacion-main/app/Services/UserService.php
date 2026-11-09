<?php

namespace App\Services;

use App\Models\Carrera;
use App\Models\DecanatoExpediente;
use App\Models\Facultad;
use App\Models\Role;
use App\Models\Solicitud;
use App\Models\User;
use App\Notifications\AccountActivationNotification;
use App\Rules\IdentificationNumber;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class UserService
{
    public function delete(User $user, User $administrator): void
    {
        abort_if($administrator->is($user), 409, 'No puede eliminar su propia cuenta.');

        try {
            DB::transaction(function () use ($user): void {
                $user = User::query()->lockForUpdate()->findOrFail($user->id);
                $hasHistory = $user->hasAcademicHistory();
                abort_if($hasHistory, 409, 'El usuario tiene registros académicos o historial. Desactive su cuenta para conservarlos.');

                $user->coordinaciones()->delete();
                $user->carrerasSecretaria()->detach();
                $user->facultadesDecano()->detach();
                $user->tokens()->delete();
                $user->notifications()->delete();
                Password::deleteToken($user);
                DB::table('sessions')->where('user_id', $user->id)->delete();
                $user->delete();
            });
        } catch (QueryException $exception) {
            if (in_array($exception->getCode(), ['23503', '23001'], true)) {
                abort(409, 'El usuario tiene registros relacionados. Desactive su cuenta para conservar su historial.');
            }

            throw $exception;
        }
    }

    /** @param array<string, mixed> $data */
    public function create(array $data, User $creator, bool $notify = true): User
    {
        // La identificación nunca se utiliza como secreto de acceso.
        Validator::make($data, [
            'tipo_identificacion' => ['sometimes', 'in:cedula,pasaporte'],
            'cedula' => ['required', 'string', new IdentificationNumber($data['tipo_identificacion'] ?? 'cedula')],
        ])->validate();
        $temporaryPassword = Str::random(64);
        $user = DB::transaction(function () use ($data, $creator, $temporaryPassword): User {
            $role = Role::query()->findOrFail($data['rol_id']);
            $attributes = Arr::except($data, ['rol_id', 'password', 'carrera_ids', 'facultad_ids']);
            $attributes['password'] = Hash::make($temporaryPassword);
            $attributes['creador_id'] = $creator->getKey();
            $attributes['cuenta_activa'] = true;

            $user = User::query()->create($attributes);
            $user->assignRole($role);
            $user->forceFill(['must_change_password' => true, 'password_changed_at' => null, 'temporary_password_expires_at' => null])->save();
            if (array_key_exists('carrera_ids', $data)) {
                $this->assignCoordinatorCareers($user, $data['carrera_ids']);
            }

            if (array_key_exists('facultad_ids', $data)) {
                $this->assignDeanFaculties($user, $data['facultad_ids']);
            }

            return $user->load(['roles', 'creador', 'carrerasCoordinadas', 'carrerasSecretaria', 'facultadesDecano']);
        });
        $user->credentialsEmailSent = false;
        if ($notify) {
            DB::afterCommit(function () use ($user): void {
                $user->credentialsEmailSent = $this->sendCredentials($user);
            });
        }

        return $user;
    }

    public function resendCredentials(User $user, User $creator): bool
    {
        abort_unless($user->creador_id === $creator->id || ($creator->hasRole('administrador') && $user->id !== $creator->id && $user->password_changed_at === null && ($user->must_change_password || $user->password_temporal)), 403, 'Solo quien creó la cuenta o un administrador con una cuenta pendiente puede reenviar sus credenciales.');
        $temporaryPassword = Str::password(20).'a1';
        $firstAccess = DB::transaction(function () use ($user, $temporaryPassword): bool {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            abort_unless($user->cuenta_activa, 409, 'Active la cuenta antes de reenviar sus credenciales.');
            $firstAccess = $user->must_change_password && $user->password_changed_at === null;
            $user->forceFill(['password' => Hash::make($temporaryPassword), 'password_temporal' => true, 'temporary_password_expires_at' => now()->addHours(config('auth.temporary_password_hours')), 'remember_token' => Str::random(60)])->save();
            $user->tokens()->delete();
            Password::deleteToken($user);
            app(AccountActivationTokens::class)->delete($user);
            DB::table('sessions')->where('user_id', $user->id)->delete();

            return $firstAccess;
        });

        return $this->sendCredentials($user->refresh(), firstAccess: $firstAccess);
    }

    public function sendCredentials(User $user, ?string $password = null, ?bool $firstAccess = null): bool
    {
        $transport = config('mail.mailers.'.config('mail.default').'.transport');
        if (! in_array($transport, ['smtp', 'array', 'sendmail', 'ses', 'postmark', 'resend', 'mailgun', 'mailtrap-sdk'], true)) {
            return false;
        }
        $firstAccess ??= $user->must_change_password && $user->password_changed_at === null;
        try {
            $token = $firstAccess ? app(AccountActivationTokens::class)->create($user) : Password::createToken($user);
            $user->notify(new AccountActivationNotification($token, $firstAccess));

            return true;
        } catch (Throwable $exception) {
            if ($firstAccess) {
                app(AccountActivationTokens::class)->delete($user);
            } else {
                Password::deleteToken($user);
            }
            Log::warning('No se pudo enviar el correo de credenciales.', ['user_id' => $user->id, 'exception_type' => $exception::class]);

            return false;
        }
    }

    /** @param array<string, mixed> $data */
    public function update(User $user, array $data): User
    {
        return DB::transaction(function () use ($user, $data): User {
            $roleId = Arr::pull($data, 'rol_id');
            $careerIds = Arr::pull($data, 'carrera_ids');
            $facultyIds = Arr::pull($data, 'facultad_ids');

            unset($data['password']);

            $user->update($data);

            if ($roleId !== null && ! $user->hasRole((int) $roleId)) {
                abort_if($user->coordinaciones()->exists() || $user->carrerasSecretaria()->exists() || $user->facultadesDecano()->exists(), 409, 'Retire las asignaciones antes de cambiar el rol.');
            }
            if ($roleId !== null) {
                $user->syncRoles([Role::query()->findOrFail($roleId)]);
            }
            if ($careerIds !== null) {
                abort_unless($this->assignCoordinatorCareers($user, $careerIds), 409, 'No puede retirar carreras con estudiantes asignados. Reasigne los estudiantes primero.');
            }

            if ($facultyIds !== null) {
                $this->assignDeanFaculties($user, $facultyIds);
            }

            return $user->load(['roles', 'creador', 'carrerasCoordinadas', 'carrerasSecretaria', 'facultadesDecano']);
        });
    }

    /** @param list<int> $ids */
    public function assignDeanFaculties(User $user, array $ids): void
    {
        abort_unless($user->hasRole('decano'), 422, 'Solo puede asignar facultades al Decano.');
        $removed = array_diff($user->facultadesDecano()->pluck('facultades.id')->all(), $ids);
        abort_if(DecanatoExpediente::where('decano_id', $user->id)->whereIn('facultad_id', $removed)->whereNull('remision_final_at')->exists(), 409, 'No retire facultades con expedientes pendientes asignados al Decano.');
        if (Facultad::whereIn('id', $ids)->where('activa', true)->count() !== count($ids)) {
            throw ValidationException::withMessages(['facultad_ids' => 'Seleccione facultades activas y sin repetir.']);
        }
        $user->facultadesDecano()->sync($ids);
    }

    /**
     * Guarda las carreras sin retirar coordinaciones con estudiantes ni agregar oferta inactiva.
     *
     * @param  array<int, int|string>  $careerIds
     */
    public function assignCoordinatorCareers(User $coordinator, array $careerIds): bool
    {
        if ($coordinator->hasRole('secretaria')) {
            $removed = array_diff($coordinator->carrerasSecretaria()->pluck('carreras.id')->all(), $careerIds);
            abort_if(Solicitud::where('secretaria_id', $coordinator->id)->whereIn('carrera_id', $removed)->whereHas('ultimoHistorialEstado.estadoSolicitud', fn ($q) => $q->whereNotIn('nombre', ['cerrado', 'listo', 'terminado', 'rechazado']))->exists(), 409, 'No retire carreras con expedientes administrativos activos. Complete su gestión antes de cambiar las asignaciones.');

            $available = Carrera::query()->whereIn('id', $careerIds)->where('activa', true)->where(fn ($q) => $q->whereNull('facultad_id')->orWhereHas('facultad', fn ($f) => $f->where('activa', true)))->count();
            if ($available !== count($careerIds)) {
                throw ValidationException::withMessages(['carrera_ids' => 'Seleccione carreras activas de facultades activas.']);
            }
            $coordinator->carrerasSecretaria()->sync($careerIds);

            return true;
        }
        if (! $coordinator->hasRole('coordinador')) {
            throw ValidationException::withMessages(['carrera_ids' => 'Solo los coordinadores pueden tener carreras asignadas.']);
        }

        return DB::transaction(function () use ($coordinator, $careerIds): bool {
            $assignments = $coordinator->coordinaciones()->lockForUpdate()->get();
            $newCareerIds = array_diff($careerIds, $assignments->pluck('carrera_id')->all());
            $unavailable = Carrera::query()->whereIn('id', $newCareerIds)
                ->where(function ($query) {
                    $query->where('activa', false)->orWhereHas('facultad', fn ($faculty) => $faculty->where('activa', false));
                })->exists();
            if ($unavailable) {
                throw ValidationException::withMessages(['carrera_ids' => 'Solo puede asignar nuevas carreras activas de facultades activas.']);
            }
            foreach ($assignments as $assignment) {
                if (! in_array($assignment->carrera_id, $careerIds) && $assignment->estudiantes()->exists()) {
                    return false;
                }
            }
            $coordinator->carrerasCoordinadas()->sync($careerIds);

            return true;
        });
    }
}
