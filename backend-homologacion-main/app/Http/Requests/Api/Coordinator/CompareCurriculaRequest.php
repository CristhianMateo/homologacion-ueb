<?php

namespace App\Http\Requests\Api\Coordinator;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CompareCurriculaRequest extends FormRequest
{
    /**
     * Permitir la comparación exclusivamente al rol coordinador.
     */
    public function authorize(): bool
    {
        return $this->user()?->hasRole('coordinador') ?? false;
    }

    /**
     * Validar las mallas seleccionadas y la observación académica opcional.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'malla_origen_id' => ['required', 'integer', 'exists:mallas_curriculares,id', 'different:malla_destino_id'],
            'malla_destino_id' => ['required', 'integer', 'exists:mallas_curriculares,id'],
            'observacion' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
