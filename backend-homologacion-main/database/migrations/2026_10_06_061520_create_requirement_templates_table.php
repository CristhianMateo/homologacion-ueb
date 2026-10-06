<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('requirement_templates', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 150)->unique();
            $table->text('descripcion')->nullable();
            $table->boolean('obligatorio')->default(true);
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });
        foreach (['Documento de identidad', 'Certificado de calificaciones', 'Certificado de no impedimento', 'Plan de estudios', 'Sílabos certificados', 'Solicitud de homologación'] as $name) {
            DB::table('requirement_templates')->insert(['nombre' => $name, 'descripcion' => 'Presenta el documento completo y legible al coordinador para su revisión presencial.', 'obligatorio' => true, 'activo' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('requirement_templates');
    }
};
