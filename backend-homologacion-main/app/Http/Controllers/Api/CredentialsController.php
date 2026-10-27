<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\CoordinatorStudentService;
use App\Services\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CredentialsController extends Controller
{
    public function resend(Request $request, User $user, UserService $service): JsonResponse
    {
        return $this->response($service->resendCredentials($user, $request->user()));
    }

    public function resendStudent(Request $request, int $student, CoordinatorStudentService $students, UserService $service): JsonResponse
    {
        return $this->response($service->resendCredentials($students->editable($request->user(), $student), $request->user()));
    }

    private function response(bool $sent): JsonResponse
    {
        return response()->json(['success' => true, 'credentials_email_sent' => $sent, 'message' => $sent ? 'Enlace temporal para establecer contraseña reenviado. Los enlaces anteriores dejaron de ser válidos.' : 'La cuenta se conserva, pero no se pudo enviar el enlace para establecer contraseña. Revise la configuración del correo y reintente la invitación.']);
    }
}
