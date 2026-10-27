<?php

namespace App\Services;

use App\Models\Carrera;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class RecognitionScopeService
{
    public function validate(User $coordinator, ?string $provenance, ?int $originCareer): void
    {
        if ($provenance !== 'interna') {
            throw ValidationException::withMessages(['procedencia' => 'Reconocimiento solo admite estudios realizados dentro de la Universidad Estatal de Bolívar.']);
        }
        $allowed = $originCareer && $coordinator->carrerasCoordinadas()->where('carreras.id', $originCareer)->where('activa', true)->where(fn ($q) => $q->whereNull('facultad_id')->orWhereHas('facultad', fn ($f) => $f->where('activa', true)))->exists();
        if (! $allowed) {
            throw ValidationException::withMessages(['carrera_origen_id' => 'Selecciona una carrera de la UEB asignada a tu coordinación para realizar Reconocimiento.']);
        }
    }

    public function originId(User $coordinator, ?string $name): ?int
    {
        $matches = Carrera::where('nombre', $name)->whereIn('id', $coordinator->carrerasCoordinadas()->pluck('carreras.id'))->pluck('id');

        return $matches->count() === 1 ? (int) $matches->first() : null;
    }
}
