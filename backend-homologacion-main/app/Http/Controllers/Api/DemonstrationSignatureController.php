<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\DemonstrationSignatureService;
use App\Services\DocumentSigningService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class DemonstrationSignatureController extends Controller
{
    public function show(Request $request, int $documento, DemonstrationSignatureService $service): JsonResponse
    {
        $doc = app(DocumentSigningService::class)->owned($request->user(), $documento, false);

        return response()->json(['available' => $service->enabledFor($request->user()->id), 'documento' => $doc->id, 'version' => $doc->version, 'sha256' => $doc->sha256]);
    }

    public function store(Request $request, int $documento, DemonstrationSignatureService $service): JsonResponse
    {
        abort_if(app()->isProduction() && ! $request->isSecure(), 400, 'Utiliza HTTPS.');
        abort_unless($service->enabledFor($request->user()->id), 403);
        $data = $request->validate(['current_password' => ['required', 'string'], 'confirmar' => ['required', 'accepted'], 'sha256' => ['required', 'string', 'size:64'], 'version' => ['required', 'integer', 'min:1']]);
        abort_unless(Hash::check($data['current_password'], $request->user()->password), 422, 'La contraseña de acceso no coincide.');
        $service->authorize($request->user(), $documento, $data['sha256'], $data['version']);

        return response()->json(['message' => 'Paso completado correctamente.', 'firma_verificada' => false]);
    }
}
