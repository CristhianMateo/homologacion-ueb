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

        $this->assertDatabaseCount('facultades', 6);
        $this->assertDatabaseCount('carreras', 26);
        $this->assertDatabaseCount('modalidades', 3);
        $this->assertDatabaseCount('carrera_modalidad', 28);
        $administration = Carrera::where('nombre', 'Administración de Empresas')->firstOrFail();
        $this->assertSame('Facultad de Ciencias Administrativas, Gestión Empresarial e Informática', $administration->facultad->nombre);
        $this->assertSame(['En línea', 'Presencial'], $administration->modalidades()->orderBy('nombre')->pluck('nombre')->all());
        $criminalistics = Carrera::where('nombre', 'Criminalística')->firstOrFail();
        $this->assertSame('Extensión Universitaria de San Miguel', $criminalistics->facultad->nombre);
        $this->assertSame('Híbrida', $criminalistics->modalidades()->sole()->nombre);
        $this->assertSame('En línea', Carrera::where('nombre', 'Educación Intercultural Bilingüe')->firstOrFail()->modalidades()->sole()->nombre);
        $this->assertSame('Presencial', Carrera::where('nombre', 'Enfermería')->firstOrFail()->modalidades()->sole()->nombre);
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

        $this->assertDatabaseCount('facultades', 6);
        $this->assertDatabaseCount('carreras', 27);
        $this->assertDatabaseCount('modalidades', 4);
        $this->assertDatabaseCount('carrera_modalidad', 29);
        $this->assertSame($faculty->id, $career->refresh()->facultad_id);
        $this->assertFalse($career->activa);
        $this->assertFalse($faculty->refresh()->activa);
        $this->assertFalse($modality->refresh()->activa);
        $this->assertModelExists($customCareer);
        $this->assertDatabaseHas('carrera_modalidad', ['carrera_id' => $career->id, 'modalidad_id' => $customModality->id]);
    }
}
