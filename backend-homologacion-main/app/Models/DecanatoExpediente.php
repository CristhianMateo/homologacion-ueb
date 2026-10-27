<?php

namespace App\Models;

use App\Services\DemonstrationSignatureService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DecanatoExpediente extends Model
{
    protected $appends = ['es_demostracion'];

    public function getEsDemostracionAttribute(): bool
    {
        return app(DemonstrationSignatureService::class)->caseHasDemo($this->solicitud_id);
    }

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['informe_enviado_at' => 'datetime', 'informe_recibido_at' => 'datetime', 'consejo_fecha' => 'date', 'remision_final_at' => 'datetime', 'coordinador_recibido_at' => 'datetime'];
    }

    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(Solicitud::class);
    }

    public function documentos(): HasMany
    {
        return $this->hasMany(ExpedienteDocumento::class, 'expediente_id');
    }
}
