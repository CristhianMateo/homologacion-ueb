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
     * San Miguel es una extensión; conserva su nombre en el catálogo de unidades académicas.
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

        $this->command?->info('Catálogo oficial UEB: 5 facultades, Extensión San Miguel, 26 carreras y 3 modalidades.');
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
            'Facultad de Jurisprudencia, Ciencias Sociales y Políticas' => [
                'Derecho' => ['Presencial'],
                'Sociología' => ['Presencial'],
            ],
            'Facultad de Ciencias de la Educación, Sociales, Filosóficas y Humanísticas' => [
                'Educación Básica' => ['Presencial'],
                'Educación Inicial' => ['Presencial'],
                'Pedagogía de los Idiomas Nacionales y Extranjeros' => ['Híbrida'],
                'Pedagogía de la Matemática y la Física' => ['Híbrida'],
                'Educación Intercultural Bilingüe' => ['En línea'],
                'Pedagogía de las Ciencias Experimentales – Informática' => ['En línea'],
            ],
            'Facultad de Ciencias Agropecuarias, Recursos Naturales y del Ambiente' => [
                'Agroindustrias' => ['Presencial'],
                'Agronomía' => ['Presencial'],
                'Medicina Veterinaria' => ['Presencial'],
            ],
            'Facultad de Ciencias de la Salud y del Ser Humano' => [
                'Enfermería' => ['Presencial'],
                'Ingeniería en Riesgos de Desastres' => ['Presencial'],
                'Psicología' => ['Presencial'],
                'Terapia Física' => ['Presencial'],
            ],
            'Extensión Universitaria de San Miguel' => [
                'Gestión del Talento Humano' => ['Presencial'],
                'Criminalística' => ['Híbrida'],
            ],
        ];
    }
}
