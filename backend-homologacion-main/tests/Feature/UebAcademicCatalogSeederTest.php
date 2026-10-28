<?php

namespace Tests\Feature;

use App\Models\Carrera;
use App\Models\Facultad;
use App\Models\Modalidad;
use Database\Seeders\UebAcademicCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UebAcademicCatalogSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_loads_official_careers_with_their_academic_units_and_modalities(): void
    {
        $this->seed(UebAcademicCatalogSeeder::class);

        $this->assertDatabaseCount('facultades', 1);
        $this->assertDatabaseCount('carreras', 9);
        $this->assertDatabaseCount('modalidades', 3);
        $this->assertDatabaseCount('carrera_modalidad', 11);
        $administration = Carrera::where('nombre', 'Administración de Empresas')->firstOrFail();
        $this->assertSame('Facultad de Ciencias Administrativas, Gestión Empresarial e Informática', $administration->facultad->nombre);
        $this->assertSame(['En línea', 'Presencial'], $administration->modalidades()->orderBy('nombre')->pluck('nombre')->all());
        $this->assertSame('Híbrida', Carrera::where('nombre', 'Comunicación')->firstOrFail()->modalidades()->sole()->nombre);
        $this->assertSame('En línea', Carrera::where('nombre', 'Marketing Digital')->firstOrFail()->modalidades()->sole()->nombre);
        $this->assertSame('Presencial', Carrera::where('nombre', 'Software')->firstOrFail()->modalidades()->sole()->nombre);
    }

    public function test_repeated_loads_preserve_ids_disabled_records_and_custom_catalog_data(): void
    {
        $faculty = Facultad::create(['nombre' => 'Facultad de Ciencias Administrativas, Gestión Empresarial e Informática', 'activa' => false]);
        $career = Carrera::create(['nombre' => 'Software', 'activa' => false]);
        $modality = Modalidad::where('nombre', 'Presencial')->firstOrFail();
        $modality->update(['activa' => false]);
        $customModality = Modalidad::create(['nombre' => 'Modalidad histórica']);
        $career->modalidades()->attach($customModality);
        $customCareer = Carrera::create(['nombre' => '[DEMO] Carrera existente']);

        $this->seed(UebAcademicCatalogSeeder::class);
        $this->seed(UebAcademicCatalogSeeder::class);

        $this->assertDatabaseCount('facultades', 1);
        $this->assertDatabaseCount('carreras', 10);
        $this->assertDatabaseCount('modalidades', 4);
        $this->assertDatabaseCount('carrera_modalidad', 12);
        $this->assertSame($faculty->id, $career->refresh()->facultad_id);
        $this->assertFalse($career->activa);
        $this->assertFalse($faculty->refresh()->activa);
        $this->assertFalse($modality->refresh()->activa);
        $this->assertModelExists($customCareer);
        $this->assertDatabaseHas('carrera_modalidad', ['carrera_id' => $career->id, 'modalidad_id' => $customModality->id]);
    }
}
