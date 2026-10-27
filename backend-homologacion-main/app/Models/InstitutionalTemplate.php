<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InstitutionalTemplate extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['ruta'];

    protected function casts(): array
    {
        return ['variables' => 'array', 'validado_at' => 'datetime'];
    }
}
