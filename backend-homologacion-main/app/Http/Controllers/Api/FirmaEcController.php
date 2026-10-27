<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\FirmaEcConfiguration;
use App\Services\FirmaEcService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class FirmaEcController extends Controller
{
    public function show(Request $request, int $documento, FirmaEcService $service): JsonResponse
    {
        return response()->json(['data' => $service->current($request->user(), $documento)])->header('Cache-Control', 'no-store');
    }

    public function store(Request $request, int $documento, FirmaEcService $service): JsonResponse
    {
        abort_if(app()->isProduction() && ! $request->isSecure(), 400, 'Utiliza HTTPS para autorizar la firma.');
        $data = $request->validate(['current_password' => ['required', 'string'], 'confirmar' => ['required', 'accepted']]);
        if (! Hash::check($data['current_password'], $request->user()->password)) {
            throw ValidationException::withMessages(['current_password' => 'La contraseña de acceso al sistema UEB no coincide con esta cuenta.']);
        }

        return response()->json(['data' => $service->start($request->user(), $documento)], 201)->header('Cache-Control', 'no-store');
    }

    public function destroy(Request $request, int $documento, string $intento, FirmaEcService $service): JsonResponse
    {
        $service->cancel($request->user(), $documento, $intento);

        return response()->json(['message' => 'Intento cancelado. El documento conserva su estado.']);
    }

    public function callback(Request $request, FirmaEcConfiguration $configuration, FirmaEcService $service): Response
    {
        abort_unless($request->isSecure() || app()->runningUnitTests(), 400, 'El retorno de FirmaEC requiere HTTPS.');
        $settings = $configuration->read();
        abort_unless($settings['enabled'] && filled($settings['callback_key']), 503, 'La recepción FirmaEC no está habilitada.');
        $key = $request->header('X-API-KEY', '');
        abort_unless(is_string($key) && hash_equals($settings['callback_key'], $key), 401, 'Retorno FirmaEC no autorizado.');
        abort_if(strlen($request->getContent()) > 6 * 1024 * 1024, 413, 'El retorno FirmaEC supera el tamaño permitido.');
        abort_unless($request->isJson(), 415, 'FirmaEC debe devolver JSON.');
        $receipt = $request->validate([
            'cedula' => ['required', 'string', 'max:30'],
            'nombreDocumento' => ['required', 'string', 'regex:/^ueb-[0-9a-f-]{36}\.pdf$/D'],
            'archivo' => ['required', 'string', 'max:5592408'],
            'firmasValidas' => ['required', 'boolean'], 'integridadDocumento' => ['required', 'boolean'],
            'error' => ['nullable', 'string', 'max:1000'],
            'certificado' => ['required', 'array', 'size:1'],
            'certificado.0.cedula' => ['required', 'string', 'max:30'],
            'certificado.0.serial' => ['required', 'string', 'regex:/^[0-9]{1,100}$/D'],
            'certificado.0.certificadoVigente' => ['required', 'boolean'],
            'certificado.0.integridadFirma' => ['required', 'boolean'],
            'certificado.0.certificadoDigitalValido' => ['required', 'boolean'],
            'certificado.0.fechaRevocado' => ['nullable', 'string', 'max:100'],
        ]);
        $service->receive($receipt);

        return response('OK', 200)->header('Content-Type', 'text/plain; charset=UTF-8')->header('Cache-Control', 'no-store');
    }
}
