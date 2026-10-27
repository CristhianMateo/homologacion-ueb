<?php

namespace App\Http\Requests\Api\Admin;

use App\Models\TramiteProceso;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AssignRequirementTemplatesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('administrador') ?? false;
    }

    public function rules(): array
    {
        return [
            'tramite_proceso_id' => ['required', 'integer', Rule::exists('tramite_proceso', 'id')->whereIn('id', TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'homologacion'))->pluck('id')->all())],
            'carrera_ids' => ['required', 'array', 'min:1', 'max:100'],
            'carrera_ids.*' => ['required', 'integer', 'distinct', 'exists:carreras,id'],
            'template_ids' => ['required', 'array', 'min:1', 'max:100'],
            'template_ids.*' => ['required', 'integer', 'distinct', 'exists:requirement_templates,id'],
        ];
    }

    public function messages(): array
    {
        return ['carrera_ids.required' => 'Selecciona al menos una carrera.', 'carrera_ids.min' => 'Selecciona al menos una carrera.', 'template_ids.required' => 'Selecciona al menos un requisito.', 'template_ids.min' => 'Selecciona al menos un requisito.', 'tramite_proceso_id.required' => 'Selecciona el trámite al que se asignarán los requisitos.'];
    }
}
