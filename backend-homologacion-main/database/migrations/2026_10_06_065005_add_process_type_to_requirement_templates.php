<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('requirement_templates', function (Blueprint $table) {
            $table->string('tipo_tramite', 30)->nullable();
            $table->dropUnique(['nombre']);
            $table->unique(['tipo_tramite', 'nombre']);
        });
    }

    public function down(): void
    {
        Schema::table('requirement_templates', function (Blueprint $table) {
            $table->dropUnique(['tipo_tramite', 'nombre']);
            $table->dropColumn('tipo_tramite');
        });
    }
};
