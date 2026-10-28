<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DocumentSignatureRecord extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['reporte' => 'array', 'firmado_at' => 'immutable_datetime'];
    }
}
