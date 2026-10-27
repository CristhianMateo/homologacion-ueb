<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('institutional_templates', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('carrera_id')->constrained('carreras')->restrictOnDelete();
            $t->string('tipo', 20);
            $t->string('tramite', 20);
            $t->unsignedInteger('version');
            $t->string('nombre', 150);
            $t->string('ruta');
            $t->string('sha256', 64);
            $t->json('variables');
            $t->foreignId('creado_por')->constrained('users')->restrictOnDelete();
            $t->foreignId('validado_por')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('previsualizado_at')->nullable();
            $t->foreignId('previsualizado_por')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('validado_at')->nullable();
            $t->string('referencia_institucional')->nullable();
            $t->timestamps();
            $t->unique(['carrera_id', 'tipo', 'tramite', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('institutional_templates');
    }
};
