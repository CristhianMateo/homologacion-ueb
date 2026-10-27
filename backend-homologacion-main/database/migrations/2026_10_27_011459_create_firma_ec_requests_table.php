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
        Schema::create('firma_ec_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('documento_id')->constrained('expediente_documentos')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('identity', 30);
            $table->char('original_hash', 64);
            $table->char('configuration_hash', 64);
            $table->string('remote_name', 100)->unique();
            $table->text('launch_url')->nullable();
            $table->string('status', 20)->default('pending');
            $table->string('error_code', 60)->nullable();
            $table->char('signed_hash', 64)->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['documento_id', 'user_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('firma_ec_requests');
    }
};
