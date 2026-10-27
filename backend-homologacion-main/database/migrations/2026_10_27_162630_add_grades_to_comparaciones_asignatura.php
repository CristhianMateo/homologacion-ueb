<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('comparaciones_asignatura', function (Blueprint $table) {
            $table->decimal('calificacion_origen', 4, 2)->nullable();
            $table->decimal('calificacion_destino', 4, 2)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('comparaciones_asignatura', function (Blueprint $table) {
            $table->dropColumn(['calificacion_origen', 'calificacion_destino']);
        });
    }
};
