<?php

namespace App\Http\Requests\Api\Coordinator;

use App\Services\CoordinatorAccessService;
use Illuminate\Foundation\Http\FormRequest;

class StoreCycleComparisonsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('coordinador') ?? false;
    }

    public function rules(): array
    {
        $solicitud = app(CoordinatorAccessService::class)->solicitud($this->user(), (int) $this->route('solicitud'));
        $recognition = $solicitud->isRecognition();
        $registeredGrades = $recognition && $solicitud->circuito_electronico;

        return [
            'malla_origen_id' => ['required', 'integer'],
            'malla_destino_id' => ['required', 'integer', 'different:malla_origen_id'],
            'ciclo_origen' => ['required', 'string', 'max:40'],
            'ciclo_destino' => ['required', 'string', 'max:40'],
            'equivalencias' => ['required', 'array', 'min:1', 'max:50'],
            'equivalencias.*' => ['required', 'array:asignatura_origen_id,asignatura_destino_id,calificacion_origen,porcentaje_coincidencia,observacion'],
            'equivalencias.*.asignatura_origen_id' => ['required', 'integer', 'distinct'],
            'equivalencias.*.asignatura_destino_id' => ['required', 'integer', 'distinct'],
            'equivalencias.*.calificacion_origen' => [$registeredGrades ? 'nullable' : 'required', 'numeric', 'between:0,10', 'decimal:0,2'],
            'equivalencias.*.porcentaje_coincidencia' => $recognition ? ['exclude'] : ['required', 'numeric', 'between:80,100'],
            'equivalencias.*.observacion' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
