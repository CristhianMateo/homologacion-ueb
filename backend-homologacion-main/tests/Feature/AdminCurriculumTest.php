<?php

namespace Tests\Feature;

use App\Models\Facultad;
use App\Models\MallaCurricular;
use App\Models\Modalidad;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Feature\Coordinator\CoordinatorWorkflowTestCase;

class AdminCurriculumTest extends CoordinatorWorkflowTestCase
{
    private function administration(): array
    {
        $context = $this->scenario();
        $faculty = Facultad::create(['nombre' => 'Administración', 'activa' => true]);
        $otherFaculty = Facultad::create(['nombre' => 'Ingeniería', 'activa' => true]);
        $modality = Modalidad::create(['nombre' => 'Modalidad de prueba', 'activa' => true]);
        $otherModality = Modalidad::create(['nombre' => 'Otra modalidad de prueba', 'activa' => true]);
        $context['career']->update(['facultad_id' => $faculty->id, 'numero_ciclos' => 8]);
        $context['otherCareer']->update(['facultad_id' => $otherFaculty->id]);
        $context['career']->modalidades()->attach($modality);
        $context['otherCareer']->modalidades()->attach($otherModality);
        $admin = User::factory()->create();
        $admin->assignRole('administrador');
        $this->asUser($admin);

        return [...$context, ...compact('faculty', 'otherFaculty', 'modality', 'otherModality', 'admin')];
    }

    private function payload(array $context, bool $other = false): array
    {
        return [
            'nombre' => 'Malla institucional 2026', 'tipo' => 'institucional', 'activa' => true,
            'facultad_id' => $context[$other ? 'otherFaculty' : 'faculty']->id,
            'carrera_id' => $context[$other ? 'otherCareer' : 'career']->id,
            'modalidad_id' => $context[$other ? 'otherModality' : 'modality']->id,
        ];
    }

