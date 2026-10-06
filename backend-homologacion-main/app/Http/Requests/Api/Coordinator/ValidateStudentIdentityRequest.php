<?php

namespace App\Http\Requests\Api\Coordinator;

use App\Services\CoordinatorAccessService;
use Illuminate\Support\Arr;

class ValidateStudentIdentityRequest extends SaveStudentRequest
{
    public function authorize(): bool
    {
        if (! parent::authorize()) {
            return false;
        }
        if ($this->route('student')) {
            app(CoordinatorAccessService::class)->student($this->user(), (int) $this->route('student'));
        }

        return true;
    }

    public function rules(): array
    {
        return Arr::only(parent::rules(), ['nombres', 'apellidos', 'nombres_completos', 'tipo_identificacion', 'cedula', 'email', 'numero_celular']);
    }
}
