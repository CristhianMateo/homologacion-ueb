<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserSigningCertificate extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['ruta_archivo'];

    protected function casts(): array
    {
        return ['valido_desde' => 'immutable_datetime', 'valido_hasta' => 'immutable_datetime', 'registrado_at' => 'immutable_datetime'];
    }
}
