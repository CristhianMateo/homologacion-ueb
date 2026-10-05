<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('resultados_solicitud', function (Blueprint $table) {
            $table->foreignId('malla_origen_id')->nullable()->constrained('mallas_curriculares')->restrictOnDelete();
            $table->foreignId('malla_destino_id')->nullable()->constrained('mallas_curriculares')->restrictOnDelete();
            $table->decimal('porcentaje_cobertura', 5, 2)->nullable();
            $table->unsignedInteger('total_creditos_destino')->nullable();
            $table->text('observacion')->nullable();
            $table->json('criterios_aplicados')->nullable();
        });
        Schema::table('solicitudes', fn (Blueprint $table) => $table->index(['coordinador_id', 'id']));
        foreach (['revisado', 'terminado'] as $state) {
            DB::table('estados_solicitud')->insertOrIgnore(['nombre' => $state, 'created_at' => now(), 'updated_at' => now()]);
        }
        // Se conserva cada responsable existente. Solo se recuperan vínculos inequívocos.
        DB::table('solicitudes')->whereNull('coordinador_id')->orderBy('id')->chunkById(100, function ($requests): void {
            foreach ($requests as $request) {
                $coordinator = DB::table('resultados_solicitud')->where('solicitud_id', $request->id)->value('coordinador_id');
                if (! $coordinator) {
                    $candidates = DB::table('estudiante_carreras')->join('coordinador_carreras', 'coordinador_carreras.id', '=', 'estudiante_carreras.coordinador_carrera_id')
                        ->where('estudiante_id', $request->estudiante_id)->where('coordinador_carreras.carrera_id', $request->carrera_id)
                        ->distinct()->pluck('coordinador_id');
                    $coordinator = $candidates->count() === 1 ? $candidates->first() : null;
                }
                if ($coordinator) {
                    DB::table('solicitudes')->where('id', $request->id)->update(['coordinador_id' => $coordinator]);
                }
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('resultados_solicitud', function (Blueprint $table) {
            $table->dropConstrainedForeignId('malla_origen_id');
            $table->dropConstrainedForeignId('malla_destino_id');
            $table->dropColumn(['porcentaje_cobertura', 'total_creditos_destino', 'observacion', 'criterios_aplicados']);
        });
        Schema::table('solicitudes', fn (Blueprint $table) => $table->dropIndex(['coordinador_id', 'id']));
        // No se eliminan estados ni responsables recuperados: el historial debe preservarse.
    }
};
