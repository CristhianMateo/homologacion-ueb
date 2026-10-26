<?php

namespace App\Http\Requests\Api\Secretary;

use App\Models\AntecedenteAcademico;
use Illuminate\Foundation\Http\FormRequest;

class StartSolicitudRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole(['secretaria', 'coordinador']) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $fields = [];
        foreach (['universidad_origen', 'carrera_origen', 'periodo_cursado'] as $field) {
            if ($this->has($field)) {
                $fields[$field] = trim((string) $this->input($field));
            }
        }
        $this->merge($fields);
    }

    public function rules(): array
    {
        return [
            'registro_id' => ['required', 'integer', 'exists:student_registers,id'],
            'coordinador_carrera_id' => ['required', 'integer', 'exists:coordinador_carreras,id'],
            'tramite_proceso_id' => ['required', 'integer', 'exists:tramite_proceso,id'],
            'modalidad_id' => ['required', 'integer', 'exists:modalidades,id'],
            'procedencia' => ['required', 'in:interna,externa'],
            'carrera_origen_id' => ['required_if:procedencia,interna', 'nullable', 'integer', 'exists:carreras,id'],
            'universidad_origen' => ['required_if:procedencia,externa', 'nullable', 'string', 'max:255'],
            'carrera_origen' => ['required_if:procedencia,externa', 'nullable', 'string', 'max:255'],
            'tipo_institucion' => ['required_if:procedencia,externa', 'nullable', 'in:publica,privada,instituto'],
            'periodo_cursado' => ['required', 'string', 'regex:'.AntecedenteAcademico::PERIOD_PATTERN],
        ];
    }
}
