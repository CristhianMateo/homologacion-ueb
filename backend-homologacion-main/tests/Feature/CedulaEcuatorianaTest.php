<?php

namespace Tests\Feature;

use App\Rules\CedulaEcuatoriana;
use App\Rules\IdentificationNumber;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CedulaEcuatorianaTest extends TestCase
{
    #[DataProvider('validCedulas')]
    public function test_accepts_valid_cedulas_including_exterior_and_zero_verifier(string $cedula): void
    {
        $this->assertTrue(Validator::make(['cedula' => $cedula], ['cedula' => new CedulaEcuatoriana])->passes());
        $this->assertTrue(Validator::make(['cedula' => $cedula], ['cedula' => new IdentificationNumber('cedula')])->passes());
    }

    public static function validCedulas(): array
    {
        return [['0100000009'], ['0200000008'], ['0300000007'], ['3000000004'], ['0100000058'], ['0100000017']];
    }

    #[DataProvider('invalidCedulas')]
    public function test_rejects_invalid_values_with_clear_spanish_message(string $cedula, string $message): void
    {
        $validator = Validator::make(['cedula' => $cedula], ['cedula' => new CedulaEcuatoriana]);
        $this->assertTrue($validator->fails());
        $this->assertStringContainsString($message, $validator->errors()->first('cedula'));
    }

    public static function invalidCedulas(): array
    {
        return [
            ['0000000000', 'provincia'], ['2500000000', 'provincia'], ['3100000000', 'provincia'],
            ['0160000000', 'tercer dígito'], ['0190000000', 'tercer dígito'],
            ['0100000000', 'verificador'], ['010000000', '10 dígitos'], ['01000000099', '10 dígitos'],
            ['01000000A9', '10 dígitos'], ['0100000009\n', '10 dígitos'],
        ];
    }
}
