<?php

namespace App\Http\Requests\Api\Decanato;

use Illuminate\Foundation\Http\FormRequest;

class WorkflowActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole(['coordinador', 'secretaria', 'decano']) ?? false;
    }

    public function rules(): array
    {
        $action = $this->route('accion');
        $rules = ['firma_verificada_at' => ['prohibited'], 'firmante_id' => ['prohibited'], 'ruta_pdf' => ['prohibited'], 'ruta_firmado' => ['prohibited'], 'plantilla_provisional' => ['prohibited'], 'firma_evidencia' => ['prohibited']];

        return [...$rules, ...match ($action) {
            'consejo' => ['resultado' => ['required', 'in:aprobado,rechazado,devuelto'], 'fecha' => ['required', 'date', 'before_or_equal:today'], 'referencia' => ['required', 'string', 'max:255']],
            'borrador' => ['plantilla_id' => ['nullable', 'integer'], 'numero' => ['required', 'string', 'max:100'], 'antecedentes' => ['required', 'string', 'max:10000'], 'fundamentos' => ['required', 'string', 'max:10000'], 'disposiciones' => ['required', 'string', 'max:10000']],
            'remitir-decano' => ['decano_id' => ['nullable', 'integer', 'exists:users,id']],
            'devolver', 'rectificar', 'devolver-informe' => ['motivo' => ['required', 'string', 'min:5', 'max:2000']],
            default => [],
        }];
    }
}
