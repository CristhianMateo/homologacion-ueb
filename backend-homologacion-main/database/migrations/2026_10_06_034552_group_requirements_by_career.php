<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documentos_requeridos_proceso', function (Blueprint $table): void {
            $table->string('origen_configuracion', 20)->default('administrador');
        });
        DB::transaction(function (): void {
            $careers = DB::table('carreras')->pluck('id');
            foreach (DB::table('documentos_requeridos_proceso')->whereNull('carrera_id')->get() as $template) {
                foreach ($careers as $careerId) {
                    $exists = DB::table('documentos_requeridos_proceso')->where('carrera_id', $careerId)
                        ->where('tramite_proceso_id', $template->tramite_proceso_id)
                        ->whereRaw('LOWER(TRIM(nombre_documento)) = ?', [mb_strtolower(trim($template->nombre_documento))])->exists();
                    if (! $exists) {
                        DB::table('documentos_requeridos_proceso')->insert([
                            'carrera_id' => $careerId, 'tramite_proceso_id' => $template->tramite_proceso_id,
                            'nombre_documento' => $template->nombre_documento, 'descripcion' => $template->descripcion,
                            'activo' => $template->activo, 'obligatorio' => $template->obligatorio,
                            'origen_configuracion' => 'administrador', 'created_at' => now(), 'updated_at' => now(),
                        ]);
                    }
                }
                DB::table('documentos_requeridos_proceso')->where('id', $template->id)->update(['activo' => false]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('documentos_requeridos_proceso', function (Blueprint $table): void {
            $table->dropColumn('origen_configuracion');
        });
    }
};
