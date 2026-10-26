<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExpedienteDocumento extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['ruta_pdf', 'ruta_firmado', 'firma_evidencia'];

    protected function casts(): array
    {
        return ['contenido' => 'array', 'firma_evidencia' => 'array', 'remitido_at' => 'datetime', 'firma_verificada_at' => 'datetime'];
    }

    public function expediente(): BelongsTo
    {
        return $this->belongsTo(DecanatoExpediente::class, 'expediente_id');
    }
}
