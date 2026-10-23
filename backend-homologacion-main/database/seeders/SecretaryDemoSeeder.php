<?php

namespace Database\Seeders;

use App\Models\Carrera;
use App\Models\Role;
use App\Models\User;
use App\Services\UserService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class SecretaryDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('La cuenta de demostración solo puede crearse en local/testing.');
        }
        $career = Carrera::where('activa', true)->where(fn ($q) => $q->whereNull('facultad_id')->orWhereHas('facultad', fn ($f) => $f->where('activa', true)))->whereHas('coordinadores.coordinador', fn ($q) => $q->where('cuenta_activa', true)->role('coordinador'))->first();
        if (! $career) {
            $career = Carrera::where('activa', true)->where(fn ($q) => $q->whereNull('facultad_id')->orWhereHas('facultad', fn ($f) => $f->where('activa', true)))->firstOrFail();
        }
        $creator = User::role('administrador')->where('cuenta_activa', true)->firstOrFail();
        $role = Role::where('nombre', 'secretaria')->firstOrFail();
        DB::transaction(function () use ($creator, $role, $career): void {
            $user = User::where('email', 'secretaria.demo@example.test')->first();
            if ($user) {
                if (! $user->hasRole('secretaria')) {
                    throw new RuntimeException('El correo de demostración ya pertenece a otra cuenta. No se modificó.');
                }
                $this->command?->info('La cuenta ya existe. Se conserva su contraseña y sus asignaciones.');

                return;
            }
            app(UserService::class)->create(['nombres' => 'Secretaría', 'apellidos' => 'Demostración', 'nombres_completos' => 'Secretaría Demostración', 'tipo_identificacion' => 'pasaporte', 'cedula' => 'SECDEMO2026', 'email' => 'secretaria.demo@example.test', 'numero_celular' => '0990000010', 'rol_id' => $role->id, 'carrera_ids' => [$career->id]], $creator, false);
            $this->command?->info('Cuenta creada: secretaria.demo@example.test. Contraseña inicial: SECDEMO2026. Cambio obligatorio al ingresar.');
            $this->command?->info('Carrera asignada: '.$career->nombre.'. No se enviaron correos.');
        });
    }
}
