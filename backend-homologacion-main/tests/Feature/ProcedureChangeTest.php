<?php

namespace Tests\Feature;

use App\Models\DocumentoRequeridoProceso;
use App\Models\Facultad;
use App\Models\SolicitudDocumento;
use App\Models\TramiteProceso;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Coordinator\CoordinatorWorkflowTestCase;

class ProcedureChangeTest extends CoordinatorWorkflowTestCase
{
    public function test_change_archives_old_requirements_and_logs_both_transitions(): void
    {
        $c = $this->scenario('en_proceso');
        $s = $c['solicitud'];
        $s->update(['procedencia_origen' => 'interna', 'carrera_origen' => $c['career']->nombre]);
        $faculty = Facultad::create(['nombre' => 'Facultad para cambio', 'activa' => true]);
        $c['career']->update(['facultad_id' => $faculty->id]);
        $secretary = User::factory()->create();
        $secretary->assignRole('secretaria');
        $secretary->carrerasSecretaria()->attach($c['career']);
        $homologation = TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'homologacion'))->whereHas('tipoProceso', fn ($q) => $q->where('nombre', 'carreras_facultad'))->firstOrFail();
        DocumentoRequeridoProceso::create(['tramite_proceso_id' => $homologation->id, 'carrera_id' => $c['career']->id, 'nombre_documento' => 'Requisito para cambio', 'activo' => true, 'obligatorio' => true]);
        $oldDocument = $s->documentos()->firstOrFail();
        $old = $s->tramite_proceso_id;
        $url = '/api/v1/coordinator/solicitudes/'.$s->id.'/procedure';
        $this->patchJson($url, ['tramite_proceso_id' => $homologation->id, 'secretaria_id' => $secretary->id, 'motivo' => 'Corregir trámite inicial', 'confirmar' => false])->assertUnprocessable();
        $this->patchJson($url, ['tramite_proceso_id' => $homologation->id, 'secretaria_id' => $secretary->id, 'motivo' => 'Corregir trámite inicial', 'confirmar' => true])->assertOk();
        $this->assertNotNull(SolicitudDocumento::withoutGlobalScope('vigentes')->findOrFail($oldDocument->id)->archivado_at);
        $this->assertSame('en_recepcion', $s->fresh()->ultimoHistorialEstado->estadoSolicitud->nombre);
        $this->patchJson($url, ['tramite_proceso_id' => $old, 'motivo' => 'Volver al reconocimiento', 'confirmar' => true])->assertOk();
        $this->assertSame(0, $s->documentos()->count());
        $this->assertSame('en_proceso', $s->fresh()->ultimoHistorialEstado->estadoSolicitud->nombre);
        $this->assertDatabaseHas('movimientos_expediente', ['solicitud_id' => $s->id, 'usuario_id' => $c['coordinator']->id, 'tipo' => 'cambio_tramite']);
    }

    public function test_closed_or_foreign_request_cannot_change(): void
    {
        $c = $this->scenario('terminado');
        $target = TramiteProceso::where('id', '!=', $c['solicitud']->tramite_proceso_id)->firstOrFail();
        $body = ['tramite_proceso_id' => $target->id, 'motivo' => 'Corrección no autorizada', 'confirmar' => true];
        $this->patchJson('/api/v1/coordinator/solicitudes/'.$c['solicitud']->id.'/procedure', $body)->assertStatus(409);
        $this->patchJson('/api/v1/coordinator/solicitudes/'.$c['otherSolicitud']->id.'/procedure', $body)->assertNotFound();
        $this->assertSame(0, DB::table('movimientos_expediente')->where('tipo', 'cambio_tramite')->count());
    }
}
