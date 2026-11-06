<?php

namespace Database\Seeders;

use App\Models\MallaCurricular;
use App\Models\Solicitud;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class AdditionalPracticeCurriculaSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Las mallas de práctica solo se cargan en local/testing.');
        }

        $requests = Solicitud::query()->with('carrera')->get();
        if ($requests->isEmpty()) {
            throw new RuntimeException('Se necesita al menos una solicitud para vincular las mallas de práctica.');
        }

        [$curricula, $subjects] = DB::transaction(function () use ($requests): array {
            $createdCurricula = 0;
            $createdSubjects = 0;

            foreach ($requests->groupBy('carrera_id') as $careerRequests) {
                $request = $careerRequests->first();
                $career = $request->carrera;
                $catalogue = $this->catalogue($career->nombre);

                foreach ([2022, 2026] as $year) {
                    $curriculum = MallaCurricular::query()->firstOrCreate(
                        ['nombre' => '[DEMO] Plan '.$year.' - '.$career->nombre, 'tipo' => 'institucional', 'carrera_id' => $career->id],
                        ['creador_id' => $request->coordinador_id, 'activa' => true],
                    );
                    $createdCurricula += (int) $curriculum->wasRecentlyCreated;
                    $createdSubjects += $this->subjects($curriculum, $catalogue, 'DES-'.$year, (int) $career->numero_ciclos, false);
                }
            }

            foreach ($requests->unique('estudiante_id') as $request) {
                $originName = $request->carrera_origen ?: $request->carrera->nombre;
                $catalogue = $this->catalogue($originName);
                foreach ([2020, 2024] as $year) {
                    $curriculum = MallaCurricular::query()->firstOrCreate(
                        ['nombre' => '[DEMO] Origen '.$year.' - estudiante '.$request->estudiante_id, 'tipo' => 'origen', 'estudiante_id' => $request->estudiante_id],
                        ['creador_id' => $request->coordinador_id, 'activa' => true],
                    );
                    $createdCurricula += (int) $curriculum->wasRecentlyCreated;
                    $createdSubjects += $this->subjects($curriculum, $catalogue, 'ORI-'.$year, (int) $request->carrera->numero_ciclos, true);
                }
            }

            return [$createdCurricula, $createdSubjects];
        });

        $this->command?->info("Mallas de práctica: {$curricula} nuevas y {$subjects} materias nuevas. Los planes existentes se conservaron.");
    }

    /** @return list<array{string, int, int, list<string>}> */
    private function catalogue(string $careerName): array
    {
        if (str_contains(strtolower($careerName), 'software') || str_contains(strtolower($careerName), 'sistemas')) {
            return [
                ['Fundamentos de Programación', 4, 1, ['Algoritmos básicos', 'Estructuras de control']],
                ['Programación Orientada a Objetos', 4, 2, ['Clases y objetos', 'Herencia y composición']],
                ['Bases de Datos', 4, 2, ['Modelo relacional', 'Consultas SQL']],
                ['Ingeniería de Software', 4, 3, ['Requisitos', 'Diseño de soluciones']],
                ['Redes de Computadoras', 3, 3, ['Protocolos', 'Direccionamiento']],
                ['Estadística Aplicada', 3, 3, ['Probabilidad', 'Análisis de datos']],
            ];
        }

        return [
            ['Fundamentos de Contabilidad', 4, 1, ['Principios contables', 'Registro de operaciones']],
            ['Contabilidad General', 4, 2, ['Libro mayor', 'Estados financieros']],
            ['Contabilidad de Costos', 4, 2, ['Costos directos', 'Costos indirectos']],
            ['Auditoría Financiera', 4, 3, ['Planificación de auditoría', 'Evidencia']],
            ['Finanzas Corporativas', 3, 3, ['Flujos de caja', 'Valoración']],
            ['Estadística Aplicada', 3, 3, ['Probabilidad', 'Análisis de datos']],
        ];
    }

    /** @param list<array{string, int, int, list<string>}> $catalogue */
    private function subjects(MallaCurricular $curriculum, array $catalogue, string $codePrefix, int $maximumCycle, bool $origin): int
    {
        $created = 0;
        foreach ($catalogue as $index => [$name, $credits, $cycle, $topics]) {
            $subjectCredits = $origin && $index < 2 ? 2 : $credits;
            $subject = $curriculum->asignaturas()->firstOrCreate(
                ['codigo_asignatura' => 'DEMO-'.$codePrefix.'-'.($index + 1)],
                ['nombre_asignatura' => $name, 'numero_creditos' => $subjectCredits, 'nivel_ciclo' => min($cycle, $maximumCycle), 'hr_carga_horaria' => $subjectCredits * 40],
            );
            $created += (int) $subject->wasRecentlyCreated;
            foreach ($topics as $topicIndex => $topic) {
                $subject->temasSilabo()->firstOrCreate(['tema' => $topic], ['unidad_analitica' => 'Unidad '.($topicIndex + 1)]);
            }
        }

        return $created;
    }
}
