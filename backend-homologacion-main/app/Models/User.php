<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Notifications\ResetPasswordNotification;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;
use Throwable;

#[Fillable(['nombres', 'apellidos', 'nombres_completos', 'tipo_identificacion', 'cedula', 'email', 'password', 'password_temporal', 'numero_celular', 'cuenta_activa', 'creador_id', 'tiene_proceso_previo', 'detalle_proceso_previo'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    public ?bool $credentialsEmailSent = null;

    /** @return list<string> */
    public static function academicHistoryRelations(): array
    {
        return ['solicitudesComoEstudiante', 'solicitudesComoCoordinador', 'antecedentesAcademicos',
            'mallasCreadas', 'mallasDeOrigen', 'cambiosEstadoRealizados', 'verificacionesRealizadas',
            'resultadosEmitidos', 'resolucionesEmitidas', 'carrerasComoEstudiante', 'usuariosCreados'];
    }

    public function scopeWithAcademicHistory(Builder $query): Builder
    {
        return $query->withExists(self::academicHistoryRelations())->withExists([
            'coordinaciones as coordinaciones_con_estudiantes_exists' => fn (Builder $query) => $query->whereHas('estudiantes'),
        ]);
    }

    public function hasAcademicHistory(): bool
    {
        if (DB::table('decanato_expedientes')->where('secretaria_id', $this->id)->orWhere('decano_id', $this->id)->exists() || DB::table('expediente_documentos')->where('autor_id', $this->id)->orWhere('firmante_id', $this->id)->exists() || DB::table('movimientos_expediente')->where('usuario_id', $this->id)->exists() || DB::table('student_imports')->where('usuario_id', $this->id)->exists() || DB::table('student_registers')->where('user_id', $this->id)->orWhere('importado_por_id', $this->id)->exists()) {
            return true;
        }
        foreach (self::academicHistoryRelations() as $relation) {
            $attribute = Str::snake($relation).'_exists';
            if ($this->getAttribute($attribute) !== null ? $this->getAttribute($attribute) : $this->{$relation}()->exists()) {
                return true;
            }
        }

        return $this->getAttribute('coordinaciones_con_estudiantes_exists') ?? $this->coordinaciones()->whereHas('estudiantes')->exists();
    }

    protected function mustChangePassword(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value, array $attributes): bool => (bool) ($attributes['password_temporal'] ?? $value),
            set: fn (mixed $value): array => ['must_change_password' => (bool) $value, 'password_temporal' => (bool) $value],
        );
    }

    protected function passwordTemporal(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value): bool => (bool) $value,
            set: fn (mixed $value): array => ['must_change_password' => (bool) $value, 'password_temporal' => (bool) $value],
        );
    }

    public function sendPasswordResetNotification($token): void
    {
        $transport = config('mail.mailers.'.config('mail.default').'.transport');
        if (! in_array($transport, ['smtp', 'array', 'sendmail', 'ses', 'postmark', 'resend', 'mailgun', 'mailtrap-sdk'], true)) {
            return;
        }
        try {
            $this->notify(new ResetPasswordNotification($token));
        } catch (Throwable $exception) {
            Log::warning('No se pudo enviar el correo de recuperación.', ['user_id' => $this->id, 'exception_type' => $exception::class]);
        }
    }

    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cuenta_activa' => 'boolean',
            'tiene_proceso_previo' => 'boolean',
            'must_change_password' => 'boolean',
            'password_temporal' => 'boolean',
            'password_changed_at' => 'datetime',
            'temporary_password_expires_at' => 'datetime',
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function creador(): BelongsTo
    {
        return $this->belongsTo(self::class, 'creador_id');
    }

    /** @return BelongsToMany<Role, $this> */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_has_rol', 'user_id', 'rol_id')
            ->withTimestamps();
    }

    public function hasRole(Role|string|int|array $roles): bool
    {
        if (is_array($roles)) {
            return collect($roles)->contains(fn (Role|string|int $role): bool => $this->hasRole($role));
        }

        $roleId = $roles instanceof Role || is_int($roles)
            ? (int) ($roles instanceof Role ? $roles->getKey() : $roles)
            : null;
        $roleName = is_string($roles) ? Str::lower($roles) : null;

        return $this->roles()->where(function (Builder $query) use ($roleId, $roleName): void {
            $query->when($roleId !== null, fn (Builder $builder) => $builder->whereKey($roleId))
                ->when($roleName !== null, fn (Builder $builder) => $builder->where('nombre', $roleName));
        })->exists();
    }

    public function assignRole(Role|string|int $role): self
    {
        $resolvedRole = $this->resolveRole($role);
        $this->roles()->syncWithoutDetaching([$resolvedRole->getKey()]);
        $this->unsetRelation('roles');

        return $this;
    }

    /** @param iterable<Role|string|int> $roles */
    public function syncRoles(iterable $roles): self
    {
        $roleIds = collect($roles)->map(fn (Role|string|int $role): int => (int) $this->resolveRole($role)->getKey());
        $this->roles()->sync($roleIds);
        $this->unsetRelation('roles');

        return $this;
    }

    /** @return Collection<int, string> */
    public function getRoleNames(): Collection
    {
        return $this->roles()->orderBy('nombre')->pluck('nombre');
    }

    /** @param Role|string|int|array<Role|string|int> $roles */
    public function scopeRole(Builder $query, Role|string|int|array $roles): Builder
    {
        $roles = is_array($roles) ? $roles : [$roles];
        $roleIds = collect($roles)->filter(fn (mixed $role): bool => $role instanceof Role || is_int($role))
            ->map(fn (Role|int $role): int => (int) ($role instanceof Role ? $role->getKey() : $role));
        $roleNames = collect($roles)->filter(fn (mixed $role): bool => is_string($role))
            ->map(fn (string $role): string => Str::lower($role));

        return $query->whereHas('roles', function (Builder $roleQuery) use ($roleIds, $roleNames): void {
            $roleQuery->where(function (Builder $matchingRole) use ($roleIds, $roleNames): void {
                $matchingRole->when($roleIds->isNotEmpty(), fn (Builder $builder) => $builder->whereIn('roles.id', $roleIds))
                    ->when($roleNames->isNotEmpty(), fn (Builder $builder) => $builder->orWhereIn('roles.nombre', $roleNames));
            });
        });
    }

    private function resolveRole(Role|string|int $role): Role
    {
        if ($role instanceof Role) {
            return $role;
        }

        return is_int($role)
            ? Role::query()->findOrFail($role)
            : Role::query()->where('nombre', Str::lower($role))->firstOrFail();
    }

    /** @return HasMany<User, $this> */
    public function usuariosCreados(): HasMany
    {
        return $this->hasMany(self::class, 'creador_id');
    }

    /** @return HasOne<AntecedenteAcademico, $this> */
    public function ultimoAntecedenteAcademico(): HasOne
    {
        return $this->hasOne(AntecedenteAcademico::class, 'estudiante_id')->latestOfMany();
    }

    /** @return HasMany<AntecedenteAcademico, $this> */
    public function antecedentesAcademicos(): HasMany
    {
        return $this->hasMany(AntecedenteAcademico::class, 'estudiante_id');
    }

    /** @return HasMany<CoordinadorCarrera, $this> */
    public function coordinaciones(): HasMany
    {
        return $this->hasMany(CoordinadorCarrera::class, 'coordinador_id');
    }

    /** @return BelongsToMany<Carrera, $this> */
    public function carrerasSecretaria(): BelongsToMany
    {
        return $this->belongsToMany(Carrera::class, 'secretaria_carreras', 'secretaria_id', 'carrera_id')->withTimestamps();
    }

    public function facultadesDecano(): BelongsToMany
    {
        return $this->belongsToMany(Facultad::class, 'decano_facultades', 'decano_id', 'facultad_id')->withTimestamps();
    }

    public function carrerasCoordinadas(): BelongsToMany
    {
        return $this->belongsToMany(Carrera::class, 'coordinador_carreras', 'coordinador_id', 'carrera_id')
            ->withTimestamps();
    }

    /** @return HasMany<EstudianteCarrera, $this> */
    public function carrerasComoEstudiante(): HasMany
    {
        return $this->hasMany(EstudianteCarrera::class, 'estudiante_id');
    }

    /** @return HasMany<Solicitud, $this> */
    public function solicitudesComoEstudiante(): HasMany
    {
        return $this->hasMany(Solicitud::class, 'estudiante_id');
    }

    /** @return HasMany<Solicitud, $this> */
    public function solicitudesComoCoordinador(): HasMany
    {
        return $this->hasMany(Solicitud::class, 'coordinador_id');
    }

    /** @return HasMany<MallaCurricular, $this> */
    public function mallasCreadas(): HasMany
    {
        return $this->hasMany(MallaCurricular::class, 'creador_id');
    }

    /** @return HasMany<MallaCurricular, $this> */
    public function mallasDeOrigen(): HasMany
    {
        return $this->hasMany(MallaCurricular::class, 'estudiante_id');
    }

    /** @return HasMany<VerificacionDocumento, $this> */
    public function verificacionesRealizadas(): HasMany
    {
        return $this->hasMany(VerificacionDocumento::class, 'coordinador_id');
    }

    /** @return HasMany<ResultadoSolicitud, $this> */
    public function resultadosEmitidos(): HasMany
    {
        return $this->hasMany(ResultadoSolicitud::class, 'coordinador_id');
    }

    /** @return HasMany<HistorialEstadoSolicitud, $this> */
    public function cambiosEstadoRealizados(): HasMany
    {
        return $this->hasMany(HistorialEstadoSolicitud::class, 'usuario_responsable_id');
    }

    /** @return HasMany<ResolucionSolicitud, $this> */
    public function resolucionesEmitidas(): HasMany
    {
        return $this->hasMany(ResolucionSolicitud::class, 'coordinador_id');
    }
}
