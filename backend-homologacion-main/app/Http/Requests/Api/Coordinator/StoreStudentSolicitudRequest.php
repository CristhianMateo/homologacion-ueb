<?php

namespace App\Http\Requests\Api\Coordinator;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStudentSolicitudRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->hasRole('coordinador') ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'carrera_id' => ['required', 'integer', Rule::exists('carreras', 'id')->whereIn('id', $this->user()->carrerasCoordinadas()->pluck('carreras.id')->all())->where('activa', true)],
            'tramite_proceso_id' => ['required', 'integer', 'exists:tramite_proceso,id'],
        ];
    }
}
