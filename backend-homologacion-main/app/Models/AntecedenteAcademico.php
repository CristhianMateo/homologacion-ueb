<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['estudiante_id', 'universidad_origen', 'carrera_origen', 'tipo_institucion', 'periodo_cursado', 'procedencia', 'carrera_origen_id', 'ciclo_academico'])]
class AntecedenteAcademico extends Model
{
    public const UEB_NAME = 'Universidad Estatal de Bolívar';

    /** Acepta ciclos académicos y conserva compatibilidad con períodos históricos. */
    public const PERIOD_PATTERN = '/\A(?:[1-9]|10|(?:Primer|Segundo|Tercer|Cuarto|Quinto|Sexto|Séptimo|Octavo|Noveno|Décimo) ciclo \/ semestre|[0-9]{4}(?:-[0-9]{4})?)\z/';

    public static function cycleFromPeriod(string $value): ?int
    {
        if (preg_match('/\A(?:[1-9]|10)\z/', $value)) {
            return (int) $value;
        }
        $names = ['Primer', 'Segundo', 'Tercer', 'Cuarto', 'Quinto', 'Sexto', 'Séptimo', 'Octavo', 'Noveno', 'Décimo'];
        foreach ($names as $index => $name) {
            if ($value === $name.' ciclo / semestre') {
                return $index + 1;
            }
        }

        return null;
    }

    protected function periodoCursado(): Attribute
    {
        return Attribute::make(
            get: fn (string $value, array $attributes): string => isset($attributes['ciclo_academico']) ? (string) $attributes['ciclo_academico'] : $value,
            set: fn (string $value): array => ['periodo_cursado' => $value, 'ciclo_academico' => self::cycleFromPeriod($value)],
        );
    }

    protected $table = 'antecedentes_academicos';

    /** @return BelongsTo<User, $this> */
    public function estudiante(): BelongsTo
    {
        return $this->belongsTo(User::class, 'estudiante_id');
    }
}
