<?php

namespace Database\Seeders;

use App\Models\Carrera;
use App\Models\Facultad;
use App\Models\Modalidad;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class UebAcademicCatalogSeeder extends Seeder
{
    /**
     * Oferta de pregrado consultada el 2026-10-23:
     * https://ueb.edu.ec/pregrado?mode=presencial
     * https://ueb.edu.ec/pregrado?mode=hibrida
     * https://ueb.edu.ec/pregrado?mode=online
     * Catálogo inicial limitado a Ciencias Administrativas, Gestión Empresarial e Informática.
     * Las demás facultades y carreras se registran desde Administración.
     */
    public function run(): void
    {
        DB::transaction(function (): void {
            $modalities = [];
            foreach (['Presencial', 'Híbrida', 'En línea'] as $name) {
                $modalities[$name] = Modalidad::firstOrCreate(['nombre' => $name], ['activa' => true])->id;
            }

            foreach ($this->catalog() as $facultyName => $careers) {
                $faculty = Facultad::firstOrCreate(['nombre' => $facultyName], ['activa' => true]);
                foreach ($careers as $careerName => $modalityNames) {
                    $career = Carrera::updateOrCreate(['nombre' => $careerName], ['facultad_id' => $faculty->id]);
                    $career->modalidades()->syncWithoutDetaching(array_map(fn (string $name): int => $modalities[$name], $modalityNames));
                }
            }
        });

        $this->command?->info('Catálogo inicial UEB: Ciencias Administrativas, Gestión Empresarial e Informática, 9 carreras y 3 modalidades.');
    }

    /** @return array<string, array<string, list<string>>> */
    private function catalog(): array
    {
        return [
            'Facultad de Ciencias Administrativas, Gestión Empresarial e Informática' => [
                'Administración de Empresas' => ['Presencial', 'En línea'],
                'Contabilidad y Auditoría' => ['Presencial', 'En línea'],
                'Mercadotecnia' => ['Presencial'],
                'Software' => ['Presencial'],
                'Tecnologías de la Información' => ['Presencial'],
                'Comunicación' => ['Híbrida'],
                'Turismo y Hotelería' => ['Híbrida'],
                'Emprendimiento e Innovación Social' => ['En línea'],
                'Marketing Digital' => ['En línea'],
            ],
        ];
    }
}
