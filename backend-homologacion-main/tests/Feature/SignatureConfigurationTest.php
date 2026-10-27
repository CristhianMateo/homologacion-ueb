<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\SignatureTrustService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SignatureConfigurationTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function admin(): User
    {
        Storage::fake('local');
        config(['signatures.enabled' => true, 'signatures.trust_roots' => '', 'signatures.crls' => '']);
        $this->seed(RoleSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('administrador');
        $this->withToken($admin->createToken('test')->plainTextToken);

        return $admin;
    }

    private function files(): array
    {
        Storage::disk('local')->makeDirectory('fixture');
        $directory = Storage::disk('local')->path('fixture');
        $result = Process::timeout(30)->run([config('signatures.python'), base_path('tests/Signing/create_fixture.py'), $directory]);
        $this->assertTrue($result->successful(), $result->errorOutput());

        return ['autoridades' => UploadedFile::fake()->createWithContent('root.pem', file_get_contents($directory.'/root.pem')), 'revocaciones' => UploadedFile::fake()->createWithContent('revocations.crl', file_get_contents($directory.'/revocations.crl'))];
    }

    public function test_admin_can_install_a_validated_public_trust_bundle_without_saving_passwords(): void
    {
        $admin = $this->admin();
        $this->getJson('/api/v1/admin/signature-configuration')->assertOk()->assertJsonPath('data.available', false);
        $this->postJson('/api/v1/admin/signature-configuration', [...$this->files(), 'current_password' => 'password', 'confirmar' => true, 'referencia' => 'Cadena publica de prueba'])
            ->assertOk()->assertJsonPath('data.available', true)->assertJsonPath('data.configuration.updated_by', $admin->id)->assertJsonMissingPath('data.current_password');
        $manifest = Storage::disk('local')->get('signatures/trust/active.json');
        $this->assertStringNotContainsString('current_password', $manifest);
        $this->assertStringNotContainsString('PRIVATE KEY', $manifest);
        $this->assertNotNull(app(SignatureTrustService::class)->paths());
        Process::fake();
        $this->travelTo(now()->addDays(6)->addHours(23)->addMinutes(30));
        app(SignatureTrustService::class)->ensureCurrent();
        Process::assertNothingRan();
        $this->assertSame($manifest, Storage::disk('local')->get('signatures/trust/active.json'));
        $this->travelBack();
    }

    public function test_failed_configuration_preserves_the_previous_working_version(): void
    {
        $this->admin();
        $this->postJson('/api/v1/admin/signature-configuration', [...$this->files(), 'current_password' => 'password', 'confirmar' => true])->assertOk();
        $before = Storage::disk('local')->get('signatures/trust/active.json');
        $this->postJson('/api/v1/admin/signature-configuration', ['autoridades' => UploadedFile::fake()->createWithContent('bad.pem', 'not a CA'), 'revocaciones' => UploadedFile::fake()->createWithContent('bad.crl', 'not a CRL'), 'current_password' => 'password', 'confirmar' => true])->assertUnprocessable();
        $this->assertSame($before, Storage::disk('local')->get('signatures/trust/active.json'));
        $this->getJson('/api/v1/admin/signature-configuration')->assertOk()->assertJsonPath('data.available', true);
    }

    public function test_missing_intermediate_revocation_returns_an_actionable_error_and_preserves_trust(): void
    {
        $this->admin();
        $files = $this->files();
        $this->postJson('/api/v1/admin/signature-configuration', [...$files, 'current_password' => 'password', 'confirmar' => true])->assertOk();
        $before = Storage::disk('local')->get('signatures/trust/active.json');
        Process::fake([Process::result(output: json_encode(['ok' => false, 'error_code' => 'TRUST_INTERMEDIATE_REVOCATION_MISSING']), exitCode: 1)]);
        $response = $this->postJson('/api/v1/admin/signature-configuration', [...$files, 'current_password' => 'password', 'confirmar' => true])->assertUnprocessable()->assertJsonPath('code', 'TRUST_INTERMEDIATE_REVOCATION_MISSING');
        $this->assertStringContainsString('CRL o ARL vigente emitida por la CA raíz', $response->json('message'));
        $this->assertSame($before, Storage::disk('local')->get('signatures/trust/active.json'));
        $this->getJson('/api/v1/admin/signature-configuration')->assertOk()->assertJsonPath('data.available', true);
        Process::assertRanTimes([config('signatures.python'), resource_path('signing/pdf_signing.py')], 1);
    }

    public function test_configuration_requires_admin_role_and_account_reauthentication(): void
    {
        $admin = $this->admin();
        $this->postJson('/api/v1/admin/signature-configuration', ['current_password' => 'wrong', 'confirmar' => true])->assertUnprocessable();
        $this->assertNull(app(SignatureTrustService::class)->manifest());
        $admin->syncRoles(['coordinador']);
        $this->getJson('/api/v1/admin/signature-configuration')->assertForbidden();
        $this->postJson('/api/v1/admin/signature-configuration', ['current_password' => 'password', 'confirmar' => true])->assertForbidden();
    }

    public function test_changed_trust_files_and_expired_metadata_disable_signing(): void
    {
        $this->admin();
        $this->postJson('/api/v1/admin/signature-configuration', [...$this->files(), 'current_password' => 'password', 'confirmar' => true])->assertOk();
        $manifest = app(SignatureTrustService::class)->manifest();
        $this->travel(8)->days();
        $this->getJson('/api/v1/admin/signature-configuration')->assertOk()->assertJsonPath('data.available', false);
        $this->travelBack();
        Storage::disk('local')->put('signatures/trust/'.$manifest['version'].'/roots.pem', 'modified');
        $this->getJson('/api/v1/admin/signature-configuration')->assertOk()->assertJsonPath('data.available', false);
    }
}
