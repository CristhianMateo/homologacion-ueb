<?php

namespace App\Services;

use App\Models\EstadoSolicitud;
use App\Models\ExpedienteDocumento;
use App\Models\Solicitud;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class DemonstrationSignatureService
{
    public function enabledFor(int $userId): bool
    {
        if (! config('signatures.demo_enabled')) {
            return false;
        }

        $allowedUsers = config('signatures.demo_users', []);
        if ($allowedUsers !== [] && ! in_array($userId, $allowedUsers, true)) {
            return false;
        }

        return User::whereKey($userId)->whereHas('roles', fn ($query) => $query->whereIn('roles.nombre', ['coordinador', 'decano']))->exists();
    }

    public function completed(ExpedienteDocumento $doc): bool
    {
        return $doc->demostracion_autorizada_at !== null && $this->enabledFor((int) $doc->demostracion_usuario_id) && $doc->demostracion_sha256 && hash_equals($doc->demostracion_sha256, (string) $doc->sha256);
    }

    public function caseHasDemo(int $solicitudId): bool
    {
        return ExpedienteDocumento::where('solicitud_id', $solicitudId)->orderByDesc('version')->get(['tipo', 'version', 'demostracion_autorizada_at'])->unique('tipo')->contains(fn ($doc) => $doc->demostracion_autorizada_at !== null);
    }

    public function path(ExpedienteDocumento $doc): string
    {
        abort_unless($this->completed($doc), 409, 'La autorización de demostración no está habilitada. Se requiere una nueva versión para firma real.');
        $bytes = app(DocumentSigningService::class)->original($doc);
        abort_unless(hash_equals($doc->demostracion_sha256, hash('sha256', $bytes)), 409, 'El documento de prueba cambió.');

        return $doc->ruta_pdf;
    }

    public function authorize(User $user, int $id, string $hash, int $version): void
    {
        abort_unless($this->enabledFor($user->id), 403, 'La cuenta no está habilitada para demostraciones.');
        DB::transaction(function () use ($user, $id, $hash, $version): void {
            $user = User::lockForUpdate()->findOrFail($user->id);
            $initial = ExpedienteDocumento::findOrFail($id);
            $s = Solicitud::lockForUpdate()->findOrFail($initial->solicitud_id);
            if ($initial->expediente_id) {
                $s->decanatoExpediente()->lockForUpdate()->firstOrFail();
            }
            $doc = app(DocumentSigningService::class)->owned($user, $id, forDemonstration: true);
            abort_unless($doc->version === $version && hash_equals((string) $doc->sha256, $hash), 409, 'La versión revisada cambió.');
            app(DocumentSigningService::class)->original($doc);
            $doc->update(['demostracion_autorizada_at' => now(), 'demostracion_usuario_id' => $user->id, 'demostracion_sha256' => $hash]);
            DB::table('movimientos_expediente')->insert(['solicitud_id' => $s->id, 'usuario_id' => $user->id, 'tipo' => 'firma_demo', 'observacion' => 'Paso de firma autorizado para demostración. Documento '.$doc->id.', versión '.$doc->version.'. Sin firma criptográfica ni validez oficial.', 'created_at' => now(), 'updated_at' => now()]);
            if ($doc->expediente_id && $doc->tipo === 'resolucion') {
                $doc->expediente->update(['estado' => 'resolucion_firmada']);
                $state = 'decanato_resolucion_firmada';
            } elseif (! $doc->expediente_id) {
                $state = 'terminado';
            } else {
                $state = null;
            }
            if ($state) {
                $s->historialEstados()->create(['estado_solicitud_id' => EstadoSolicitud::where('nombre', $state)->firstOrFail()->id, 'usuario_responsable_id' => $user->id, 'observacion' => 'Avance de demostración autorizado. No acredita firma electrónica ni aprobación oficial.']);
            }
        });
    }
}
