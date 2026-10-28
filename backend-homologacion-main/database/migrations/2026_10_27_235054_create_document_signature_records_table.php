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
        Schema::create('document_signature_records', function (Blueprint $table) {
            $table->id();
            $table->uuid('verification_id')->unique();
            $table->foreignId('expediente_documento_id')->unique()->constrained('expediente_documentos')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('titular', 500);
            $table->string('emisor', 1000);
            $table->text('serial');
            $table->string('huella_sha256', 64);
            $table->string('hash_sha256', 64);
            $table->string('estado', 60);
            $table->timestampTz('firmado_at');
            $table->json('reporte');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('document_signature_records');
    }
};
