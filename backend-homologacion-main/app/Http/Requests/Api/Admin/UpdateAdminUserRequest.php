<?php

namespace App\Http\Requests\Api\Admin;

use App\Models\Role;
use App\Rules\IdentificationNumber;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateAdminUserRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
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
        $userId = $this->route('user')?->getKey();

        return [
            'nombres' => ['required_with:apellidos', 'string', 'max:120'],
            'apellidos' => ['required_with:nombres', 'string', 'max:120'],
            'nombres_completos' => ['sometimes', 'required', 'string', 'max:255'],
            'tipo_identificacion' => ['sometimes', 'string', 'in:cedula,pasaporte'],
            'cedula' => ['required_with:tipo_identificacion', 'string', new IdentificationNumber($this->input('tipo_identificacion', $this->route('user')?->tipo_identificacion ?? 'cedula')), Rule::unique('users', 'cedula')->ignore($userId)],
            'email' => ['sometimes', 'required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($userId)],
            'numero_celular' => ['sometimes', 'required', 'string', 'regex:/\A[0-9]{10}\z/'],
            'password' => ['prohibited', 'string'],
            'rol_id' => ['sometimes', 'required', 'integer', Rule::exists('roles', 'id')],
            'carrera_ids' => ['sometimes', 'array'],
            'carrera_ids.*' => ['integer', 'distinct', Rule::exists('carreras', 'id')],
            'facultad_ids' => ['sometimes', 'array'],
            'facultad_ids.*' => ['integer', 'distinct', Rule::exists('facultades', 'id')],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->has('rol_id') || $validator->errors()->has('email')) {
                return;
            }
            $user = $this->route('user');
            $secretary = $this->has('rol_id') ? Role::query()->whereKey($this->input('rol_id'))->where('nombre', 'secretaria')->exists() : ($user?->hasRole('secretaria') ?? false);
            if ($secretary && (! $user || ! $user->hasRole('secretaria')) && count($this->input('carrera_ids', [])) === 0) {
                $validator->errors()->add('carrera_ids', 'Asigne al menos una carrera a Secretaría.');
            }

            $dean = $this->has('rol_id') ? Role::whereKey($this->input('rol_id'))->where('nombre', 'decano')->exists() : ($user?->hasRole('decano') ?? false);
            if ($dean && (! $user || ! $user->hasRole('decano')) && count($this->input('facultad_ids', [])) === 0) {
                $validator->errors()->add('facultad_ids', 'Asigne al menos una facultad al Decano.');
            }
            if (! $dean && $this->has('facultad_ids')) {
                $validator->errors()->add('facultad_ids', 'Solo el Decano puede tener estas asignaciones de facultad.');
            }

            $coordinator = $this->has('rol_id')
                ? Role::query()->whereKey($this->input('rol_id'))->where('nombre', 'coordinador')->exists()
                : ($user?->hasRole('coordinador') ?? false);
            $email = (string) $this->input('email', $user?->email ?? '');
            if ($coordinator && ! str_ends_with(strtolower($email), '@ueb.edu.ec')) {
                $validator->errors()->add('email', 'Para un coordinador, ingrese el correo institucional de la UEB terminado en @ueb.edu.ec.');
            }
        }];
    }

    public function messages(): array
    {
        return [
            'nombres.required_with' => 'Ingrese los nombres por separado de los apellidos.',
            'apellidos.required_with' => 'Ingrese los apellidos por separado de los nombres.',
            'email.required' => 'Ingrese el correo electrónico de la cuenta.',
            'email.email' => 'Ingrese un correo válido, por ejemplo usuario@ueb.edu.ec.',
            'email.unique' => 'Ya existe una cuenta registrada con este correo.',
            'cedula.unique' => $this->input('tipo_identificacion', $this->route('user')?->tipo_identificacion ?? 'cedula') === 'pasaporte' ? 'Ya existe una cuenta registrada con este pasaporte.' : 'Ya existe una cuenta registrada con esta cédula.',
            'numero_celular.regex' => 'El celular debe contener exactamente 10 dígitos, sin espacios ni letras.',
            'rol_id.required' => 'Seleccione el rol que tendrá esta cuenta.',
            'rol_id.exists' => 'El rol seleccionado no existe. Actualice la página y seleccione un rol disponible.',
            'nombres_completos.required' => 'Ingrese los nombres y apellidos de la persona.',
        ];
    }
}
