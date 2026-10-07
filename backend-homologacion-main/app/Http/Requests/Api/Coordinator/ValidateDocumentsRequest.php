<?php

namespace App\Http\Requests\Api\Coordinator;

use Illuminate\Foundation\Http\FormRequest;

class ValidateDocumentsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('coordinador') ?? false;
    }

    public function rules(): array
    {
        return [
            'documentos_ids' => ['required', 'array', 'min:1', 'max:100'],
            'documentos_ids.*' => ['required', 'integer', 'distinct'],
        ];
    }
}
