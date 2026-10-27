<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Notifications\AccountActivationNotification;
use App\Services\UserService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class AccountActivationTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_invitation_sets_a_personal_password_and_cannot_be_reused(): void
    {
        Notification::fake();
        $this->seed(RoleSeeder::class);
        $admin = User::factory()->create();
        $user = app(UserService::class)->create(['nombres_completos' => 'Ana Pérez', 'tipo_identificacion' => 'pasaporte', 'cedula' => 'ACTIV001', 'email' => 'activation@example.test', 'rol_id' => Role::where('nombre', 'estudiante')->value('id')], $admin);
        $this->assertFalse(Hash::check($user->cedula, $user->password));
        $token = '';
        Notification::assertSentTo($user, AccountActivationNotification::class, function ($notification) use (&$token, $user): bool {
            $token = $notification->token;
            $this->assertTrue(Password::tokenExists($user, $token));
            $this->assertStringContainsString('restablecer-contrasena?', $notification->toMail($user)->actionUrl);

            return true;
        });
        $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => $user->cedula])->assertUnauthorized();
        $payload = ['email' => $user->email, 'token' => $token, 'password' => 'Personal2026!', 'password_confirmation' => 'Personal2026!'];
        $this->postJson('/api/v1/reset-password', $payload)->assertOk();
        $this->postJson('/api/v1/reset-password', $payload)->assertUnprocessable();
        $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'Personal2026!'])->assertOk()->assertJsonPath('user.must_change_password', false);
    }

    public function test_resending_revokes_previous_link_and_expiry_is_enforced(): void
    {
        Notification::fake();
        $this->seed(RoleSeeder::class);
        $creator = User::factory()->create();
        $user = app(UserService::class)->create(['nombres_completos' => 'Ana Pérez', 'tipo_identificacion' => 'pasaporte', 'cedula' => 'ACTIV002', 'email' => 'expired@example.test', 'rol_id' => Role::where('nombre', 'estudiante')->value('id')], $creator);
        $old = Notification::sent($user, AccountActivationNotification::class)->last()->token;
        $this->assertTrue(app(UserService::class)->resendCredentials($user, $creator));
        $new = Notification::sent($user, AccountActivationNotification::class)->last()->token;
        $this->assertFalse(Password::tokenExists($user, $old));
        $this->assertTrue(Password::tokenExists($user, $new));
        $this->travel(61)->minutes();
        $this->postJson('/api/v1/reset-password', ['email' => $user->email, 'token' => $new, 'password' => 'Personal2026!', 'password_confirmation' => 'Personal2026!'])->assertUnprocessable();
    }

    public function test_mail_failure_is_reported_without_revealing_a_password_or_token(): void
    {
        $this->seed(RoleSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('administrador');
        config(['mail.default' => 'log']);
        $this->withToken($admin->createToken('test')->plainTextToken)->postJson('/api/v1/admin/users', ['nombres' => 'Ana', 'apellidos' => 'Pérez', 'nombres_completos' => 'Ana Pérez', 'tipo_identificacion' => 'pasaporte', 'cedula' => 'ACTIV003', 'email' => 'no-mail@example.test', 'numero_celular' => '0991234567', 'rol_id' => Role::where('nombre', 'estudiante')->value('id')])->assertCreated()->assertJsonPath('credentials_email_sent', false)->assertJsonMissingPath('data.password')->assertJsonMissingPath('token');
    }

    public function test_user_list_exposes_pending_activation_for_resending_the_invitation(): void
    {
        $this->seed(RoleSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('administrador');
        $pending = User::factory()->create(['creador_id' => $admin->id, 'must_change_password' => true]);
        $pending->assignRole('coordinador');

        $this->withToken($admin->createToken('test')->plainTextToken)
            ->getJson('/api/v1/admin/users?search='.$pending->email)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.must_change_password', true)
            ->assertJsonPath('data.0.password_temporal', true)
            ->assertJsonPath('data.0.creador.id', $admin->id)
            ->assertJsonMissingPath('data.0.password');
    }
}
