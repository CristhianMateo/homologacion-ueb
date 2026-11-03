<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_registers', function (Blueprint $table): void {
            $table->string('email')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('student_registers')->whereNull('email')->exists()) {
            throw new RuntimeException('Complete los correos pendientes del padrón antes de revertir esta migración.');
        }
        Schema::table('student_registers', function (Blueprint $table): void {
            $table->string('email')->nullable(false)->change();
        });
    }
};
