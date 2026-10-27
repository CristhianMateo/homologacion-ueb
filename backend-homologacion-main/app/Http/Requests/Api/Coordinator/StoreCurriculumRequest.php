<?php

namespace App\Http\Requests\Api\Coordinator;

use App\CurriculumType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCurriculumRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->hasRole(['coordinador', 'administrador']) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        if ($this->user()?->hasRole('administrador')) {
            return [
                'nombre' => ['required', 'string', 'max:150'],
                'tipo' => ['required', Rule::in(['institucional'])],
                'facultad_id' => ['bail', 'required', 'integer', Rule::exists('facultades', 'id')->where('activa', true)],
                'carrera_id' => ['bail', 'required', 'integer', Rule::exists('carreras', 'id')->where('facultad_id', $this->integer('facultad_id'))->where('activa', true)],
                'modalidad_id' => ['bail', 'required', 'integer', Rule::exists('modalidades', 'id')->where('activa', true), Rule::exists('carrera_modalidad', 'modalidad_id')->where('carrera_id', $this->integer('carrera_id'))],
                'estudiante_id' => ['prohibited'],
                'activa' => ['sometimes', 'boolean'],
            ];
        }

        return [
            'nombre' => ['required', 'string', 'max:150'],
            'tipo' => ['required', Rule::enum(CurriculumType::class)],
            'carrera_id' => ['nullable', 'integer', 'exists:carreras,id', 'required_if:tipo,institucional'],
            'estudiante_id' => ['nullable', 'integer', 'exists:users,id', 'required_if:tipo,origen'],
            'activa' => ['sometimes', 'boolean'],
        ];
    }
}
