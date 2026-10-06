<?php

namespace App\Http\Requests\Api\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveRequirementTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('administrador') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['nombre' => trim((string) $this->input('nombre'))]);
    }

    public function rules(): array
    {
        return ['tipo_tramite' => ['required', Rule::in(['homologacion', 'reconocimiento'])], 'nombre' => ['required', 'string', 'max:150', Rule::unique('requirement_templates', 'nombre')->where('tipo_tramite', $this->input('tipo_tramite'))->ignore($this->route('template'))], 'descripcion' => ['nullable', 'string', 'max:2000'], 'obligatorio' => ['required', 'boolean'], 'activo' => ['sometimes', 'boolean']];
    }

    public function messages(): array
    {
        return ['nombre.unique' => 'Ya existe un requisito precargado con este nombre.', 'nombre.required' => 'Escribe el nombre del requisito.'];
    }
}
