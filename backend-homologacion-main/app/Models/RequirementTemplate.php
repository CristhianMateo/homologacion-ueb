<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['tipo_tramite', 'nombre', 'descripcion', 'obligatorio', 'activo'])]
class RequirementTemplate extends Model
{
    protected function casts(): array
    {
        return ['obligatorio' => 'boolean', 'activo' => 'boolean'];
    }
}
