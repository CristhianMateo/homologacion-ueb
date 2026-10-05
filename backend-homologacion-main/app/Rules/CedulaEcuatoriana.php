<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

class CedulaEcuatoriana implements ValidationRule
{
    /**
     * Validar formato, provincia y dígito verificador de una cédula ecuatoriana.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! preg_match('/\A[0-9]{10}\z/', $value)) {
            $fail('La cédula debe contener exactamente 10 dígitos numéricos, sin letras ni espacios.');

            return;
        }
        $province = (int) substr($value, 0, 2);
        if (! (($province >= 1 && $province <= 24) || $province === 30)) {
            $fail('La cédula debe tener un código de provincia entre 01 y 24, o 30 para registros en el exterior.');

            return;
        }
        if ((int) $value[2] > 5) {
            $fail('El tercer dígito de la cédula debe estar entre 0 y 5.');

            return;
        }
        // Módulo 10: los productos mayores a nueve se reducen restando nueve.
        $sum = 0;
        for ($index = 0; $index < 9; $index++) {
            $product = (int) $value[$index] * ($index % 2 === 0 ? 2 : 1);
            $sum += $product > 9 ? $product - 9 : $product;
        }
        if ((10 - $sum % 10) % 10 !== (int) $value[9]) {
            $fail('El dígito verificador de la cédula es incorrecto. Revise el número ingresado.');
        }
    }
}