    public function test_admin_creates_and_filters_curricula_across_faculties_without_career_assignments(): void
    {
        $context = $this->administration();
        $first = $this->postJson('/api/v1/admin/curricula', $this->payload($context))
            ->assertCreated()->assertJsonPath('data.modalidad.id', $context['modality']->id)
            ->assertJsonPath('data.carrera.facultad.id', $context['faculty']->id)->json('data.id');
        $second = $this->postJson('/api/v1/admin/curricula', $this->payload($context, true))->assertCreated()->json('data.id');

        $this->assertDatabaseHas('mallas_curriculares', ['id' => $second, 'creador_id' => $context['admin']->id, 'modalidad_id' => $context['otherModality']->id]);
        $this->getJson('/api/v1/admin/curricula')->assertOk()->assertJsonPath('meta.total', 2);
        $this->getJson('/api/v1/admin/curricula?facultad_id='.$context['faculty']->id)->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $first);
        $this->getJson('/api/v1/admin/curricula?carrera='.$context['otherCareer']->id.'&modalidad_id='.$context['otherModality']->id)
            ->assertOk()->assertJsonPath('data.0.id', $second)->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/admin/curricula?carrera='.$context['career']->id.'&modalidad_id='.$context['otherModality']->id)
            ->assertOk()->assertJsonPath('meta.total', 0);
        $this->patchJson('/api/v1/admin/curricula/'.$second.'/status', ['activa' => false])->assertOk()->assertJsonPath('data.activa', false);
        $this->getJson('/api/v1/admin/curricula?activa=0')->assertOk()->assertJsonPath('meta.total', 1);
    }

    #[TestWith(['faculty', 'carrera_id'])]
    #[TestWith(['modality', 'modalidad_id'])]
    #[TestWith(['inactive_faculty', 'facultad_id'])]
    #[TestWith(['inactive_career', 'carrera_id'])]
    #[TestWith(['inactive_modality', 'modalidad_id'])]
    #[TestWith(['missing_modality', 'modalidad_id'])]
    public function test_invalid_academic_selection_returns_422_without_creating_curriculum(string $case, string $field): void
    {
        $context = $this->administration();
        $body = $this->payload($context);
        if ($case === 'faculty') {
            $body['facultad_id'] = $context['otherFaculty']->id;
        } elseif ($case === 'modality') {
            $body['modalidad_id'] = $context['otherModality']->id;
        } elseif ($case === 'inactive_faculty') {
            $context['faculty']->update(['activa' => false]);
        } elseif ($case === 'inactive_career') {
            $context['career']->update(['activa' => false]);
        } elseif ($case === 'inactive_modality') {
            $context['modality']->update(['activa' => false]);
        } else {
            unset($body['modalidad_id']);
        }

        $this->postJson('/api/v1/admin/curricula', $body)->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertDatabaseCount('mallas_curriculares', 0);
    }

    public function test_admin_imports_subjects_with_preview_confirmation_and_duplicate_protection(): void
    {
        $context = $this->administration();
        $id = $this->postJson('/api/v1/admin/curricula', $this->payload($context, true))->assertCreated()->json('data.id');
        $csv = fn () => UploadedFile::fake()->createWithContent('malla.csv', "codigo_asignatura;nombre_asignatura;numero_creditos;nivel_ciclo\nADM-1;Contabilidad;4;1\n");
        $url = '/api/v1/admin/curricula/'.$id.'/subjects/import';

        $this->get('/api/v1/admin/curricula/subjects-template')->assertOk()->assertDownload('plantilla-asignaturas.csv');
        $this->postJson($url, ['archivo' => $csv(), 'confirmar' => false])->assertOk()->assertJsonPath('data.nuevos', 1);
        $this->assertDatabaseCount('asignaturas_creditos', 0);
        $this->postJson($url, ['archivo' => $csv(), 'confirmar' => true])->assertOk()->assertJsonPath('data.confirmado', true);
        $this->postJson($url, ['archivo' => $csv(), 'confirmar' => true])->assertOk()->assertJsonPath('data.existentes', 1)->assertJsonPath('data.nuevos', 0);
        $this->assertDatabaseCount('asignaturas_creditos', 1);
        $this->getJson('/api/v1/admin/curricula/'.$id)->assertOk()->assertJsonPath('data.asignaturas.0.nivel_ciclo', 1);
    }

    public function test_admin_manual_subjects_validate_career_cycle_limit_and_duplicate_codes(): void
    {
        $context = $this->administration();
        $id = $this->postJson('/api/v1/admin/curricula', $this->payload($context))->assertCreated()->json('data.id');
        $body = ['codigo_asignatura' => 'ADM-2', 'nombre_asignatura' => 'Matemática', 'numero_creditos' => 4, 'nivel_ciclo' => '9'];
        $url = '/api/v1/admin/curricula/'.$id.'/subjects';

        $this->postJson($url, $body)->assertUnprocessable()->assertJsonValidationErrors('nivel_ciclo');
        $this->postJson($url, [...$body, 'nivel_ciclo' => '8'])->assertCreated();
        $this->postJson($url, [...$body, 'nivel_ciclo' => '8'])->assertConflict();
        $this->assertDatabaseCount('asignaturas_creditos', 1);
    }

    #[TestWith(['coordinador'])]
    #[TestWith(['estudiante'])]
    #[TestWith(['secretaria'])]
    #[TestWith(['decano'])]
    public function test_non_admin_roles_cannot_access_admin_curriculum_routes(string $role): void
    {
        $context = $this->administration();
        $id = $this->postJson('/api/v1/admin/curricula', $this->payload($context))->assertCreated()->json('data.id');
        $user = User::factory()->create();
        $user->assignRole($role);
        $this->asUser($user);

        $this->getJson('/api/v1/admin/curricula')->assertForbidden();
        $this->getJson('/api/v1/admin/curricula/'.$id)->assertForbidden();
        $this->postJson('/api/v1/admin/curricula', $this->payload($context))->assertForbidden();
        $this->postJson('/api/v1/admin/curricula/'.$id.'/subjects/import', [])->assertForbidden();
    }

    public function test_admin_created_curricula_remain_scoped_to_assigned_careers_for_coordinators(): void
    {
        $context = $this->administration();
        $id = $this->postJson('/api/v1/admin/curricula', $this->payload($context, true))->assertCreated()->json('data.id');

        $this->asUser($context['coordinator']);
        $this->getJson('/api/v1/coordinator/curricula/'.$id)->assertNotFound();
        $this->getJson('/api/v1/coordinator/curricula')->assertOk()->assertJsonPath('meta.total', 0);
        $this->asUser($context['otherCoordinator']);
        $this->getJson('/api/v1/coordinator/curricula/'.$id)->assertOk()->assertJsonPath('data.modalidad.id', $context['otherModality']->id);
        $this->getJson('/api/v1/admin/curricula/'.$id)->assertForbidden();
    }

    public function test_admin_catalog_does_not_expose_or_create_student_origin_curricula(): void
    {
        $context = $this->administration();
        $origin = MallaCurricular::create(['nombre' => 'Origen privado', 'tipo' => 'origen', 'estudiante_id' => $context['student']->id, 'creador_id' => $context['coordinator']->id]);

        $this->getJson('/api/v1/admin/curricula/'.$origin->id)->assertNotFound();
        $this->postJson('/api/v1/admin/curricula', [...$this->payload($context), 'tipo' => 'origen', 'estudiante_id' => $context['student']->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['tipo', 'estudiante_id']);
        $this->assertDatabaseCount('mallas_curriculares', 1);
    }
}
