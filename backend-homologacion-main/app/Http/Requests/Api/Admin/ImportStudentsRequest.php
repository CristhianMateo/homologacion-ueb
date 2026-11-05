<?php

namespace App\Http\Requests\Api\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ImportStudentsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole(['administrador', 'coordinador']) ?? false;
    }

    public function rules(): array
    {
        $destinationRequired = $this->user()?->hasRole('administrador') && $this->input('modo') !== 'paralelos';

        return ['archivo' => ['required', 'file', 'mimes:csv,txt', 'max:2048'], 'carrera_id' => [Rule::requiredIf($destinationRequired), 'nullable', 'integer', 'exists:carreras,id'], 'modo' => ['nullable', 'in:paralelos'],
            'facultad_id' => [Rule::requiredIf($destinationRequired), Rule::prohibitedIf(! $this->user()?->hasRole('administrador')), 'nullable', 'integer', 'exists:facultades,id'],
            'modalidad_id' => [Rule::requiredIf($destinationRequired), Rule::prohibitedIf(! $this->user()?->hasRole('administrador')), 'nullable', 'integer', 'exists:modalidades,id']];
    }
}
