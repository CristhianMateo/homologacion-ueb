<?php

namespace App\Contracts;

use App\Models\User;

interface SignedPdfVerifier
{
    /** Verifica criptografía, identidad, vigencia/revocación y correspondencia con el PDF original.
     * @return array{certificate_fingerprint:string, signed_at:string, verified_hash:string, provider:string}
     */
    public function verify(string $signedPath, string $originalPath, User $expectedSigner): array;
}
