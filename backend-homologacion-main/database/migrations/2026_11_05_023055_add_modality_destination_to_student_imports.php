<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_registers', function (Blueprint $table): void {
            $table->foreignId('modalidad_id')->nullable()->constrained('modalidades')->restrictOnDelete();
        });
        Schema::table('student_imports', function (Blueprint $table): void {
            $table->json('destino')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('student_imports', function (Blueprint $table): void {
            $table->dropColumn('destino');
        });
        Schema::table('student_registers', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('modalidad_id');
        });
    }
};
