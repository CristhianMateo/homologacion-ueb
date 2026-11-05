<?php

namespace Tests\Feature\Admin;

use App\Models\Role;
use App\Models\User;
use App\Notifications\AccountActivationNotification;
use App\Services\AccountActivationTokens;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_admin_routes_require_authentication_and_administrator_role(): void
    {
        $this->getJson('/api/v1/admin/users')->assertUnauthorized();

        foreach (['Estudiante', 'Coordinador'] as $role) {
            $this->authenticateAs($role);
            $this->getJson('/api/v1/admin/users')->assertForbidden()->assertExactJson([
                'success' => false,
                'message' => 'No tiene permisos para realizar esta acción.',
            ]);
        }
    }

    public function test_administrator_creates_a_user_atomically_with_creator_role_and_hashed_password(): void
    {
        Notification::fake();
        $admin = $this->authenticateAs('Administrador');
        $role = Role::query()->where('nombre', 'coordinador')->firstOrFail();

        $this->postJson('/api/v1/admin/users', $this->validPayload(['rol_id' => $role->id]))
            ->assertCreated()->assertJsonPath('success', true)->assertJsonPath('data.roles.0', 'coordinador');

        $created = User::query()->where('email', 'nuevo@ueb.edu.ec')->firstOrFail();
        $this->assertSame($admin->id, $created->creador_id);
        $this->assertTrue($created->cuenta_activa);
        $this->assertTrue($created->hasRole('Coordinador'));
        Notification::assertSentTo($created, AccountActivationNotification::class, fn ($notification): bool => app(AccountActivationTokens::class)->exists($created, $notification->token));
        $this->assertTrue($created->must_change_password);
        $this->assertNotSame('Password123!', $created->password);
    }

    public function test_user_creation_rejects_duplicate_identity_fields_and_unknown_role(): void
    {
        $this->authenticateAs('Administrador');
        $existing = User::factory()->create(['cedula' => '0911111111', 'email' => 'existing@example.com']);
        $role = Role::query()->where('nombre', 'estudiante')->firstOrFail();

        $this->postJson('/api/v1/admin/users', $this->validPayload(['cedula' => $existing->cedula, 'rol_id' => $role->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('cedula');
        $this->postJson('/api/v1/admin/users', $this->validPayload(['email' => $existing->email, 'rol_id' => $role->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson('/api/v1/admin/users', $this->validPayload(['rol_id' => 999999]))
            ->assertUnprocessable()->assertJsonValidationErrors('rol_id');
    }

    public function test_admin_can_search_filter_sort_and_paginate_users(): void
    {
        $this->authenticateAs('Administrador');
        $student = User::factory()->create(['nombres_completos' => 'Persona Buscable', 'cuenta_activa' => false]);
        $student->assignRole('Estudiante');

        $this->getJson('/api/v1/admin/users?search=Buscable&rol=estudiante&cuenta_activa=0&per_page=1')
            ->assertOk()->assertJsonPath('data.0.id', $student->id)
            ->assertJsonPath('meta.per_page', 1)->assertJsonPath('meta.total', 1);
    }

    public function test_admin_updates_profile_and_role_but_cannot_choose_a_password(): void
    {
        $this->authenticateAs('Administrador');
        $user = User::factory()->create(['password' => 'OldPassword123!']);
        $user->assignRole('Estudiante');
        $originalPassword = $user->password;

        $this->patchJson("/api/v1/admin/users/{$user->id}", ['nombres_completos' => 'Nombre actualizado'])
            ->assertOk()->assertJsonPath('data.nombres_completos', 'Nombre actualizado');
        $this->assertSame($originalPassword, $user->refresh()->password);

        $coordinatorRole = Role::query()->where('nombre', 'coordinador')->firstOrFail();
        $this->patchJson("/api/v1/admin/users/{$user->id}", [
            'password' => 'NewPassword123!',
            'rol_id' => $coordinatorRole->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->assertSame($originalPassword, $user->refresh()->password);
        $this->patchJson("/api/v1/admin/users/{$user->id}", ['rol_id' => $coordinatorRole->id, 'email' => 'promovido@ueb.edu.ec'])->assertOk()->assertJsonPath('data.roles.0', 'coordinador');
    }

    public function test_admin_can_deactivate_and_reactivate_a_user_and_deactivation_revokes_tokens(): void
    {
        $this->authenticateAs('Administrador');
        $user = User::factory()->create();
        $user->assignRole('Estudiante');
        $user->createToken('existing');

        $this->patchJson("/api/v1/admin/users/{$user->id}/status", ['cuenta_activa' => false])
            ->assertOk()->assertJsonPath('data.cuenta_activa', false);
        $this->assertFalse($user->refresh()->cuenta_activa);
        $this->assertSame(0, $user->tokens()->count());

        $this->patchJson("/api/v1/admin/users/{$user->id}/status", ['cuenta_activa' => true])
            ->assertOk()->assertJsonPath('data.cuenta_activa', true);
    }

    public function test_administrator_cannot_deactivate_or_remove_own_administrator_role(): void
    {
        $admin = $this->authenticateAs('Administrador');

        $this->patchJson("/api/v1/admin/users/{$admin->id}/status", ['cuenta_activa' => false])->assertStatus(409);

        $studentRole = Role::query()->where('nombre', 'estudiante')->firstOrFail();
        $this->patchJson("/api/v1/admin/users/{$admin->id}", ['rol_id' => $studentRole->id])->assertStatus(409);
        $this->assertTrue($admin->refresh()->hasRole('Administrador'));
    }

    public function test_unknown_role_filter_returns_422(): void
    {
        $this->authenticateAs('Administrador');

        $this->getJson('/api/v1/admin/users?rol=Inexistente')
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors(['rol' => 'El rol seleccionado no existe.']);
    }

    public function test_role_filter_uses_the_custom_role_source_of_truth(): void
    {
        $this->authenticateAs('Administrador');
        Role::query()->create(['nombre' => 'externo']);

        $this->getJson('/api/v1/admin/users?rol=externo')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);
    }

    public function test_coordinator_requires_exact_institutional_domain_on_creation_and_role_change(): void
    {
        Notification::fake();
        $this->authenticateAs('Administrador');
        $role = Role::query()->where('nombre', 'coordinador')->firstOrFail();
        foreach (['persona@gmail.com', 'persona@ueb.edu.ec.ejemplo.com', 'persona@sub.ueb.edu.ec'] as $email) {
            $this->postJson('/api/v1/admin/users', $this->validPayload(['rol_id' => $role->id, 'email' => $email]))
                ->assertUnprocessable()->assertJsonPath('errors.email.0', 'Para un coordinador, ingrese el correo institucional de la UEB terminado en @ueb.edu.ec.');
        }
        $user = User::factory()->create(['email' => 'persona@gmail.com']);
        $user->assignRole('estudiante');
        $this->patchJson("/api/v1/admin/users/{$user->id}", ['rol_id' => $role->id])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertTrue($user->refresh()->hasRole('estudiante'));
        Notification::assertNothingSent();
    }

    public function test_separate_names_are_saved_and_legacy_name_is_preserved_until_updated(): void
    {
        Notification::fake();
        $this->authenticateAs('Administrador');
        $role = Role::query()->where('nombre', 'estudiante')->firstOrFail();
        $payload = $this->validPayload(['rol_id' => $role->id, 'nombres' => ' Ana María ', 'apellidos' => ' Pérez Torres ']);
        unset($payload['nombres_completos']);
        $id = $this->postJson('/api/v1/admin/users', $payload)->assertCreated()
            ->assertJsonPath('data.nombres', 'Ana María')->assertJsonPath('data.apellidos', 'Pérez Torres')
            ->assertJsonPath('data.nombres_completos', 'Ana María Pérez Torres')->json('data.id');
        $this->assertDatabaseHas('users', ['id' => $id, 'nombres' => 'Ana María', 'apellidos' => 'Pérez Torres']);
        $legacy = User::factory()->create(['nombres_completos' => 'Nombre antiguo intacto']);
        $this->assertNull($legacy->nombres);
        $this->assertSame('Nombre antiguo intacto', $legacy->nombres_completos);
        $this->patchJson("/api/v1/admin/users/{$legacy->id}", ['nombres' => 'Luis', 'apellidos' => 'Vega'])
            ->assertOk()->assertJsonPath('data.nombres_completos', 'Luis Vega');
        $this->patchJson("/api/v1/admin/users/{$legacy->id}", ['nombres' => 'Luis', 'apellidos' => ''])
            ->assertUnprocessable()->assertJsonValidationErrors('apellidos');
    }

    public function test_editing_coordinator_rejects_personal_email_and_sorts_users_by_surname(): void
    {
        $this->authenticateAs('Administrador');
        $coordinator = User::factory()->create(['email' => 'coordinador@ueb.edu.ec']);
        $coordinator->assignRole('coordinador');
        $this->patchJson("/api/v1/admin/users/{$coordinator->id}", ['email' => 'personal@gmail.com'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertSame('coordinador@ueb.edu.ec', $coordinator->refresh()->email);
        $first = User::factory()->create(['nombres' => 'Zoe', 'apellidos' => 'Acosta']);
        User::factory()->create(['nombres' => 'Ana', 'apellidos' => 'Vega']);
        $this->getJson('/api/v1/admin/users?order_by=apellidos&direction=asc')
            ->assertOk()->assertJsonPath('data.0.id', $first->id);
    }

    private function authenticateAs(string $role): User
    {
        $this->seed(RoleSeeder::class);
        $user = User::factory()->create();
        $user->assignRole($role);
        $this->withToken($user->createToken('test')->plainTextToken);

        return $user;
    }

    /** @param array<string, mixed> $overrides */
    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'tipo_identificacion' => 'cedula',
            'nombres_completos' => 'Usuario Nuevo',
            'cedula' => '0922222229',
            'email' => 'nuevo@ueb.edu.ec',
            'numero_celular' => '0992222222',
        ], $overrides);
    }
}
