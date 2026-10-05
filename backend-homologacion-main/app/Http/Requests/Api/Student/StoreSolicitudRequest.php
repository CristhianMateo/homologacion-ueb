<?php

namespace App\Http\Requests\Api\Student;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSolicitudRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'coordinador_carrera_id' => ['required', 'integer'],
            'tramite_proceso_id' => ['required', 'integer', Rule::exists('tramite_proceso', 'id')],
            'procedencia_estudios' => [Rule::requiredIf($this->user()?->antecedentesAcademicos()->latest('id')->first()?->procedencia === null), 'nullable', 'string', 'max:255'],
        ];
    }
}
