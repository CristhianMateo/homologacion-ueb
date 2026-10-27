<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Services\FirmaEcConfiguration;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class FirmaEcConfigurationController extends Controller
{
    public function show(FirmaEcConfiguration $configuration): JsonResponse
    {
        return response()->json(['data' => $configuration->status()])->header('Cache-Control', 'no-store');
    }

    public function store(Request $request, FirmaEcConfiguration $configuration): JsonResponse
    {
        abort_if(app()->isProduction() && ! $request->isSecure(), 400, 'Utiliza HTTPS para configurar FirmaEC.');
        $data = $request->validate([
            'current_password' => ['required', 'string'], 'confirmar' => ['required', 'accepted'],
            'enabled' => ['required', 'boolean'], 'mode' => ['required', Rule::in(['centralizada', 'descentralizada'])],
            'environment' => ['required', Rule::in(['pruebas', 'produccion'])],
            'service_url' => ['nullable', 'required_if:enabled,true', 'string', 'max:500'],
            'api_url' => ['nullable', 'string', 'max:500'],
            'system' => ['nullable', 'required_if:enabled,true', 'string', 'max:80', 'regex:/^[a-zA-Z0-9][a-zA-Z0-9_-]{0,79}$/D'],
            'api_key' => ['nullable', 'string', 'max:512'], 'callback_key' => ['nullable', 'string', 'max:512'],
        ]);
        abort_unless(Hash::check($data['current_password'], $request->user()->password), 422, 'La contraseña de tu cuenta es incorrecta.');
        unset($data['current_password'], $data['confirmar']);
        foreach (['service_url', 'api_url', 'system'] as $field) {
            $data[$field] = rtrim((string) ($data[$field] ?? ''), '/');
        }
        $status = $configuration->save($data, $request->user()->id);

        return response()->json(['message' => $status['available'] ? 'Configuración FirmaEC guardada. La conexión y devolución real deben comprobarse firmando un documento.' : 'Configuración FirmaEC guardada. Completa los requisitos pendientes antes de firmar.', 'data' => $status])->header('Cache-Control', 'no-store');
    }
}
