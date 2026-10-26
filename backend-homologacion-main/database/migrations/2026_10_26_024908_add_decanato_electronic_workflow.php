<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('roles')->insertOrIgnore(['nombre' => 'decano', 'created_at' => now(), 'updated_at' => now()]);
        foreach (['informe_pendiente_firma', 'informe_enviado', 'informe_recibido', 'resolucion_borrador', 'resolucion_enviada', 'resolucion_devuelta', 'resolucion_firmada'] as $state) {
            DB::table('estados_solicitud')->insertOrIgnore(['nombre' => 'decanato_'.$state, 'created_at' => now(), 'updated_at' => now()]);
        }
        Schema::create('decano_facultades', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('decano_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('facultad_id')->constrained('facultades')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['decano_id', 'facultad_id']);
        });
        Schema::table('solicitudes', function (Blueprint $table): void {
            $table->boolean('circuito_electronico')->default(false);
        });
        Schema::create('decanato_expedientes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('solicitud_id')->unique()->constrained('solicitudes')->restrictOnDelete();
            $table->foreignId('facultad_id')->constrained('facultades')->restrictOnDelete();
            $table->foreignId('secretaria_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('decano_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('estado', 40)->default('informe_pendiente_firma');
            $table->timestamp('informe_enviado_at')->nullable();
            $table->timestamp('informe_recibido_at')->nullable();
            $table->string('consejo_resultado', 20)->nullable();
            $table->date('consejo_fecha')->nullable();
            $table->string('consejo_referencia', 255)->nullable();
            $table->timestamp('remision_final_at')->nullable();
            $table->timestamp('coordinador_recibido_at')->nullable();
            $table->timestamps();
        });
        Schema::create('expediente_documentos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('expediente_id')->constrained('decanato_expedientes')->restrictOnDelete();
            $table->string('tipo', 20);
            $table->unsignedInteger('version');
            $table->json('contenido')->nullable();
            $table->string('ruta_pdf')->nullable();
            $table->string('sha256', 64)->nullable();
            $table->string('ruta_firmado')->nullable();
            $table->string('firma_sha256', 64)->nullable();
            $table->foreignId('autor_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('remitido_at')->nullable();
            $table->foreignId('firmante_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('firma_verificada_at')->nullable();
            $table->json('firma_evidencia')->nullable();
            $table->timestamps();
            $table->unique(['expediente_id', 'tipo', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expediente_documentos');
        Schema::dropIfExists('decanato_expedientes');
        Schema::table('solicitudes', fn (Blueprint $table) => $table->dropColumn('circuito_electronico'));
        Schema::dropIfExists('decano_facultades');
        // Los roles y estados permanecen para no borrar asignaciones o referencias históricas.
    }
};
