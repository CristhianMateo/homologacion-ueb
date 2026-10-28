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
        Schema::create('user_signing_certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->string('ruta_archivo');
            $table->string('titular', 500);
            $table->string('emisor', 1000);
            $table->text('serial');
            $table->string('huella_sha256', 64);
            $table->timestampTz('valido_desde');
            $table->timestampTz('valido_hasta');
            $table->timestampTz('registrado_at');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_signing_certificates');
    }
};
