<?php

namespace App\Http\Resources\Api;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class UserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->getKey(),
            'nombres_completos' => $this->resource->nombres_completos,
            'nombres' => $this->resource->nombres,
            'apellidos' => $this->resource->apellidos,
            'tipo_identificacion' => $this->resource->tipo_identificacion,
            'cedula' => $this->resource->cedula,
            'email' => $this->resource->email,
            'numero_celular' => $this->resource->numero_celular,
            'cuenta_activa' => $this->resource->cuenta_activa,
            'must_change_password' => $this->resource->must_change_password,
            'password_temporal' => $this->resource->password_temporal,
            'puede_eliminar' => ! $request->user()?->is($this->resource) && ! $this->resource->hasAcademicHistory(),
            'roles' => $this->whenLoaded('roles', fn () => $this->resource->roles->pluck('nombre')->values()),
            'creador' => $this->whenLoaded('creador', fn () => $this->resource->creador === null ? null : [
                'id' => $this->resource->creador->getKey(),
                'nombres_completos' => $this->resource->creador->nombres_completos,
            ]),
            'carreras' => CareerResource::collection($this->resource->hasRole('secretaria') ? $this->whenLoaded('carrerasSecretaria') : $this->whenLoaded('carrerasCoordinadas')),
            'facultades' => $this->whenLoaded('facultadesDecano', fn () => $this->resource->facultadesDecano->map(fn ($f) => ['id' => $f->id, 'nombre' => $f->nombre])),
            'created_at' => $this->resource->created_at,
            'updated_at' => $this->resource->updated_at,
        ];
    }
}
