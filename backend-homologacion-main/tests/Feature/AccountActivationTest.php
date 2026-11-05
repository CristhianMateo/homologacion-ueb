<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Notifications\AccountActivationNotification;
use App\Services\AccountActivationTokens;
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
            $this->assertTrue(app(AccountActivationTokens::class)->exists($user, $token));
            $this->assertStringContainsString('restablecer-contrasena?', $notification->toMail($user)->actionUrl);

            return true;
        });
        $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => $user->cedula])->assertUnauthorized();
        $payload = ['email' => $user->email, 'token' => $token, 'password' => 'Personal2026!', 'password_confirmation' => 'Personal2026!'];
        $this->postJson('/api/v1/reset-password', $payload)->assertOk();
        $this->postJson('/api/v1/reset-password', $payload)->assertUnprocessable();
        $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'Personal2026!'])->assertOk()->assertJsonPath('user.must_change_password', false);
    }

    public function test_resending_revokes_previous_link_and_first_access_does_not_expire(): void
    {
        Notification::fake();
        $this->seed(RoleSeeder::class);
        $creator = User::factory()->create();
        $user = app(UserService::class)->create(['nombres_completos' => 'Ana Pérez', 'tipo_identificacion' => 'pasaporte', 'cedula' => 'ACTIV002', 'email' => 'expired@example.test', 'rol_id' => Role::where('nombre', 'estudiante')->value('id')], $creator);
        $old = Notification::sent($user, AccountActivationNotification::class)->last()->token;
        $this->assertTrue(app(UserService::class)->resendCredentials($user, $creator));
        $new = Notification::sent($user, AccountActivationNotification::class)->last()->token;
        $this->assertFalse(app(AccountActivationTokens::class)->exists($user, $old));
        $this->assertTrue(app(AccountActivationTokens::class)->exists($user, $new));
        $this->travel(90)->days();
        $payload = ['email' => $user->email, 'token' => $new, 'password' => 'Personal2026!', 'password_confirmation' => 'Personal2026!'];
        $this->postJson('/api/v1/reset-password', [...$payload, 'token' => $old])->assertUnprocessable();
        $this->postJson('/api/v1/reset-password', $payload)->assertOk();
        $this->postJson('/api/v1/reset-password', $payload)->assertUnprocessable();
    }

    public function test_recovery_token_expires_even_when_initial_activation_is_pending(): void
    {
        Notification::fake();
        $this->seed(RoleSeeder::class);
        $creator = User::factory()->create();
        $user = app(UserService::class)->create(['nombres_completos' => 'Ana Pérez', 'tipo_identificacion' => 'pasaporte', 'cedula' => 'ACTIV004', 'email' => 'pending@example.test', 'rol_id' => Role::where('nombre', 'estudiante')->value('id')], $creator);
        $activation = Notification::sent($user, AccountActivationNotification::class)->last()->token;
        $recovery = Password::createToken($user);
        $this->travel(61)->minutes();
        $payload = ['email' => $user->email, 'token' => $recovery, 'password' => 'Personal2026!', 'password_confirmation' => 'Personal2026!'];
        $this->postJson('/api/v1/reset-password', $payload)->assertUnprocessable();
        $this->postJson('/api/v1/reset-password', [...$payload, 'token' => $activation])->assertOk();
    }

    public function test_successful_recovery_invalidates_the_unused_initial_invitation(): void
    {
        Notification::fake();
        $this->seed(RoleSeeder::class);
        $creator = User::factory()->create();
        $user = app(UserService::class)->create(['nombres_completos' => 'Ana Pérez', 'tipo_identificacion' => 'pasaporte', 'cedula' => 'ACTIV005', 'email' => 'recovered@example.test', 'rol_id' => Role::where('nombre', 'estudiante')->value('id')], $creator);
        $activation = Notification::sent($user, AccountActivationNotification::class)->last()->token;
        $recovery = Password::createToken($user);
        $payload = ['email' => $user->email, 'token' => $recovery, 'password' => 'Personal2026!', 'password_confirmation' => 'Personal2026!'];
        $this->postJson('/api/v1/reset-password', $payload)->assertOk();
        $this->assertFalse(app(AccountActivationTokens::class)->exists($user, $activation));
        $this->postJson('/api/v1/reset-password', [...$payload, 'token' => $activation])->assertUnprocessable();
    }

    public function test_inactive_account_cannot_use_an_unexpired_initial_invitation(): void
    {
        Notification::fake();
        $this->seed(RoleSeeder::class);
        $creator = User::factory()->create();
        $user = app(UserService::class)->create(['nombres_completos' => 'Ana Pérez', 'tipo_identificacion' => 'pasaporte', 'cedula' => 'ACTIV006', 'email' => 'inactive@example.test', 'rol_id' => Role::where('nombre', 'estudiante')->value('id')], $creator);
        $activation = Notification::sent($user, AccountActivationNotification::class)->last()->token;
        $user->update(['cuenta_activa' => false]);
        $this->postJson('/api/v1/reset-password', ['email' => $user->email, 'token' => $activation, 'password' => 'Personal2026!', 'password_confirmation' => 'Personal2026!'])->assertUnprocessable();
    }

    public function test_resending_to_a_previously_activated_account_keeps_the_expiring_link(): void
    {
        Notification::fake();
        $this->seed(RoleSeeder::class);
        $creator = User::factory()->create();
        $user = app(UserService::class)->create(['nombres_completos' => 'Ana Pérez', 'tipo_identificacion' => 'pasaporte', 'cedula' => 'ACTIV007', 'email' => 'activated@example.test', 'rol_id' => Role::where('nombre', 'estudiante')->value('id')], $creator);
        $activation = Notification::sent($user, AccountActivationNotification::class)->last()->token;
        $this->postJson('/api/v1/reset-password', ['email' => $user->email, 'token' => $activation, 'password' => 'Personal2026!', 'password_confirmation' => 'Personal2026!'])->assertOk();
        $this->assertTrue(app(UserService::class)->resendCredentials($user->fresh(), $creator));
        $notification = Notification::sent($user, AccountActivationNotification::class)->last();
        $this->assertFalse($notification->firstAccess);
        $this->travel(61)->minutes();
        $this->postJson('/api/v1/reset-password', ['email' => $user->email, 'token' => $notification->token, 'password' => 'Another2026!', 'password_confirmation' => 'Another2026!'])->assertUnprocessable();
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
