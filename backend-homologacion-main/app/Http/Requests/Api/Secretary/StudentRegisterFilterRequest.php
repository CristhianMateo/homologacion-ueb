<?php

namespace App\Http\Requests\Api\Secretary;

use App\Models\Carrera;
use App\Services\SecretaryService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StudentRegisterFilterRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->hasRole('secretaria') ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $ids = app(SecretaryService::class)->careerIds($this->user());
        $career = Rule::exists('carreras', 'id')->whereIn('id', $ids);
        if ($this->filled('facultad_id') && filter_var($this->input('facultad_id'), FILTER_VALIDATE_INT) !== false) {
            $career->where('facultad_id', $this->input('facultad_id'));
        }

        return [
            'search' => ['nullable', 'string', 'max:120'], 'page' => ['nullable', 'integer', 'min:1'],
            'facultad_id' => ['nullable', 'integer', Rule::exists('facultades', 'id')->where('activa', true)->whereIn('id', Carrera::whereIn('id', $ids)->whereNotNull('facultad_id')->pluck('facultad_id')->all())],
            'carrera_id' => ['nullable', 'integer', $career],
            'ciclo' => ['nullable', 'integer', 'between:1,10'],
            'sin_ciclo' => ['nullable', 'boolean'],
        ];
    }
}
