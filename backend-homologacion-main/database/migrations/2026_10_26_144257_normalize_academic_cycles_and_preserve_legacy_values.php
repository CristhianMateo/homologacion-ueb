<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('asignaturas_creditos', function (Blueprint $table): void {
            $table->string('nivel_ciclo_anterior')->nullable();
        });
        DB::statement('ALTER TABLE asignaturas_creditos DROP CONSTRAINT IF EXISTS asignaturas_creditos_nivel_ciclo_check');
        DB::statement('UPDATE asignaturas_creditos SET nivel_ciclo_anterior = nivel_ciclo');
        foreach (['primero', 'segundo', 'tercero', 'cuarto', 'quinto', 'sexto', 'septimo', 'octavo', 'noveno', 'decimo'] as $index => $name) {
            DB::table('asignaturas_creditos')->where('nivel_ciclo', $name)->update(['nivel_ciclo' => (string) ($index + 1)]);
        }
        DB::statement('ALTER TABLE asignaturas_creditos ALTER COLUMN nivel_ciclo TYPE SMALLINT USING nivel_ciclo::smallint');
        DB::statement('ALTER TABLE asignaturas_creditos ADD CONSTRAINT asignaturas_creditos_nivel_ciclo_check CHECK (nivel_ciclo BETWEEN 1 AND 10)');
        foreach (['antecedentes_academicos', 'student_registers', 'solicitudes'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->unsignedSmallInteger('ciclo_academico')->nullable()->index();
            });
        }
        $names = ['Primer', 'Segundo', 'Tercer', 'Cuarto', 'Quinto', 'Sexto', 'Séptimo', 'Octavo', 'Noveno', 'Décimo'];
        foreach ($names as $index => $name) {
            DB::table('antecedentes_academicos')->where('periodo_cursado', $name.' ciclo / semestre')->update(['ciclo_academico' => $index + 1]);
        }
        DB::statement('UPDATE solicitudes s SET ciclo_academico = a.ciclo_academico FROM antecedentes_academicos a WHERE a.id = (SELECT max(b.id) FROM antecedentes_academicos b WHERE b.estudiante_id = s.estudiante_id)');
        DB::statement('UPDATE student_registers r SET ciclo_academico = a.ciclo_academico FROM antecedentes_academicos a WHERE a.id = (SELECT max(b.id) FROM antecedentes_academicos b WHERE b.estudiante_id = r.user_id)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE asignaturas_creditos DROP CONSTRAINT IF EXISTS asignaturas_creditos_nivel_ciclo_check');
        DB::statement('ALTER TABLE asignaturas_creditos ALTER COLUMN nivel_ciclo TYPE VARCHAR(255) USING nivel_ciclo::text');
        foreach (['primero', 'segundo', 'tercero', 'cuarto', 'quinto', 'sexto', 'septimo', 'octavo', 'noveno', 'decimo'] as $index => $name) {
            DB::table('asignaturas_creditos')->where('nivel_ciclo', (string) ($index + 1))->update(['nivel_ciclo' => $name]);
        }
        DB::statement('ALTER TABLE asignaturas_creditos ADD CONSTRAINT asignaturas_creditos_nivel_ciclo_check CHECK (nivel_ciclo IN (\'primero\',\'segundo\',\'tercero\',\'cuarto\',\'quinto\',\'sexto\',\'septimo\',\'octavo\',\'noveno\',\'decimo\'))');
        Schema::table('asignaturas_creditos', fn (Blueprint $table) => $table->dropColumn('nivel_ciclo_anterior'));
        foreach (['antecedentes_academicos', 'student_registers', 'solicitudes'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('ciclo_academico'));
        }
    }
};
