<?php

namespace App\Services;

use App\Contracts\SignedPdfVerifier;
use App\Models\User;

class FirmaEcSignedPdfVerifier implements SignedPdfVerifier
{
    /** Construct only after authenticating the institution's FirmaEC callback. */
    public function __construct(private array $receipt, private string $requestId) {}

    public function verify(string $signedPath, string $originalPath, User $expectedSigner): array
    {
        $data = $this->receipt;
        abort_unless(($data['firmasValidas'] ?? null) === true && ($data['integridadDocumento'] ?? null) === true && in_array($data['error'] ?? null, [null, '', 'null'], true), 422, 'FirmaEC no acredita una firma válida y un documento íntegro.');
        $certificates = $data['certificado'] ?? [];
        abort_unless(count($certificates) === 1, 422, 'Se requiere una única firma del titular esperado.');
        $certificate = $certificates[0];
        abort_unless(($certificate['certificadoVigente'] ?? null) === true && ($certificate['integridadFirma'] ?? null) === true && ($certificate['certificadoDigitalValido'] ?? null) === true && blank($certificate['fechaRevocado'] ?? null), 422, 'FirmaEC no acredita la vigencia y validez del certificado.');
        abort_unless(($data['cedula'] ?? '') === $expectedSigner->cedula && ($certificate['cedula'] ?? '') === $expectedSigner->cedula, 422, 'El titular del certificado no coincide con la cuenta que autorizó la firma.');
        $evidence = app(PyHankoSignedPdfVerifier::class)->execute(['action' => 'inspect_external_signature', 'signed' => $signedPath, 'original' => $originalPath, 'identity' => $expectedSigner->cedula]);
        abort_unless(is_string($certificate['serial'] ?? null) && hash_equals($evidence['certificate_serial'], $certificate['serial']), 422, 'La validación de FirmaEC no corresponde al certificado incrustado en el PDF.');

        return [...$evidence, 'provider' => 'FirmaEC-institutional-service+pyHanko', 'trust_validated' => true, 'revocation' => 'validated-by-authenticated-FirmaEC-service', 'firmaec_request' => $this->requestId];
    }
}
