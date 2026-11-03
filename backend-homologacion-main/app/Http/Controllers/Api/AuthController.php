<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Carrera;
use App\Models\Role;
use App\Models\User;
use App\Services\SecretaryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function register(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'El registro público no está habilitado. Solicite su cuenta al Administrador.',
        ], 403);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $data['email'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password) || ! $user->cuenta_activa || ($user->must_change_password && $user->temporary_password_expires_at?->isPast())) {
            return response()->json(['success' => false, 'message' => 'Credenciales incorrectas.'], 401);
        }

        // Sanctum genera un token distinto en cada autenticación correcta.
        if ($request->hasSession()) {
            $request->session()->regenerate();
        }
        $token = (string) $user->createToken('frontend')->plainTextToken;

        return response()->json([
            'success' => true,
            'user' => $this->userData($user),
            'token' => $token,
            'token_type' => 'Bearer',
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['success' => true, 'user' => $this->userData($request->user())]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['success' => true, 'message' => 'Sesión cerrada.']);
    }

    public function roles(): JsonResponse
    {
        $roles = Role::query()->orderBy('nombre')->get(['id', 'nombre']);

        return response()->json(['success' => true, 'roles' => $roles->pluck('nombre'), 'data' => $roles]);
    }

    /** @return array{id: int, nombres_completos: string, cedula: ?string, email: string, numero_celular: ?string, cuenta_activa: bool, roles: list<string>, carreras_coordinadas?: list<array{id: int, nombre: string}>} */
    private function userData(User $user): array
    {
        $data = [
            'id' => $user->id,
            'nombres_completos' => $user->nombres_completos,
            'cedula' => $user->cedula,
            'tipo_identificacion' => $user->tipo_identificacion,
            'email' => $user->email,
            'numero_celular' => $user->numero_celular,
            'cuenta_activa' => $user->cuenta_activa,
            'must_change_password' => $user->must_change_password,
            'password_temporal' => $user->password_temporal,
            'password_changed_at' => $user->password_changed_at?->toISOString(),
            'roles' => $user->getRoleNames()->values()->all(),
        ];

        if ($user->hasRole('decano')) {
            $data['facultades'] = $user->facultadesDecano()->get(['facultades.id', 'facultades.nombre'])->toArray();
        }
        if ($user->hasRole('secretaria')) {
            $data['carreras_asignadas'] = Carrera::whereIn('id', app(SecretaryService::class)->careerIds($user))->get(['id', 'nombre'])->toArray();
        }
        if ($user->hasRole('coordinador')) {
            $data['carreras_coordinadas'] = $this->coordinatedCareers($user);
        }

        return $data;
    }

    /** @return list<array{id: int, nombre: string}> */
    private function coordinatedCareers(User $user): array
    {
        return $user->carrerasCoordinadas()
            ->orderBy('nombre')
            ->get(['carreras.id', 'carreras.nombre'])
            ->map(fn (Carrera $career): array => ['id' => $career->id, 'nombre' => $career->nombre])
            ->values()
            ->all();
    }
}
