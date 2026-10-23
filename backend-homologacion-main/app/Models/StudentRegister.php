<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['tipo_identificacion', 'cedula', 'nombres', 'apellidos', 'email', 'numero_celular', 'carrera_id', 'user_id', 'importado_por_id'])]
class StudentRegister extends Model
{
    public function account(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
