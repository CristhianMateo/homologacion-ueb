<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_grade_sheets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_register_id')->constrained('student_registers')->restrictOnDelete();
            $table->foreignId('malla_curricular_id')->constrained('mallas_curriculares')->restrictOnDelete();
            $table->unsignedSmallInteger('ciclo');
            $table->json('notas');
            $table->unsignedInteger('version')->default(1);
            $table->timestamp('completado_at')->nullable();
            $table->foreignId('registrado_por_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['student_register_id', 'malla_curricular_id', 'ciclo'], 'academic_grades_student_curriculum_cycle');
        });
        Schema::create('academic_grade_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('academic_grade_sheet_id')->constrained()->restrictOnDelete();
            $table->foreignId('usuario_id')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->json('notas');
            $table->boolean('completado');
            $table->string('motivo', 1000)->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('academic_grade_revisions');
        Schema::dropIfExists('academic_grade_sheets');
    }
};
