<?php

namespace Tests\Feature;

use App\Models\DocumentoRequeridoProceso;
use Tests\Feature\Coordinator\CoordinatorWorkflowTestCase;

class ChecklistBatchTest extends CoordinatorWorkflowTestCase
{
    public function test_complete_checklist_saves_approvals_and_observations_together(): void
    {
        $c = $this->scenario();
        $doc = $c['solicitud']->documentos()->firstOrFail();
        $requirement = DocumentoRequeridoProceso::create(['nombre_documento' => 'Segundo certificado', 'carrera_id' => $c['career']->id, 'tramite_proceso_id' => $c['solicitud']->tramite_proceso_id]);
        $other = $c['solicitud']->documentos()->create([
            'documento_requerido_proceso_id' => $requirement->id,
            'estado_documento_id' => $doc->estado_documento_id,
            'obligatorio' => true,
        ]);
        $url = '/api/v1/coordinator/solicitudes/'.$c['solicitud']->id.'/documents/checklist';
        $this->putJson($url, ['documentos' => [
            ['id' => $doc->id, 'estado' => 'aprobado'],
            ['id' => $other->id, 'estado' => 'observado', 'observacion' => 'Falta certificación'],
        ]])->assertOk();
        $this->assertTrue($doc->fresh()->validez);
        $this->assertSame('observado', $other->fresh()->estadoDocumento->nombre);
        $this->assertSame('observado', $c['solicitud']->fresh()->ultimoHistorialEstado->estadoSolicitud->nombre);
        $this->putJson($url, ['documentos' => [
            ['id' => $doc->id, 'estado' => 'aprobado'],
            ['id' => $other->id, 'estado' => 'aprobado'],
        ]])->assertOk();
        $this->assertSame('en_proceso', $c['solicitud']->fresh()->ultimoHistorialEstado->estadoSolicitud->nombre);
    }

    public function test_invalid_or_foreign_checklist_keeps_every_document_unchanged(): void
    {
        $c = $this->scenario();
        $doc = $c['solicitud']->documentos()->firstOrFail();
        $foreign = $c['otherSolicitud']->documentos()->firstOrFail();
        $url = '/api/v1/coordinator/solicitudes/'.$c['solicitud']->id.'/documents/checklist';
        $this->putJson($url, ['documentos' => [['id' => $foreign->id, 'estado' => 'aprobado']]])->assertUnprocessable();
        $this->putJson($url, ['documentos' => [['id' => $doc->id, 'estado' => 'observado']]])->assertUnprocessable();
        $this->assertFalse($doc->fresh()->validez);
        $this->assertSame('en_revision', $c['solicitud']->fresh()->ultimoHistorialEstado->estadoSolicitud->nombre);
        $this->asUser($c['otherCoordinator']);
        $this->putJson($url, ['documentos' => [['id' => $doc->id, 'estado' => 'aprobado']]])->assertNotFound();
    }
}
