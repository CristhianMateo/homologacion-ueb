<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['student_register_id', 'malla_curricular_id', 'ciclo', 'notas', 'version', 'completado_at', 'registrado_por_id'])]
class AcademicGradeSheet extends Model
{
    protected function casts(): array
    {
        return ['notas' => 'array', 'ciclo' => 'integer', 'version' => 'integer', 'completado_at' => 'datetime'];
    }

    public function studentRegister(): BelongsTo
    {
        return $this->belongsTo(StudentRegister::class);
    }
}
