<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Services\SignatureTrustService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class SignatureConfigurationController extends Controller
{
    public function show(SignatureTrustService $service): JsonResponse
    {
        return response()->json(['data' => $service->status()]);
    }

    public function store(Request $request, SignatureTrustService $service): JsonResponse
    {
        abort_if(app()->isProduction() && ! $request->isSecure(), 400, 'Utiliza HTTPS para configurar la firma.');
        $data = $request->validate(['current_password' => ['required', 'string'], 'confirmar' => ['required', 'accepted'], 'referencia' => ['nullable', 'string', 'max:500'], 'autoridades' => ['nullable', 'required_with:revocaciones', 'file', 'extensions:pem,cer,crt,der', 'max:2048'], 'revocaciones' => ['nullable', 'required_with:autoridades', 'file', 'extensions:pem,crl,der', 'max:16384']]);
        abort_unless(Hash::check($data['current_password'], $request->user()->password), 422, 'La contraseña de tu cuenta es incorrecta.');
        if ($request->hasFile('autoridades')) {
            $service->install($request->file('autoridades'), $request->file('revocaciones'), $request->user()->id, $data['referencia'] ?? 'Configuración administrativa de confianza');
        } else {
            $service->refresh($request->user()->id);
        }

        return response()->json(['message' => 'Confianza y revocaciones actualizadas. Los firmantes pueden usar su archivo y contraseña.', 'data' => $service->status()]);
    }
}
