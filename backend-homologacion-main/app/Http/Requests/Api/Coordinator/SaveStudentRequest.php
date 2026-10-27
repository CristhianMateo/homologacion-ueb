<?php

namespace App\Http\Requests\Api\Coordinator;

use App\Models\AntecedenteAcademico;
use App\Models\TramiteProceso;
use App\Rules\IdentificationNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveStudentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('coordinador') ?? false;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('nombres') || $this->has('apellidos')) {
            $this->merge([
                'nombres' => trim((string) $this->input('nombres')),
                'apellidos' => trim((string) $this->input('apellidos')),
                'nombres_completos' => trim(trim((string) $this->input('nombres')).' '.trim((string) $this->input('apellidos'))),
            ]);
        }
    }

    public function rules(): array
    {
        $id = $this->route('student');
        $internal = $this->input('procedencia') === 'interna';
        $external = $this->input('procedencia') === 'externa';
        $processId = $this->input('tramite_proceso_id');
        $newRecognition = ! $id && (! $this->filled('tramite_proceso_id') || (filter_var($processId, FILTER_VALIDATE_INT) !== false && TramiteProceso::whereKey($processId)->whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'reconocimiento'))->exists()));
        $origin = Rule::exists('carreras', 'id');
        if ($newRecognition) {
            $origin->whereIn('id', $this->user()->carrerasCoordinadas()->pluck('carreras.id')->all());
        }

        return [
            'nombres' => ['required_with:apellidos', 'string', 'max:120'],
            'apellidos' => ['required_with:nombres', 'string', 'max:120'],
            'nombres_completos' => ['required', 'string', 'max:255'],
            'tiene_proceso_previo' => ['prohibited'],
            'detalle_proceso_previo' => ['prohibited'],
            'tipo_identificacion' => ['required', 'string', 'in:cedula,pasaporte'],
            'cedula' => ['required', 'string', new IdentificationNumber($this->string('tipo_identificacion')->toString()), Rule::unique('users', 'cedula')->ignore($id)],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($id)],
            'numero_celular' => ['required', 'string', 'regex:/\A[0-9]{10}\z/'],
            'carrera_id' => ['required', 'integer', 'exists:carreras,id'],
            'tramite_proceso_id' => ['sometimes', 'required', 'integer', 'exists:tramite_proceso,id'],
            'procedencia' => [Rule::requiredIf($newRecognition), 'sometimes', 'required', Rule::in($newRecognition ? ['interna'] : ['interna', 'externa'])],
            'carrera_origen_id' => [Rule::excludeIf($external), 'required', 'integer', $origin],
            'carrera_origen' => [Rule::excludeIf(! $external), 'required', 'string', 'max:255'],
            'universidad_origen' => [Rule::excludeIf($internal), 'required', 'string', 'max:255'],
            'tipo_institucion' => [Rule::excludeIf($internal), 'required', 'string', 'in:publica,privada,instituto'],
            'periodo_cursado' => ['required', 'string', 'regex:'.AntecedenteAcademico::PERIOD_PATTERN],
            'modalidad_id' => ['required', 'integer', 'exists:modalidades,id'],
            'rol_id' => ['prohibited', 'integer'], 'roles' => ['prohibited', 'array'], 'password' => ['prohibited', 'string'], 'cuenta_activa' => ['prohibited', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'procedencia.in' => 'Reconocimiento solo admite estudios realizados dentro de la UEB.',
            'nombres.required_with' => 'Ingrese los nombres por separado de los apellidos.',
            'apellidos.required_with' => 'Ingrese los apellidos por separado de los nombres.',
            'email.unique' => 'Ya existe una cuenta registrada con este correo.',
            'cedula.unique' => $this->input('tipo_identificacion', $this->route('user')?->tipo_identificacion ?? 'cedula') === 'pasaporte' ? 'Ya existe una cuenta registrada con este pasaporte.' : 'Ya existe una cuenta registrada con esta cédula.',
            'numero_celular.regex' => 'El celular debe contener exactamente 10 dígitos, sin espacios ni letras.',
        ];
    }
}
