<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expediente_documentos', function (Blueprint $table): void {
            $table->timestamp('demostracion_autorizada_at')->nullable();
            $table->foreignId('demostracion_usuario_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('demostracion_sha256', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('expediente_documentos', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('demostracion_usuario_id');
            $table->dropColumn(['demostracion_autorizada_at', 'demostracion_sha256']);
        });
    }
};
