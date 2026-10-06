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
        Schema::create('comparacion_asignatura_origen', function (Blueprint $table) {
            $table->foreignId('comparacion_id')->constrained('comparaciones_asignatura')->cascadeOnDelete();
            $table->foreignId('asignatura_id')->constrained('asignaturas_creditos')->restrictOnDelete();
            $table->primary(['comparacion_id', 'asignatura_id']);
        });
        DB::table('comparaciones_asignatura')->orderBy('id')->chunkById(200, function ($rows): void {
            DB::table('comparacion_asignatura_origen')->insert($rows->map(fn ($row): array => [
                'comparacion_id' => $row->id, 'asignatura_id' => $row->asignatura_origen_id,
            ])->all());
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('comparacion_asignatura_origen');
    }
};
