<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('solicitudes', fn (Blueprint $t) => $t->boolean('documentacion_versionada')->default(false));
        Schema::table('expediente_documentos', function (Blueprint $t): void {
            $t->unsignedBigInteger('expediente_id')->nullable()->change();
            $t->foreignId('solicitud_id')->nullable()->constrained('solicitudes')->restrictOnDelete();
            $t->foreignId('plantilla_id')->nullable()->constrained('institutional_templates')->restrictOnDelete();
        });
        DB::table('estados_solicitud')->insertOrIgnore(['nombre' => 'informe_pendiente_firma', 'created_at' => now(), 'updated_at' => now()]);
        DB::statement('UPDATE expediente_documentos d SET solicitud_id = e.solicitud_id FROM decanato_expedientes e WHERE e.id = d.expediente_id');
        Schema::table('expediente_documentos', fn (Blueprint $t) => $t->unique(['solicitud_id', 'tipo', 'version']));
    }

    public function down(): void
    {
        if (DB::table('expediente_documentos')->whereNull('expediente_id')->exists()) {
            throw new RuntimeException('Hay documentos de Reconocimiento. Conserve los datos y use una migración correctiva.');
        }
        Schema::table('solicitudes', fn (Blueprint $t) => $t->dropColumn('documentacion_versionada'));
        Schema::table('expediente_documentos', function (Blueprint $t): void {
            $t->dropUnique(['solicitud_id', 'tipo', 'version']);
            $t->dropConstrainedForeignId('solicitud_id');
            $t->dropConstrainedForeignId('plantilla_id');
            $t->unsignedBigInteger('expediente_id')->nullable(false)->change();
        });
    }
};
