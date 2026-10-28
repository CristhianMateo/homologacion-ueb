<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $disk = Storage::disk('local');
        DB::table('user_signing_certificates')->orderBy('id')->each(function (object $certificate) use ($disk): void {
            if (preg_match('~^firmas/[0-9]+-[a-f0-9]{32}\.p12\.enc$~D', $certificate->ruta_archivo)) {
                if ($disk->exists($certificate->ruta_archivo) && ! $disk->delete($certificate->ruta_archivo)) {
                    throw new RuntimeException('No se pudo eliminar un certificado previamente almacenado.');
                }
            }
            DB::table('user_signing_certificates')->where('id', $certificate->id)->delete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Los certificados eliminados deliberadamente no se restauran.
    }
};
