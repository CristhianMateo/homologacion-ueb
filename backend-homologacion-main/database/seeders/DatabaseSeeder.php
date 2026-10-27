<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(RoleSeeder::class);
        // Los tests de flujos crean sus propios catálogos; el oficial se prueba por separado.
        if (! app()->environment('testing')) {
            $this->call(UebAcademicCatalogSeeder::class);
        }
        $this->call([
            TipoTramiteSeeder::class,
            TipoProcesoSeeder::class,
            EstadoDocumentoSeeder::class,
            EstadoSolicitudSeeder::class,
            TramiteProcesoSeeder::class,
        ]);

        if (app()->environment(['local', 'testing'])) {
            $user = User::firstOrCreate(['email' => 'test@example.com'], [
                'nombres_completos' => 'Test User',
                'cedula' => '9999999999',
                'numero_celular' => '0999999999',
                'password' => '9999999999',
            ]);
            if ($user->wasRecentlyCreated) {
                $user->forceFill(['must_change_password' => true])->save();
            }
            $user->assignRole('estudiante');
        }

        $this->call(AdminUserSeeder::class);
    }
}
