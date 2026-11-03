<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::transaction(function (): void {
            $facultyId = DB::table('facultades')
                ->where('nombre', 'Facultad de Ciencias Administrativas, Gestión Empresarial e Informática')
                ->value('id');

            if ($facultyId === null) {
                return;
            }

            $careers = DB::table('carreras')
                ->where(fn ($query) => $query->where('facultad_id', '!=', $facultyId)->orWhereNull('facultad_id'))
                ->orderBy('id')->lockForUpdate()->get(['id']);

            foreach ($careers as $career) {
                $used = DB::table('antecedentes_academicos')->where('carrera_origen_id', $career->id)->exists();
                foreach (['coordinador_carreras', 'secretaria_carreras', 'student_registers', 'solicitudes', 'mallas_curriculares', 'documentos_requeridos_proceso', 'institutional_templates'] as $table) {
                    if (DB::table($table)->where('carrera_id', $career->id)->exists()) {
                        $used = true;
                        break;
                    }
                }

                if ($used) {
                    DB::table('carreras')->where('id', $career->id)->update(['activa' => false, 'updated_at' => now()]);
                } else {
                    DB::table('carreras')->where('id', $career->id)->delete();
                }
            }

            foreach (DB::table('facultades')->where('id', '!=', $facultyId)->orderBy('id')->lockForUpdate()->get(['id']) as $faculty) {
                $used = DB::table('carreras')->where('facultad_id', $faculty->id)->exists()
                    || DB::table('decano_facultades')->where('facultad_id', $faculty->id)->exists()
                    || DB::table('decanato_expedientes')->where('facultad_id', $faculty->id)->exists();

                if ($used) {
                    DB::table('facultades')->where('id', $faculty->id)->update(['activa' => false, 'updated_at' => now()]);
                } else {
                    DB::table('facultades')->where('id', $faculty->id)->delete();
                }
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // La limpieza no restaura registros eliminados ni reactiva catálogos con historial.
    }
};
