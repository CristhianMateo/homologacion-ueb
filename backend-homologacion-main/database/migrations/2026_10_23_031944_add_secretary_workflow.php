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
        DB::table('roles')->insertOrIgnore(['nombre' => 'secretaria', 'created_at' => now(), 'updated_at' => now()]);
        foreach (['en_recepcion', 'pendiente_entrega', 'cerrado'] as $state) {
            DB::table('estados_solicitud')->insertOrIgnore(['nombre' => $state, 'created_at' => now(), 'updated_at' => now()]);
        }
        Schema::create('secretaria_carreras', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('secretaria_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('carrera_id')->constrained('carreras')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['secretaria_id', 'carrera_id']);
        });
        Schema::create('student_registers', function (Blueprint $table): void {
            $table->id();
            $table->string('tipo_identificacion', 20);
            $table->string('cedula', 20)->unique();
            $table->string('nombres', 120);
            $table->string('apellidos', 120);
            $table->string('email')->unique();
            $table->string('numero_celular', 10)->nullable();
            $table->foreignId('carrera_id')->constrained('carreras')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('importado_por_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
        Schema::create('student_imports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('usuario_id')->constrained('users')->restrictOnDelete();
            $table->json('filas');
            $table->timestamp('confirmado_at')->nullable();
            $table->timestamp('expires_at');
            $table->json('resultado')->nullable();
            $table->timestamps();
        });
        Schema::table('solicitudes', function (Blueprint $table): void {
            $table->foreignId('secretaria_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('remitido_at')->nullable();
            $table->timestamp('cerrado_at')->nullable();
        });
        Schema::table('resoluciones_solicitud', function (Blueprint $table): void {
            $table->foreignId('registrado_por_id')->nullable()->constrained('users')->restrictOnDelete();
        });
        Schema::create('movimientos_expediente', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('solicitud_id')->constrained('solicitudes')->restrictOnDelete();
            $table->foreignId('usuario_id')->constrained('users')->restrictOnDelete();
            $table->string('tipo', 40);
            $table->text('observacion');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('movimientos_expediente');
        Schema::table('resoluciones_solicitud', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('registrado_por_id');
        });
        Schema::table('solicitudes', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('secretaria_id');
            $table->dropColumn(['remitido_at', 'cerrado_at']);
        });
        Schema::dropIfExists('student_imports');
        Schema::dropIfExists('student_registers');
        Schema::dropIfExists('secretaria_carreras');
    }
};
