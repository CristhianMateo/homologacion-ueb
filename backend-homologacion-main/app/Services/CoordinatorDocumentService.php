<?php

namespace App\Services;

use App\Models\EstadoDocumento;
use App\Models\SolicitudDocumento;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CoordinatorDocumentService
{
    public function __construct(private CoordinatorAccessService $access, private SolicitudWorkflowService $workflow) {}

    /** @param list<array{id:int, estado:string, observacion?:string|null}> $rows */
    public function saveChecklist(User $coordinator, int $solicitudId, array $rows): void
    {
        DB::transaction(function () use ($coordinator, $solicitudId, $rows): void {
            $solicitud = $this->access->solicitud($coordinator, $solicitudId, true);
            abort_unless(in_array($this->workflow->currentState($solicitud), ['pendiente', 'en_revision', 'observado'], true), 409, 'La solicitud ya no admite cambios documentales.');
            $ids = $solicitud->documentos()->lockForUpdate()->pluck('id')->sort()->values()->all();
            $submitted = collect($rows)->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
            abort_unless($ids === $submitted, 422, 'Envíe el checklist completo del expediente, sin documentos ajenos ni repetidos.');
            foreach ($rows as $row) {
                $this->review($coordinator, (int) $row['id'], $row['estado'], $row['observacion'] ?? null, false);
            }
            $this->workflow->advanceToProcessingWhenReady($solicitud, $coordinator);
        });
    }

    public function review(User $coordinator, int $id, string $state, ?string $observation, bool $advance = true): SolicitudDocumento
    {
        return DB::transaction(function () use ($coordinator, $id, $state, $observation, $advance): SolicitudDocumento {
            $document = $this->access->document($coordinator, $id);
            $solicitud = $this->access->solicitud($coordinator, $document->solicitud_id, true);
            $document = $solicitud->documentos()->lockForUpdate()->findOrFail($id);
            $current = $this->workflow->currentState($solicitud);
            abort_unless(in_array($current, ['pendiente', 'en_revision', 'observado'], true), 409, 'La solicitud ya no admite cambios documentales.');
            abort_unless(in_array($state, ['presentado', 'aprobado', 'observado'], true), 422, 'Estado documental no permitido.');
            abort_if($state === 'observado' && blank($observation), 422, 'Indique el motivo de la observación.');
            if ($document->estadoDocumento->nombre === $state && $state !== 'observado' && ($state !== 'presentado' || $document->recibido_at !== null)) {
                return $document->load(['documentoRequerido', 'estadoDocumento', 'observaciones', 'verificaciones.coordinador']);
            }
            $data = ['estado_documento_id' => EstadoDocumento::where('nombre', $state)->firstOrFail()->id, 'validez' => $state === 'aprobado', 'revisado_at' => now(), 'revisado_por_id' => $coordinator->id];
            if (($state === 'presentado' && ! $document->recibido_at) || ($state === 'aprobado' && ! $document->recibido_at)) {
                $data['recibido_at'] = now();
                $data['recibido_por_id'] = $coordinator->id;
            }
            $document->update($data);
            $document->verificaciones()->delete();
            if ($state === 'aprobado') {
                $document->verificaciones()->create(['coordinador_id' => $coordinator->id, 'estado' => true]);
            }
            if ($state === 'observado') {
                $document->observaciones()->create(['observacion' => $observation]);
            }
            $document->historial()->create(['usuario_id' => $coordinator->id, 'estado' => $state, 'observacion' => $observation]);
            if ($current === 'pendiente') {
                $this->workflow->transition($solicitud, 'en_revision', $coordinator, 'Inicio de recepción y revisión presencial.');
                $current = 'en_revision';
            }
            $observed = $solicitud->documentos()->where('obligatorio', true)->whereHas('estadoDocumento', fn ($q) => $q->where('nombre', 'observado'))->exists();
            if ($observed && $current === 'en_revision') {
                $this->workflow->transition($solicitud, 'observado', $coordinator, 'Existen requisitos observados; revise el checklist.');
            }
            if (! $observed && $current === 'observado') {
                $this->workflow->transition($solicitud, 'en_revision', $coordinator, 'Correcciones presenciales recibidas. Continúa la revisión.');
            }
            if ($advance) {
                $this->workflow->advanceToProcessingWhenReady($solicitud, $coordinator);
            }

            return $document->load(['documentoRequerido', 'estadoDocumento', 'observaciones', 'verificaciones.coordinador']);
        });
    }

    /** @param list<int> $ids */
    public function validateMany(User $coordinator, int $solicitudId, array $ids): void
    {
        DB::transaction(function () use ($coordinator, $solicitudId, $ids): void {
            $solicitud = $this->access->solicitud($coordinator, $solicitudId, true);
            abort_unless(in_array($this->workflow->currentState($solicitud), ['pendiente', 'en_revision', 'observado'], true), 409, 'La solicitud ya no admite cambios documentales.');
            $documents = $solicitud->documentos()->with('estadoDocumento')->whereIn('id', $ids)->lockForUpdate()->get();
            abort_unless($documents->count() === count($ids), 404);
            abort_if($documents->contains(fn (SolicitudDocumento $document): bool => $document->estadoDocumento->nombre === 'observado'), 409, 'Revise la corrección de los documentos observados y valídelos individualmente.');
            foreach ($documents as $document) {
                $this->review($coordinator, $document->id, 'aprobado', null, false);
            }
            $this->workflow->advanceToProcessingWhenReady($solicitud, $coordinator);
        });
    }

    public function verify(User $coordinator, int $id, bool $approved): SolicitudDocumento
    {
        $this->access->document($coordinator, $id);
        abort(410, 'Use la revisión del checklist presencial; la validación se registra en una sola operación.');
    }
}
