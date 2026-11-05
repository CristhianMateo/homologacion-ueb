<?php

namespace App\Http\Requests\Api\Admin;

use App\Models\Carrera;
use App\Rules\IdentificationNumber;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStudentRegisterRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->hasRole(['administrador', 'coordinador']) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $career = filter_var($this->input('carrera_id'), FILTER_VALIDATE_INT) !== false ? Carrera::find($this->input('carrera_id')) : null;
        $faculty = filter_var($this->input('facultad_id'), FILTER_VALIDATE_INT) !== false ? $this->input('facultad_id') : null;
        $allowed = Rule::exists('carreras', 'id')->where('activa', true)->where('facultad_id', $faculty);
        if (! $this->user()->hasRole('administrador')) {
            $allowed->whereIn('id', $this->user()->carrerasCoordinadas()->pluck('carreras.id')->all());
        }

        return [
            'tipo_identificacion' => ['required', Rule::in(['cedula', 'pasaporte'])],
            'cedula' => ['required', 'string', new IdentificationNumber(is_string($this->input('tipo_identificacion')) ? $this->input('tipo_identificacion') : 'cedula')],
            'nombres' => ['required', 'string', 'max:120'], 'apellidos' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'], 'numero_celular' => ['nullable', 'string', 'regex:/\A[0-9]{10}\z/'],
            'facultad_id' => ['required', 'integer', Rule::exists('facultades', 'id')->where('activa', true)],
            'carrera_id' => ['required', 'integer', $allowed],
            'ciclo_academico' => ['nullable', 'integer', 'between:1,'.($career?->numero_ciclos ?? 10)],
            'paralelo' => ['sometimes', 'required', 'string', 'regex:/\A[A-Z0-9]{1,10}\z/'],
            'confirmar' => ['required', 'accepted'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $fields = [];
        if (is_string($this->input('cedula'))) {
            $fields['cedula'] = strtoupper(trim($this->input('cedula')));
        }
        if (is_string($this->input('email'))) {
            $fields['email'] = strtolower(trim($this->input('email')));
        }
        if (is_string($this->input('paralelo'))) {
            $fields['paralelo'] = strtoupper(trim($this->input('paralelo')));
        }
        $this->merge($fields);
    }
}
