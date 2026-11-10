<?php

namespace App\Http\Requests\Api\Coordinator;

use App\Services\CoordinatorAccessService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateComparisonRequest extends FormRequest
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
        $recognition = app(CoordinatorAccessService::class)->comparison($this->user(), (int) $this->route('comparacion'))->solicitud->isRecognition();

        return [
            'modalidad_comparacion' => ['prohibited'],
            'comparison_mode' => ['prohibited'],
            'asignatura_origen_id' => ['required_without:asignaturas_origen_ids', Rule::prohibitedIf($this->has('asignaturas_origen_ids')), 'integer', 'exists:asignaturas_creditos,id'],
            'asignaturas_origen_ids' => ['required_without:asignatura_origen_id', 'array', 'min:1', 'max:2'],
            'asignaturas_origen_ids.*' => ['required', 'integer', 'distinct', 'exists:asignaturas_creditos,id'],
            'asignatura_destino_id' => ['required', 'integer', 'different:asignatura_origen_id', 'exists:asignaturas_creditos,id'],
            'porcentaje_coincidencia' => $recognition ? ['exclude'] : ['required', 'numeric', 'between:80,100'],
            'observacion' => ['nullable', 'string', 'max:2000'],
            'calificacion_origen' => ['nullable', 'numeric', 'between:0,10'],
            'calificacion_destino' => ['nullable', 'numeric', 'between:0,10'],
            'calificaciones_origen' => ['sometimes', 'array', 'min:1', 'max:2'],
            'calificaciones_origen.*' => ['required', 'numeric', 'between:0,10', 'decimal:0,2'],
        ];
    }

    public function messages(): array
    {
        return [
            'asignatura_origen_id.required_without' => 'Seleccione al menos una materia de origen.',
            'asignatura_origen_id.prohibited' => 'Envíe una materia individual o un grupo de materias, no ambos campos.',
            'asignaturas_origen_ids.required_without' => 'Seleccione al menos una materia de origen.',
            'asignaturas_origen_ids.min' => 'Seleccione al menos una materia de origen.',
            'asignaturas_origen_ids.max' => 'Seleccione como máximo dos materias de origen por equivalencia.',
            'asignaturas_origen_ids.*.distinct' => 'La misma materia de origen no puede repetirse en el grupo.',
            'asignaturas_origen_ids.*.exists' => 'Una de las materias seleccionadas ya no existe. Actualice la lista.',
            'asignatura_destino_id.required' => 'Seleccione la materia de destino que desea evaluar.',
            'porcentaje_coincidencia.required' => 'Indique el porcentaje de coincidencia evaluado por el coordinador.',
            'porcentaje_coincidencia.between' => 'El porcentaje de coincidencia debe estar entre 80 y 100, incluyendo ambos valores.',
            'observacion.max' => 'La justificación puede contener hasta 2000 caracteres.',
        ];
    }
}
