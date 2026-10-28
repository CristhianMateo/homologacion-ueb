<?php

namespace App\Models;

use App\Services\DemonstrationSignatureService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExpedienteDocumento extends Model
{
    protected static function booted(): void
    {
        static::creating(function (self $doc): void {
            if (! $doc->solicitud_id && $doc->expediente_id) {
                $doc->solicitud_id = DecanatoExpediente::findOrFail($doc->expediente_id)->solicitud_id;
            }
        });
        static::updating(function (self $doc): void {
            if (($doc->getOriginal('firma_verificada_at') || $doc->getOriginal('demostracion_autorizada_at')) && $doc->isDirty(['contenido', 'ruta_pdf', 'sha256', 'ruta_firmado', 'firma_sha256', 'firmante_id', 'plantilla_id', 'solicitud_id', 'expediente_id', 'tipo', 'version'])) {
                abort(409, 'La versión firmada es inmutable. Crea una nueva versión para corregirla.');
            }
        });
    }

    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(Solicitud::class);
    }

    public function plantilla(): BelongsTo
    {
        return $this->belongsTo(InstitutionalTemplate::class, 'plantilla_id');
    }

    protected $appends = ['paso_firma_completado', 'firma_estado', 'firma_revocacion_verificada'];

    public function getFirmaEstadoAttribute(): ?string
    {
        return $this->firma_verificada_at ? ($this->firma_evidencia['verification_status'] ?? 'valida') : null;
    }

    public function getFirmaRevocacionVerificadaAttribute(): ?bool
    {
        return $this->firma_verificada_at && array_key_exists('revocation_checked', $this->firma_evidencia ?? []) ? (bool) $this->firma_evidencia['revocation_checked'] : null;
    }

    public function getPasoFirmaCompletadoAttribute(): bool
    {
        return $this->firma_verificada_at !== null || app(DemonstrationSignatureService::class)->completed($this);
    }

    protected $guarded = ['id'];

    protected $hidden = ['ruta_pdf', 'ruta_firmado', 'firma_evidencia'];

    protected function casts(): array
    {
        return ['contenido' => 'array', 'firma_evidencia' => 'array', 'remitido_at' => 'datetime', 'firma_verificada_at' => 'datetime', 'demostracion_autorizada_at' => 'datetime'];
    }

    public function expediente(): BelongsTo
    {
        return $this->belongsTo(DecanatoExpediente::class, 'expediente_id');
    }
}
