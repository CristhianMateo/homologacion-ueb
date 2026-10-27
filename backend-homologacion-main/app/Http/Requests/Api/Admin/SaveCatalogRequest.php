<?php

namespace App\Http\Requests\Api\Admin;

use App\Models\Carrera;
use App\Models\TramiteProceso;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveCatalogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('administrador') ?? false;
    }

    public function rules(): array
    {
        $catalog = $this->route('catalog');
        $table = match ($catalog) {
            'modalidades' => 'modalidades','carreras' => 'carreras','requisitos' => 'documentos_requeridos_proceso',default => 'facultades'
        };
        $career = Rule::excludeIf($catalog !== null && $catalog !== 'carreras');
        $requirement = Rule::excludeIf($catalog !== null && $catalog !== 'requisitos');
        // Al editar se permite conservar asociaciones inactivas, pero no agregar nuevas.
        $existingCareer = $catalog === 'carreras' && $this->route('entry')
            ? Carrera::query()->find($this->route('entry')) : null;
        $facultyExists = Rule::exists('facultades', 'id')->where(fn ($query) => $query
            ->where('activa', true)->orWhere('id', $existingCareer?->facultad_id ?? 0));
        $modalityExists = Rule::exists('modalidades', 'id')->where(fn ($query) => $query
            ->where('activa', true)->orWhereIn('id', $existingCareer?->modalidades()->pluck('modalidades.id')->all() ?? []));
        $rules = [
            'nombre' => ['required', 'string', 'max:150'], 'activa' => ['required', 'boolean'],
            'numero_ciclos' => [$career, 'sometimes', 'integer', 'between:1,10'],
            'facultad_id' => [$career, Rule::requiredIf($catalog === 'carreras'), 'integer', $facultyExists],
            'modalidad_ids' => [$career, Rule::requiredIf($catalog === 'carreras'), 'array', 'min:1'],
            'modalidad_ids.*' => [$career, 'integer', 'distinct', $modalityExists],
            'tramite_proceso_id' => [$requirement, Rule::requiredIf($catalog === 'requisitos'), 'integer', Rule::exists('tramite_proceso', 'id')->whereIn('id', TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'homologacion'))->pluck('id')->all())],
            'carrera_ids' => [$requirement, Rule::prohibitedIf($this->route('entry') !== null), 'sometimes', 'array', 'min:1'],
            'carrera_ids.*' => [$requirement, 'integer', 'distinct', 'exists:carreras,id'],
            'ejemplo' => ['prohibited'], 'archivo' => ['prohibited'],
            'carrera_id' => [$requirement, Rule::requiredIf($catalog === 'requisitos' && (! $this->has('carrera_ids') || $this->route('entry') !== null)), 'integer', 'exists:carreras,id'],
            'descripcion' => [$requirement, 'nullable', 'string', 'max:2000'],
            'obligatorio' => [$requirement, Rule::requiredIf($catalog === 'requisitos'), 'boolean'],
        ];
        if ($catalog !== 'requisitos') {
            $rules['nombre'][] = Rule::unique($table, 'nombre')->ignore($this->route('entry'));
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'carrera_id.required' => 'Seleccione la carrera a la que se asignará el requisito.',
            'carrera_ids.min' => 'Seleccione al menos una carrera para asignar el requisito.',
            'ejemplo.prohibited' => 'Los requisitos se registran sin archivos PDF.',
            'archivo.prohibited' => 'Los requisitos se registran sin archivos PDF.',
            'nombre.required' => 'Ingrese el nombre del registro que desea crear.',
            'nombre.unique' => 'Este nombre ya est? registrado. Busque el registro existente para editarlo.',
            'facultad_id.required' => 'Seleccione primero la facultad a la que pertenecer? la carrera.',
            'facultad_id.exists' => 'Seleccione una facultad activa. Si no existe, créela antes de registrar la carrera.',
            'modalidad_ids.required' => 'Seleccione al menos una modalidad para la carrera.',
            'modalidad_ids.min' => 'Seleccione al menos una modalidad para la carrera.',
            'modalidad_ids.*.exists' => 'Una modalidad seleccionada no está disponible. Actualice los catálogos y seleccione una modalidad activa.',
        ];
    }
}
