<?php

namespace Tests\Feature;

use App\Models\CoordinadorCarrera;
use App\Models\Solicitud;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Coordinator\CoordinatorWorkflowTestCase;

class AutomaticAnalysisMigrationTest extends CoordinatorWorkflowTestCase
{
    public function test_upgrade_and_rollback_preserve_history_and_only_backfill_unambiguous_owners(): void
    {
        $c = $this->scenario();
        $migration = require database_path('migrations/2026_10_05_022544_add_automatic_analysis_to_resultados_solicitud.php');
        $migration->down();
        $this->assertFalse(Schema::hasColumn('resultados_solicitud', 'malla_destino_id'));
        $c['solicitud']->update(['coordinador_id' => null]);
        $c['otherSolicitud']->update(['coordinador_id' => null]);
        $extra = CoordinadorCarrera::create(['coordinador_id' => $c['coordinator']->id, 'carrera_id' => $c['otherCareer']->id]);
        $extra->estudiantes()->create(['estudiante_id' => $c['otherStudent']->id]);
        $audited = $c['otherSolicitud']->replicate();
        $audited->save();
        $audited->resultado()->create(['coordinador_id' => $c['otherCoordinator']->id, 'conclusion_general' => 'parcial', 'total_creditos_reconocidos' => 4]);
        $historyCount = $c['solicitud']->historialEstados()->count();
        $documentsCount = $c['solicitud']->documentos()->count();
        $migration->up();
        $this->assertTrue(Schema::hasColumns('resultados_solicitud', ['malla_origen_id', 'malla_destino_id', 'porcentaje_cobertura', 'criterios_aplicados']));
        $this->assertSame($c['coordinator']->id, $c['solicitud']->fresh()->coordinador_id);
        $this->assertNull($c['otherSolicitud']->fresh()->coordinador_id);
        $this->assertSame($c['otherCoordinator']->id, $audited->fresh()->coordinador_id);
        $this->assertSame($historyCount, $c['solicitud']->historialEstados()->count());
        $this->assertSame($documentsCount, $c['solicitud']->documentos()->count());
        $this->assertSame(3, Solicitud::count());
        $this->assertSame(4, $audited->fresh()->resultado->total_creditos_reconocidos);
        $migration->down();
        $this->assertSame($c['coordinator']->id, $c['solicitud']->fresh()->coordinador_id);
        $this->assertDatabaseHas('estados_solicitud', ['nombre' => 'revisado']);
        $migration->up();
    }
}
