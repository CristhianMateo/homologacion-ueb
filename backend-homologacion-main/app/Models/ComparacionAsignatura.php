<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['solicitud_id', 'asignatura_origen_id', 'asignatura_destino_id', 'porcentaje_coincidencia', 'observacion', 'calificacion_origen', 'calificacion_destino', 'calificaciones_origen'])]
class ComparacionAsignatura extends Model
{
    protected $table = 'comparaciones_asignatura';

    /** @return BelongsTo<Solicitud, $this> */
    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(Solicitud::class);
    }

    /** @return BelongsTo<AsignaturaCredito, $this> */
    public function asignaturaOrigen(): BelongsTo
    {
        return $this->belongsTo(AsignaturaCredito::class, 'asignatura_origen_id');
    }

    /** @return BelongsTo<AsignaturaCredito, $this> */
    public function asignaturaDestino(): BelongsTo
    {
        return $this->belongsTo(AsignaturaCredito::class, 'asignatura_destino_id');
    }

    /** @return BelongsToMany<AsignaturaCredito, $this> */
    public function asignaturasOrigen(): BelongsToMany
    {
        return $this->belongsToMany(AsignaturaCredito::class, 'comparacion_asignatura_origen', 'comparacion_id', 'asignatura_id')->orderBy('asignaturas_creditos.id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['porcentaje_coincidencia' => 'decimal:2', 'calificacion_origen' => 'decimal:2', 'calificacion_destino' => 'decimal:2', 'calificaciones_origen' => 'array'];
    }
}
