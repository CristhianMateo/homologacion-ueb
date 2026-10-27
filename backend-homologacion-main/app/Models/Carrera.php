<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

#[Fillable(['nombre', 'facultad_id', 'activa', 'numero_ciclos'])]
class Carrera extends Model
{
    protected static function booted(): void
    {
        static::saving(function (self $career): void {
            if (! $career->exists || ! $career->isDirty('numero_ciclos')) {
                return;
            }
            $limit = (int) $career->numero_ciclos;
            $used = AsignaturaCredito::whereHas('mallaCurricular', fn ($q) => $q->where('carrera_id', $career->id))->where('nivel_ciclo', '>', $limit)->exists()
                || StudentRegister::where('carrera_id', $career->id)->where('ciclo_academico', '>', $limit)->exists()
                || Solicitud::where('carrera_id', $career->id)->where('ciclo_academico', '>', $limit)->exists();
            if ($used) {
                throw ValidationException::withMessages(['numero_ciclos' => 'No puede retirar ciclos con asignaturas o estudiantes registrados. Se conserva su correspondencia.']);
            }
        });
    }

    protected function casts(): array
    {
        return ['activa' => 'boolean'];
    }

    public function facultad(): BelongsTo
    {
        return $this->belongsTo(Facultad::class);
    }

    public function modalidades(): BelongsToMany
    {
        return $this->belongsToMany(Modalidad::class, 'carrera_modalidad');
    }

    /** @return HasMany<DocumentoRequeridoProceso, $this> */
    public function documentosRequeridos(): HasMany
    {
        return $this->hasMany(DocumentoRequeridoProceso::class);
    }

    /** @return HasMany<CoordinadorCarrera, $this> */
    public function coordinadores(): HasMany
    {
        return $this->hasMany(CoordinadorCarrera::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function usuariosCoordinadores(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'coordinador_carreras', 'carrera_id', 'coordinador_id')
            ->withTimestamps();
    }

    /** @return HasMany<MallaCurricular, $this> */
    public function mallasCurriculares(): HasMany
    {
        return $this->hasMany(MallaCurricular::class);
    }
}
