<?php

namespace App\Http\Requests\Api\Admin;

use Illuminate\Foundation\Http\FormRequest;

class ImportStudentsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('administrador') ?? false;
    }

    public function rules(): array
    {
        return ['archivo' => ['required', 'file', 'mimes:csv,txt', 'max:2048'], 'carrera_id' => ['required', 'integer', 'exists:carreras,id']];
    }
}
