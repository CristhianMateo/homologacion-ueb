<?php

namespace App;

enum AcademicLevel: string
{
    case Primero = '1';
    case Segundo = '2';
    case Tercero = '3';
    case Cuarto = '4';
    case Quinto = '5';
    case Sexto = '6';
    case Septimo = '7';
    case Octavo = '8';
    case Noveno = '9';
    case Decimo = '10';

    public static function normalize(mixed $value): string
    {
        $values = ['primero', 'segundo', 'tercero', 'cuarto', 'quinto', 'sexto', 'septimo', 'octavo', 'noveno', 'decimo'];
        $index = array_search(mb_strtolower(trim((string) $value)), $values, true);

        return $index === false ? (string) $value : (string) ($index + 1);
    }
}
