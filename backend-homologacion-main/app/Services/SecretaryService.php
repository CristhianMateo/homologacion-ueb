<?php

namespace App\Services;

use App\Models\Carrera;
use App\Models\EstadoDocumento;
use App\Models\Solicitud;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class SecretaryService
{
    public function __construct(private SolicitudWorkflowService $workflow) {}

    public function careerIds(User $actor): array
    {
        $assigned = $actor->carrerasSecretaria()->select('carreras.id');
        $faculties = $actor->carrerasSecretaria()->whereNotNull('facultad_id')->select('facultad_id');

        return Carrera::where('activa', true)
            ->where(fn ($q) => $q->whereNull('facultad_id')->orWhereHas('facultad', fn ($f) => $f->where('activa', true)))
            ->where(fn ($q) => $q->whereIn('id', $assigned)->orWhereIn('facultad_id', $faculties))
            ->pluck('id')->all();
    }

    public function secretariesForCareers(array $careerIds): Builder
    {
        $faculties = Carrera::whereIn('id', $careerIds)->whereHas('facultad', fn ($q) => $q->where('activa', true))->select('facultad_id');

        return User::role('secretaria')->where('cuenta_activa', true)
            ->whereHas('carrerasSecretaria', fn ($q) => $q->whereIn('carreras.id', $careerIds)->orWhereIn('facultad_id', $faculties));
    }

    public function solicitudes(User $actor): Builder
    {
        return Solicitud::whereNotNull('secretaria_id')->whereIn('carrera_id', $this->careerIds($actor));
    }

    public function solicitud(User $actor, int $id, bool $lock = false): Solicitud
    {
        return $this->solicitudes($actor)->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($id);
    }

    public function start(User $actor, array $data): Solicitud
    {
        return app(StudentIntakeService::class)->start($actor, $data);
    }

    public function receive(User $actor, int $id, int $documentId): void
    {
        DB::transaction(function () use ($actor, $id, $documentId) {
            $s = $this->solicitud($actor, $id, true);
            $state = $this->workflow->currentState($s);
            abort_unless(in_array($state, ['en_recepcion', 'observado'], true), 409, 'La recepción no está disponible en esta etapa.');
            $doc = $s->documentos()->lockForUpdate()->findOrFail($documentId);
            abort_if($doc->validez, 409, 'El coordinador ya validó este documento.');
            if ($doc->recibido_at && $doc->estadoDocumento->nombre !== 'observado') {
                return;
            }
            $doc->update(['recibido_at' => now(), 'recibido_por_id' => $actor->id, 'validez' => false, 'estado_documento_id' => EstadoDocumento::where('nombre', 'presentado')->firstOrFail()->id]);
            $doc->historial()->create(['usuario_id' => $actor->id, 'estado' => 'presentado', 'observacion' => 'Recepción física por Secretaría; pendiente de validación del coordinador.']);
            $this->movement($s, $actor, 'recepcion', 'Documento recibido: '.($doc->requisito_nombre ?? $documentId));
        });
    }

    public function receiveAll(User $actor, int $id): int
    {
        return DB::transaction(function () use ($actor, $id): int {
            $s = $this->solicitud($actor, $id, true);
            abort_unless($this->workflow->currentState($s) === 'en_recepcion', 409, 'La recepción masiva solo está disponible antes de remitir el expediente.');
            $documents = $s->documentos()->whereNull('recibido_at')->where('validez', false)->whereHas('estadoDocumento', fn ($q) => $q->where('nombre', '!=', 'observado'))->lockForUpdate()->get();
            foreach ($documents as $document) {
                $this->receive($actor, $id, $document->id);
            }

            return $documents->count();
        });
    }

    public function remit(User $actor, int $id): void
    {
        DB::transaction(function () use ($actor, $id) {
            $s = $this->solicitud($actor, $id, true);
            abort_unless($this->workflow->currentState($s) === 'en_recepcion', 409, 'El expediente ya fue remitido o no está en recepción.');
            abort_if($s->documentos()->where('obligatorio', true)->whereNull('recibido_at')->exists(), 409, 'Reciba todos los documentos obligatorios antes de remitir.');
            abort_unless($s->coordinador?->cuenta_activa && $s->coordinador->hasRole('coordinador'), 409, 'El coordinador no está disponible.');
            $s->update(['remitido_at' => now()]);
            $this->workflow->transition($s, 'en_revision', $actor, 'Secretaría remitió el expediente a Coordinación.');
            $this->movement($s, $actor, 'remision', 'Expediente remitido al coordinador: '.$s->coordinador->nombres_completos);
        });
    }

    public function close(User $actor, int $id, array $data): void
    {
        DB::transaction(function () use ($actor, $id, $data) {
            $s = $this->solicitud($actor, $id, true);
            abort_if($s->circuito_electronico, 409, 'Utilice la remisión electrónica de informe y resolución del circuito de Decanato.');
            abort_unless($this->workflow->currentState($s) === 'pendiente_entrega', 409, 'El expediente aún no está disponible para entrega y cierre.');
            $path = $data['documento_entregado'] === 'resolucion' ? $s->resolucion?->ruta_archivo : $s->resultado?->ruta_informe_tecnico;
            abort_unless($path && Storage::disk('local')->exists($path), 409, 'El documento seleccionado no está disponible.');
            $this->movement($s, $actor, 'entrega_resultado', 'Documento: '.$data['documento_entregado'].'. Medio: '.$data['medio'].'. Referencia: '.$data['referencia'].'. '.$data['observacion']);
            $this->workflow->transition($s, 'cerrado', $actor, 'Secretaría registró la entrega del resultado y el cierre administrativo.');
            $s->update(['cerrado_at' => now()]);
        });
    }

    public function movement(Solicitud $s, User $actor, string $type, string $note): void
    {
        DB::table('movimientos_expediente')->insert(['solicitud_id' => $s->id, 'usuario_id' => $actor->id, 'tipo' => $type, 'observacion' => $note, 'created_at' => now(), 'updated_at' => now()]);
    }
}
