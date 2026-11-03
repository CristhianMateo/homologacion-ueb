<?php

namespace App\Http\Requests\Api\Secretary;

use App\Models\AntecedenteAcademico;
use App\Models\TramiteProceso;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
        $recognition = filter_var($this->input('tramite_proceso_id'), FILTER_VALIDATE_INT) !== false && TramiteProceso::whereKey($this->input('tramite_proceso_id'))->whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'reconocimiento'))->exists();
        $origin = Rule::exists('carreras', 'id');
        if ($recognition && $this->user()->hasRole('coordinador')) {
            $origin->whereIn('id', $this->user()->carrerasCoordinadas()->pluck('carreras.id')->all());
        }

        return [
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'registro_id' => ['required', 'integer', 'exists:student_registers,id'],
            'coordinador_carrera_id' => ['required', 'integer', 'exists:coordinador_carreras,id'],
            'tramite_proceso_id' => ['required', 'integer', 'exists:tramite_proceso,id'],
            'modalidad_id' => ['required', 'integer', 'exists:modalidades,id'],
            'facultad_id' => ['sometimes', 'nullable', 'integer', Rule::exists('facultades', 'id')->where('activa', true)],
            'procedencia' => ['required', Rule::in($recognition ? ['interna'] : ['interna', 'externa'])],
            'carrera_origen_id' => ['required_if:procedencia,interna', 'nullable', 'integer', $origin],
            'universidad_origen' => [Rule::excludeIf($recognition), 'required_if:procedencia,externa', 'nullable', 'string', 'max:255'],
            'carrera_origen' => [Rule::excludeIf($recognition), 'required_if:procedencia,externa', 'nullable', 'string', 'max:255'],
            'tipo_institucion' => [Rule::excludeIf($recognition), 'required_if:procedencia,externa', 'nullable', 'in:publica,privada,instituto'],
            'periodo_cursado' => ['required', 'string', 'regex:'.AntecedenteAcademico::PERIOD_PATTERN],
        ];
    }

    public function messages(): array
    {
        return ['procedencia.in' => 'El origen no corresponde al proceso. Reconocimiento solo admite estudios internos de la UEB.', 'carrera_origen_id.exists' => 'La carrera de origen no está disponible para tu coordinación.'];
    }
}
