<?php

namespace App\Http\Requests\Api\Coordinator;

use Illuminate\Foundation\Http\FormRequest;

class SaveChecklistRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('coordinador') ?? false;
    }

    public function rules(): array
    {
        return [
            'documentos' => ['required', 'array', 'min:1', 'max:100'],
            'documentos.*.id' => ['required', 'integer', 'distinct'],
            'documentos.*.estado' => ['required', 'in:presentado,aprobado,observado'],
            'documentos.*.observacion' => ['nullable', 'string', 'max:2000', 'required_if:documentos.*.estado,observado'],
        ];
    }
}
