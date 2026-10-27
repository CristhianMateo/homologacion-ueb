<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Carrera;
use App\Models\EstadoSolicitud;
use App\Models\Role;
use App\Models\Solicitud;
use App\Models\StudentImport;
use App\Models\StudentRegister;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(): JsonResponse
    {
        $roles = Role::query()->orderBy('nombre')->get()->map(fn (Role $role): array => [
            'rol' => $role->nombre,
            'total' => User::query()->role($role)->count(),
        ]);
        $states = EstadoSolicitud::query()->orderBy('nombre')->get()->map(fn (EstadoSolicitud $state): array => [
            'estado' => $state->nombre,
            'total' => Solicitud::query()
                ->whereHas('ultimoHistorialEstado', fn (Builder $query) => $query->where('estado_solicitud_id', $state->getKey()))
                ->count(),
        ]);

        return response()->json([
            'success' => true,
            'data' => [
                'usuarios' => [
                    'total' => User::query()->count(),
                    'por_rol' => $roles,
                    'activos' => User::query()->where('cuenta_activa', true)->count(),
                    'inactivos' => User::query()->where('cuenta_activa', false)->count(),
                ],
                'solicitudes' => [
                    'total' => Solicitud::query()->count(),
                    'por_estado' => $states,
                ],
                'estudiantes' => ['total' => StudentRegister::query()->count()],
                'carreras' => ['activas' => Carrera::query()->where('activa', true)->count()],
                'importaciones' => [
                    'total' => StudentImport::query()->whereNotNull('confirmado_at')->count(),
                    'recientes' => StudentImport::query()->whereNotNull('confirmado_at')
                        ->orderByDesc('confirmado_at')->orderByDesc('id')->limit(5)
                        ->get(['id', 'confirmado_at', 'resultado']),
                ],
                'usuarios_recientes' => User::query()->with('roles')->latest('id')->limit(5)
                    ->get(['id', 'nombres_completos', 'email', 'created_at'])
                    ->map(fn (User $user): array => [
                        'id' => $user->id,
                        'nombres_completos' => $user->nombres_completos,
                        'email' => $user->email,
                        'roles' => $user->roles->pluck('nombre'),
                        'created_at' => $user->created_at,
                    ]),
            ],
        ]);
    }
}
