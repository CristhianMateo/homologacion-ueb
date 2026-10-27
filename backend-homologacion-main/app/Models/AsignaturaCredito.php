<?php

namespace App\Models;

use App\AcademicLevel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

#[Fillable(['malla_curricular_id', 'codigo_asignatura', 'nombre_asignatura', 'numero_creditos', 'nivel_ciclo', 'hr_carga_horaria'])]
class AsignaturaCredito extends Model
{
    protected static function booted(): void
    {
        static::saving(function (self $subject): void {
            $maximum = $subject->mallaCurricular?->carrera?->numero_ciclos ?? 10;
            if ($subject->nivel_ciclo > $maximum) {
                throw ValidationException::withMessages(['nivel_ciclo' => 'El ciclo supera los '.$maximum.' ciclos configurados para esta carrera.']);
            }
        });
    }

    protected function nivelCiclo(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value): int => (int) $value,
            set: fn (mixed $value): string => AcademicLevel::normalize($value),
        );
    }

    protected $table = 'asignaturas_creditos';

    /** Valor interno compatible con la columna histórica, sin exigirlo en el registro. */
    protected $attributes = ['hr_carga_horaria' => 0];

    /** @return BelongsTo<MallaCurricular, $this> */
    public function mallaCurricular(): BelongsTo
    {
        return $this->belongsTo(MallaCurricular::class);
    }

    /** @return HasMany<TemaSilaboAsignatura, $this> */
    public function temasSilabo(): HasMany
    {
        return $this->hasMany(TemaSilaboAsignatura::class, 'asignatura_id');
    }

    /** @return HasMany<ComparacionAsignatura, $this> */
    public function comparacionesComoOrigen(): HasMany
    {
        return $this->hasMany(ComparacionAsignatura::class, 'asignatura_origen_id');
    }

    /** @return HasMany<ComparacionAsignatura, $this> */
    public function comparacionesComoDestino(): HasMany
    {
        return $this->hasMany(ComparacionAsignatura::class, 'asignatura_destino_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'hr_carga_horaria' => 'integer',
            'numero_creditos' => 'integer',
        ];
    }
}
