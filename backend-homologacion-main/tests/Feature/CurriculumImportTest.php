<?php

namespace Tests\Feature;

use App\Models\MallaCurricular;
use Illuminate\Http\UploadedFile;
use Tests\Feature\Coordinator\CoordinatorWorkflowTestCase;

class CurriculumImportTest extends CoordinatorWorkflowTestCase
{
    private function curriculum(array $context, bool $foreign = false): MallaCurricular
    {
        return MallaCurricular::create(['nombre' => 'Malla CSV', 'tipo' => 'institucional', 'carrera_id' => $context[$foreign ? 'otherCareer' : 'career']->id, 'creador_id' => $context['coordinator']->id]);
    }

    private function csv(string $rows, string $separator = ';'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('asignaturas.csv', "\xEF\xBB\xBF".str_replace(';', $separator, "codigo_asignatura;nombre_asignatura;numero_creditos;nivel_ciclo\n".$rows));
    }

    public function test_preview_does_not_write_confirm_imports_and_retries_preserve_existing_subjects(): void
    {
        $c = $this->scenario();
        $m = $this->curriculum($c);
        $url = '/api/v1/coordinator/curricula/'.$m->id.'/subjects/import';
        $rows = "CSV-1;Programación I;4;primero\nCSV-2;Bases de Datos;4;segundo\n";
        $this->postJson($url, ['archivo' => $this->csv($rows), 'confirmar' => false])->assertOk()->assertJsonPath('data.nuevos', 2)->assertJsonPath('data.errores', 0);
        $this->assertSame(0, $m->asignaturas()->count());
        $this->postJson($url, ['archivo' => $this->csv($rows, ','), 'confirmar' => true])->assertOk()->assertJsonPath('data.confirmado', true);
        $this->assertSame(2, $m->asignaturas()->count());
        $this->postJson($url, ['archivo' => $this->csv($rows), 'confirmar' => true])->assertOk()->assertJsonPath('data.nuevos', 0)->assertJsonPath('data.existentes', 2);
        $this->assertSame(2, $m->asignaturas()->count());
        $this->postJson($url, ['archivo' => $this->csv("CSV-1;Cambio no permitido;5;primero\n"), 'confirmar' => true])->assertUnprocessable();
        $this->assertSame('Programación I', $m->asignaturas()->where('codigo_asignatura', 'CSV-1')->first()->nombre_asignatura);
    }

    public function test_errors_block_entire_import_and_foreign_curriculum_is_inaccessible(): void
    {
        $c = $this->scenario();
        $m = $this->curriculum($c);
        $url = '/api/v1/coordinator/curricula/'.$m->id.'/subjects/import';
        $rows = "CSV-1;Programación I;4;primero\nCSV-1;Duplicada;4;primero\nCSV-3;Incorrecta;-1;onceavo\n";
        $this->postJson($url, ['archivo' => $this->csv($rows), 'confirmar' => false])->assertOk()->assertJsonPath('data.errores', 2);
        $this->postJson($url, ['archivo' => $this->csv($rows), 'confirmar' => true])->assertUnprocessable();
        $this->assertSame(0, $m->asignaturas()->count());
        $foreign = $this->curriculum($c, true);
        $this->postJson('/api/v1/coordinator/curricula/'.$foreign->id.'/subjects/import', ['archivo' => $this->csv(''), 'confirmar' => true])->assertNotFound();
        $this->asUser($c['student']);
        $this->postJson($url, ['archivo' => $this->csv($rows), 'confirmar' => true])->assertForbidden();
    }

    public function test_csv_shape_empty_file_limits_and_template(): void
    {
        $c = $this->scenario();
        $m = $this->curriculum($c);
        $url = '/api/v1/coordinator/curricula/'.$m->id.'/subjects/import';
        $this->get('/api/v1/coordinator/curricula/subjects-template')->assertOk()->assertDownload('plantilla-asignaturas.csv');
        $this->postJson($url, ['archivo' => $this->csv(''), 'confirmar' => false])->assertUnprocessable();
        $this->postJson($url, ['archivo' => UploadedFile::fake()->createWithContent('mal.csv', 'otra,columna'), 'confirmar' => false])->assertUnprocessable();
        $this->postJson($url, ['archivo' => $this->csv("CODE;Nombre;4\n"), 'confirmar' => false])->assertOk()->assertJsonPath('data.errores', 1);
        $this->postJson($url, ['archivo' => $this->csv(str_repeat("CODE;Nombre;4;primero\n", 1001)), 'confirmar' => true])->assertUnprocessable();
        $this->assertSame(0, $m->asignaturas()->count());
    }
}
