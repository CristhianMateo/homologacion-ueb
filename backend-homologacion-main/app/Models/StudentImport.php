<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['usuario_id', 'filas', 'confirmado_at', 'expires_at', 'resultado', 'destino'])]
class StudentImport extends Model
{
    protected function casts(): array
    {
        return ['destino' => 'array', 'filas' => 'array', 'resultado' => 'array', 'confirmado_at' => 'datetime', 'expires_at' => 'datetime'];
    }
}
