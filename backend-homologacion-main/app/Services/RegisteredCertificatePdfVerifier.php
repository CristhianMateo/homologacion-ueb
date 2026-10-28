<?php

namespace App\Services;

use App\Contracts\SignedPdfVerifier;
use App\Models\User;

class RegisteredCertificatePdfVerifier implements SignedPdfVerifier
{
    public function verify(string $signedPath, string $originalPath, User $expectedSigner): array
    {
        return app(PyHankoSignedPdfVerifier::class)->execute(['action' => 'verify_registered', 'signed' => $signedPath, 'original' => $originalPath]);
    }
}
