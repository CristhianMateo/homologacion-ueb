<?php

namespace App\Services;

use App\Contracts\SignedPdfVerifier;
use App\Models\User;

class UnavailableSignedPdfVerifier implements SignedPdfVerifier
{
    public function verify(string $signedPath, string $originalPath, User $expectedSigner): array
    {
        abort(503, 'La integración de firma electrónica verificable está pendiente de configuración. No se registró ninguna firma.');
    }
}
