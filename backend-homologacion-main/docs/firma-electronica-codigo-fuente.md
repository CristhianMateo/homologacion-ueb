# Firma electrónica: anexo de código fuente

Copia de lectura del código local revisado el 1 de noviembre de 2026. Leer primero firma-electronica-guia-completa.md. Los archivos se reproducen completos; algunos incluyen funciones ajenas a la firma porque el módulo comparte servicios y rutas. No es un paquete autónomo: necesita el resto del proyecto. No incluye archivos .env, claves personales ni configuración privada. El PEM incluido contiene certificados públicos de autoridades, no claves privadas.

## backend-homologacion-main/config/signatures.php

SHA-256 del archivo original: `a333957fa9e47199f4672da1b0bbb5883365706a8b9dabe47c47b6f2c48dc24f`

````php
<?php

return [
    'demo_enabled' => (bool) env('SIGNATURE_DEMO_ENABLED', false),
    'demo_users' => array_values(array_filter(array_map('intval', explode(',', (string) env('SIGNATURE_DEMO_USER_IDS', ''))))),
    'enabled' => (bool) env('PDF_SIGNATURE_ENABLED', false),
    'python' => env('PDF_SIGNATURE_PYTHON', base_path('.venv-signing/'.(PHP_OS_FAMILY === 'Windows' ? 'Scripts/python.exe' : 'bin/python'))),
    'trust_roots' => env('PDF_SIGNATURE_TRUST_ROOTS', ''),
    'crls' => env('PDF_SIGNATURE_CRLS', ''),
    'timeout' => 60,
    'firmaec' => [
        'enabled' => (bool) env('FIRMAEC_ENABLED', false),
        'mode' => env('FIRMAEC_MODE', 'descentralizada'),
        'environment' => env('FIRMAEC_ENVIRONMENT', 'pruebas'),
        'service_url' => env('FIRMAEC_SERVICE_URL', ''),
        'api_url' => env('FIRMAEC_API_URL', ''),
        'system' => env('FIRMAEC_SYSTEM', ''),
        'api_key' => env('FIRMAEC_API_KEY', ''),
        'callback_key' => env('FIRMAEC_CALLBACK_KEY', ''),
    ],
    // Web SAPIs can omit SystemRoot from the environment inherited by Python.
    'process_environment' => PHP_OS_FAMILY === 'Windows'
        ? array_filter(['SystemRoot' => getenv('SystemRoot') ?: getenv('SYSTEMROOT')])
        : [],
];

````

## backend-homologacion-main/requirements-signing.txt

SHA-256 del archivo original: `dd75bf2d2a79b937b5b282233742a56c8b1fb5809b2b95a75731fddab9e6393e`

````text
asn1crypto==1.5.1
certifi==2026.10.23
colorama==0.4.6; sys_platform == 'win32'
cffi==2.1.1
charset-normalizer==3.5.2
cryptography==50.0.2
idna==3.20
lxml==6.1.3
oscrypto==1.3.0
pycparser==3.12
pyhanko==0.36.0
pyhanko-certvalidator==0.31.4
qrcode==8.2
requests==2.34.2
tzdata==2026.5
tzlocal==5.4.5
uritools==6.1.3
urllib3==2.8.0

````

## backend-homologacion-main/app/Contracts/SignedPdfVerifier.php

SHA-256 del archivo original: `1466a76a1709cd70a2a3afb192fea800990df715c58337e6398983ff23f6d837`

````php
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

````

## backend-homologacion-main/app/Providers/AppServiceProvider.php

SHA-256 del archivo original: `e6269185624b38f9c901b162280a4cf2bc2e0597194889c5fdaa14f3654b77b5`

````php
<?php

namespace App\Providers;

use App\Contracts\SignedPdfVerifier;
use App\Models\HistorialEstadoSolicitud;
use App\Models\ObservacionDocumentacion;
use App\Models\ResolucionSolicitud;
use App\Observers\StudentActivityObserver;
use App\Services\PyHankoSignedPdfVerifier;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(SignedPdfVerifier::class, PyHankoSignedPdfVerifier::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Event::listen(NotificationSent::class, function ($event): void {
            if ($event->channel !== 'mail') {
                return;
            }
            $transport = config('mail.mailers.'.config('mail.default').'.transport');
            DB::table('notification_delivery_logs')->updateOrInsert(
                ['notification_id' => $event->notification->id, 'channel' => 'mail'],
                ['user_id' => $event->notifiable->id, 'notification_type' => $event->notification::class, 'status' => in_array($transport, ['array', 'log'], true) ? 'simulado' : 'aceptado_por_transporte', 'error_class' => null, 'created_at' => now(), 'updated_at' => now()],
            );
        });
        HistorialEstadoSolicitud::observe(StudentActivityObserver::class);
        ObservacionDocumentacion::observe(StudentActivityObserver::class);
        ResolucionSolicitud::observe(StudentActivityObserver::class);
    }
}

````

## backend-homologacion-main/routes/api.php

SHA-256 del archivo original: `81dbd43fd8839341ce32586b12a2f5cb5de451b7f5924892e864b27975500794`

````php
<?php

use App\Http\Controllers\Api\AcademicDocumentController;
use App\Http\Controllers\Api\Admin\CareerController;
use App\Http\Controllers\Api\Admin\CatalogManagementController;
use App\Http\Controllers\Api\Admin\CoordinatorCareerController;
use App\Http\Controllers\Api\Admin\DashboardController;
use App\Http\Controllers\Api\Admin\FirmaEcConfigurationController;
use App\Http\Controllers\Api\Admin\InstitutionalTemplateController;
use App\Http\Controllers\Api\Admin\ReportController;
use App\Http\Controllers\Api\Admin\RequirementTemplateController;
use App\Http\Controllers\Api\Admin\SignatureConfigurationController;
use App\Http\Controllers\Api\Admin\SolicitudController;
use App\Http\Controllers\Api\Admin\StudentController;
use App\Http\Controllers\Api\Admin\StudentImportController;
use App\Http\Controllers\Api\Admin\UserController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\Coordinator\AnalysisResultController as CoordinatorAnalysisResultController;
use App\Http\Controllers\Api\Coordinator\CatalogController as CoordinatorCatalogController;
use App\Http\Controllers\Api\Coordinator\ComparisonController as CoordinatorComparisonController;
use App\Http\Controllers\Api\Coordinator\CurriculumController as CoordinatorCurriculumController;
use App\Http\Controllers\Api\Coordinator\DocumentController as CoordinatorDocumentController;
use App\Http\Controllers\Api\Coordinator\ReportController as CoordinatorReportController;
use App\Http\Controllers\Api\Coordinator\RequirementController as CoordinatorRequirementController;
use App\Http\Controllers\Api\Coordinator\ResolutionController as CoordinatorResolutionController;
use App\Http\Controllers\Api\Coordinator\SolicitudController as CoordinatorSolicitudController;
use App\Http\Controllers\Api\Coordinator\SolicitudStateController as CoordinatorSolicitudStateController;
use App\Http\Controllers\Api\Coordinator\StudentController as CoordinatorStudentController;
use App\Http\Controllers\Api\Coordinator\StudentRegisterController;
use App\Http\Controllers\Api\Coordinator\SubjectController as CoordinatorSubjectController;
use App\Http\Controllers\Api\Coordinator\SubjectImportController;
use App\Http\Controllers\Api\Coordinator\SyllabusTopicController as CoordinatorSyllabusTopicController;
use App\Http\Controllers\Api\Coordinator\TechnicalReportController as CoordinatorTechnicalReportController;
use App\Http\Controllers\Api\CredentialsController;
use App\Http\Controllers\Api\DemonstrationSignatureController;
use App\Http\Controllers\Api\DocumentSignatureController;
use App\Http\Controllers\Api\FirmaEcController;
use App\Http\Controllers\Api\PasswordController;
use App\Http\Controllers\Api\ProcedureChangeController;
use App\Http\Controllers\Api\Secretary\WorkflowController;
use App\Http\Controllers\Api\Student\AcademicBackgroundController;
use App\Http\Controllers\Api\Student\CatalogController;
use App\Http\Controllers\Api\Student\DocumentController;
use App\Http\Controllers\Api\Student\NotificationController;
use App\Http\Controllers\Api\Student\ProfileController;
use App\Http\Controllers\Api\Student\ResolutionController as StudentResolutionController;
use App\Http\Controllers\Api\Student\SolicitudController as StudentSolicitudController;
use App\Http\Controllers\Api\UserSigningCertificateController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/v1/health', function () {
    return response()->json([
        'success' => true,
        'message' => 'API backend operativa',
        'data' => [
            'service' => 'backend-homologacion',
            'status' => 'ok',
        ],
    ]);
});

Route::prefix('v1')->group(function (): void {
    Route::post('/firmaec/grabar_archivos_firmados', [FirmaEcController::class, 'callback'])->middleware('throttle:30,1')->name('firmaec.callback');
    Route::post('/forgot-password', [PasswordController::class, 'forgot'])->middleware('throttle:5,1');
    Route::post('/reset-password', [PasswordController::class, 'reset'])->middleware('throttle:5,1');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::get('/signature-verifications/{verification}', [UserSigningCertificateController::class, 'verify'])->whereUuid('verification')->middleware('throttle:60,1')->name('signature-verifications.show');

    Route::middleware(['auth:sanctum', 'active', 'password.changed'])->group(function (): void {
        // Solo cambiar la contraseña y cerrar sesión quedan fuera del bloqueo.
        Route::get('/me', [AuthController::class, 'me']);
        Route::middleware('role:coordinador,decano')->group(function (): void {
            Route::get('/document-signatures/{documento}/uploaded-certificate', [UserSigningCertificateController::class, 'authorization'])->whereNumber('documento');
            Route::get('/document-signatures/{documento}/signature-source', [UserSigningCertificateController::class, 'source'])->whereNumber('documento');
            Route::post('/document-signatures/{documento}/uploaded-certificate', [UserSigningCertificateController::class, 'sign'])->whereNumber('documento')->middleware('throttle:5,1,uploaded-certificate-signing');
        });
        Route::post('/logout', [AuthController::class, 'logout'])->withoutMiddleware('password.changed');
        Route::post('/change-password', [PasswordController::class, 'change'])->withoutMiddleware('password.changed')->middleware('throttle:5,1');
        Route::get('/roles', [AuthController::class, 'roles'])->middleware('role:administrador');
        Route::get('/admin/signature-configuration', [SignatureConfigurationController::class, 'show'])->middleware('role:administrador');
        Route::post('/admin/signature-configuration', [SignatureConfigurationController::class, 'store'])->middleware(['role:administrador', 'throttle:5,1']);
        Route::get('/admin/firmaec-configuration', [FirmaEcConfigurationController::class, 'show'])->middleware('role:administrador');
        Route::post('/admin/firmaec-configuration', [FirmaEcConfigurationController::class, 'store'])->middleware(['role:administrador', 'throttle:5,1']);

        Route::prefix('decanato')->middleware('role:coordinador,secretaria,decano')->group(function (): void {
            Route::get('/expedientes', [App\Http\Controllers\Api\Decanato\WorkflowController::class, 'index']);
            Route::get('/solicitudes/{solicitud}', [App\Http\Controllers\Api\Decanato\WorkflowController::class, 'show'])->whereNumber('solicitud');
            Route::get('/solicitudes/{solicitud}/documentos/{documento}/pdf', [App\Http\Controllers\Api\Decanato\WorkflowController::class, 'pdf'])->whereNumber(['solicitud', 'documento']);
            Route::post('/solicitudes/{solicitud}/{accion}', [App\Http\Controllers\Api\Decanato\WorkflowController::class, 'action'])->whereNumber('solicitud')->where('accion', 'remitir-informe|recibir-informe|consejo|borrador|generar-resolucion|remitir-decano|devolver|rectificar|devolver-informe|remitir-final|recibir-final')->middleware('throttle:20,1');
        });

        Route::prefix('student')->name('student.')->middleware('role:estudiante')->group(function (): void {
            Route::get('/catalogo', CatalogController::class)->name('catalogo');
            Route::get('/solicitudes', [StudentSolicitudController::class, 'index'])->name('solicitudes.index');
            Route::post('/solicitudes', [StudentSolicitudController::class, 'store'])->middleware('throttle:20,1')->name('solicitudes.store');
            Route::get('/solicitudes/{solicitud}', [StudentSolicitudController::class, 'show'])->whereNumber('solicitud')->name('solicitudes.show');
            Route::patch('/solicitudes/{solicitud}', [StudentSolicitudController::class, 'update'])->whereNumber('solicitud')->name('solicitudes.update');
            Route::post('/solicitudes/{solicitud}/enviar', [StudentSolicitudController::class, 'submit'])->whereNumber('solicitud')->name('solicitudes.submit');
            Route::get('/solicitudes/{solicitud}/documentos/{documento}/download', [DocumentController::class, 'download'])->whereNumber(['solicitud', 'documento'])->name('documentos.download');
            Route::get('/solicitudes/{solicitud}/resolucion/download', [StudentResolutionController::class, 'download'])->whereNumber('solicitud')->name('resolucion.download');
            Route::get('/solicitudes/{solicitud}/informe/download', [StudentResolutionController::class, 'report'])->whereNumber('solicitud')->name('informe.download');
            Route::get('/notificaciones', [NotificationController::class, 'index'])->name('notificaciones.index');
            Route::patch('/notificaciones/{notificacion}/leer', [NotificationController::class, 'update'])->whereUuid('notificacion')->name('notificaciones.read');
            Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
            Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
            Route::get('/antecedentes', [AcademicBackgroundController::class, 'index'])->name('antecedentes.index');
            Route::post('/antecedentes', [AcademicBackgroundController::class, 'store'])->name('antecedentes.store');
            Route::get('/antecedentes/{antecedente}', [AcademicBackgroundController::class, 'show'])->whereNumber('antecedente')->name('antecedentes.show');
            Route::patch('/antecedentes/{antecedente}', [AcademicBackgroundController::class, 'update'])->whereNumber('antecedente')->name('antecedentes.update');
        });

        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::patch('/notifications/{notificacion}/leer', [NotificationController::class, 'update'])->whereUuid('notificacion');
        Route::get('/document-signatures/{documento}/demonstration', [DemonstrationSignatureController::class, 'show'])->whereNumber('documento')->middleware(['role:coordinador,decano', 'throttle:60,1']);
        Route::post('/document-signatures/{documento}/demonstration', [DemonstrationSignatureController::class, 'store'])->whereNumber('documento')->middleware(['role:coordinador,decano', 'throttle:5,1']);
        Route::post('/document-signatures/{documento}/challenge', [DocumentSignatureController::class, 'challenge'])->whereNumber('documento')->middleware('role:coordinador,decano')->middleware('throttle:5,1');
        Route::get('/document-signatures/{documento}/firmaec', [FirmaEcController::class, 'show'])->whereNumber('documento')->middleware(['role:coordinador,decano', 'throttle:60,1']);
        Route::post('/document-signatures/{documento}/firmaec', [FirmaEcController::class, 'store'])->whereNumber('documento')->middleware(['role:coordinador,decano', 'throttle:5,1']);
        Route::delete('/document-signatures/{documento}/firmaec/{intento}', [FirmaEcController::class, 'destroy'])->whereNumber('documento')->whereUuid('intento')->middleware(['role:coordinador,decano', 'throttle:10,1']);
        Route::post('/document-signatures/{documento}', [DocumentSignatureController::class, 'store'])->whereNumber('documento')->middleware('role:coordinador,decano')->middleware('throttle:5,1');
        Route::prefix('admin')->name('admin.')->middleware('role:administrador')->group(function (): void {
            Route::get('/mail-deliveries', fn (Request $request) => response()->json(['data' => DB::table('notification_delivery_logs')->orderByDesc('id')->limit(100)->get()]));
            Route::get('/institutional-templates', [InstitutionalTemplateController::class, 'index']);
            Route::post('/institutional-templates', [InstitutionalTemplateController::class, 'store'])->middleware('throttle:10,1');
            Route::get('/institutional-templates/{template}/preview', [InstitutionalTemplateController::class, 'preview'])->whereNumber('template');
            Route::get('/institutional-templates/{template}/download', [InstitutionalTemplateController::class, 'download'])->whereNumber('template');
            Route::post('/institutional-templates/{template}/approve', [InstitutionalTemplateController::class, 'approve'])->whereNumber('template');

            Route::get('/student-register/template', [StudentImportController::class, 'template']);
            Route::post('/student-register', [StudentImportController::class, 'store'])->middleware('throttle:20,1');
            Route::get('/student-register', [StudentImportController::class, 'index']);
            Route::patch('/student-register/{registro}', [StudentImportController::class, 'update'])->whereNumber('registro');
            Route::post('/student-imports/preview', [StudentImportController::class, 'preview'])->middleware('throttle:10,1');
            Route::get('/student-imports', [StudentImportController::class, 'history']);
            Route::post('/student-imports/{import}/confirm', [StudentImportController::class, 'confirm'])->whereNumber('import')->middleware('throttle:10,1');
            Route::get('/student-imports/{import}/errors', [StudentImportController::class, 'errors'])->whereNumber('import');

            Route::get('/requirement-templates', [RequirementTemplateController::class, 'index']);
            Route::post('/requirement-templates', [RequirementTemplateController::class, 'store']);
            Route::put('/requirement-templates/{template}', [RequirementTemplateController::class, 'update'])->whereNumber('template');
            Route::delete('/requirement-templates/{template}', [RequirementTemplateController::class, 'destroy'])->whereNumber('template');
            Route::post('/requirement-templates/prepare', [RequirementTemplateController::class, 'prepare'])->middleware('throttle:20,1');
            Route::post('/requirement-templates/assign', [RequirementTemplateController::class, 'assign'])->middleware('throttle:20,1');
            Route::get('/catalogs', [CatalogManagementController::class, 'index']);
            Route::get('/catalogs/{catalog}/{entry}', [CatalogManagementController::class, 'show'])->whereNumber('entry');
            Route::post('/catalogs/{catalog}', [CatalogManagementController::class, 'store']);
            Route::put('/catalogs/{catalog}/{entry}', [CatalogManagementController::class, 'update'])->whereNumber('entry');
            Route::delete('/catalogs/{catalog}/{entry}', [CatalogManagementController::class, 'destroy'])->whereNumber('entry');
            Route::get('/users', [UserController::class, 'index'])->name('users.index');
            Route::post('/users', [UserController::class, 'store'])->name('users.store');
            Route::get('/users/{user}', [UserController::class, 'show'])->name('users.show');
            Route::match(['put', 'patch'], '/users/{user}', [UserController::class, 'update'])->name('users.update');
            Route::patch('/users/{user}/status', [UserController::class, 'updateStatus'])->name('users.status');
            Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
            Route::post('/users/{user}/credentials', [CredentialsController::class, 'resend'])->middleware('throttle:5,1')->name('users.credentials');

            Route::get('/coordinators/{coordinator}/careers', [CoordinatorCareerController::class, 'index'])->name('coordinators.careers.index');
            Route::put('/coordinators/{coordinator}/careers', [CoordinatorCareerController::class, 'update'])->name('coordinators.careers.update');
            Route::get('/careers', CareerController::class)->name('careers.index');

            Route::get('/curricula/subjects-template', [SubjectImportController::class, 'template']);
            Route::get('/curricula', [CoordinatorCurriculumController::class, 'index']);
            Route::post('/curricula', [CoordinatorCurriculumController::class, 'store']);
            Route::get('/curricula/{malla}', [CoordinatorCurriculumController::class, 'show'])->whereNumber('malla');
            Route::match(['put', 'patch'], '/curricula/{malla}', [CoordinatorCurriculumController::class, 'update'])->whereNumber('malla');
            Route::patch('/curricula/{malla}/status', [CoordinatorCurriculumController::class, 'updateStatus'])->whereNumber('malla');
            Route::get('/curricula/{malla}/subjects', [CoordinatorSubjectController::class, 'index'])->whereNumber('malla');
            Route::post('/curricula/{malla}/subjects', [CoordinatorSubjectController::class, 'store'])->whereNumber('malla');
            Route::post('/curricula/{malla}/subjects/import', [SubjectImportController::class, 'store'])->whereNumber('malla')->middleware('throttle:10,1');

            Route::get('/students', [StudentController::class, 'index'])->name('students.index');
            Route::get('/students/{student}', [StudentController::class, 'show'])->name('students.show');

            Route::get('/solicitudes', [SolicitudController::class, 'index'])->name('solicitudes.index');
            Route::get('/solicitudes/{solicitud}', [SolicitudController::class, 'show'])->name('solicitudes.show');
            Route::post('/solicitudes/{solicitud}/resolucion', fn () => abort(403, 'El Administrador no está autorizado para elaborar resoluciones.'))->name('solicitudes.resolucion.store');
            Route::get('/solicitudes/{solicitud}/resolucion/download', fn () => abort(403, 'La consulta de resoluciones corresponde a los roles del trámite.'))->name('solicitudes.resolucion.download');

            Route::get('/reports/solicitudes', [ReportController::class, 'solicitudes'])->name('reports.solicitudes');
            Route::get('/dashboard', DashboardController::class)->name('dashboard');
        });

        Route::prefix('secretary')->middleware('role:secretaria')->group(function (): void {
            Route::patch('/solicitudes/{solicitud}/procedure', [ProcedureChangeController::class, 'update'])->whereNumber('solicitud');
            $controller = WorkflowController::class;
            Route::get('/catalog', [$controller, 'catalog']);
            Route::get('/students', [$controller, 'students']);
            Route::post('/students/{registro}/credentials', [$controller, 'credentials'])->whereNumber('registro')->middleware('throttle:5,1');
            Route::get('/solicitudes', [$controller, 'index']);
            Route::post('/solicitudes', [$controller, 'store'])->middleware('throttle:20,1');
            Route::get('/solicitudes/{solicitud}', [$controller, 'show'])->whereNumber('solicitud');
            Route::post('/solicitudes/{solicitud}/documents/receive-all', [$controller, 'receiveAll'])->whereNumber('solicitud');
            Route::post('/solicitudes/{solicitud}/documents/{document}/receive', [$controller, 'receive'])->whereNumber(['solicitud', 'document']);
            Route::post('/solicitudes/{solicitud}/remit', [$controller, 'remit'])->whereNumber('solicitud');
            Route::post('/solicitudes/{solicitud}/close', [$controller, 'close'])->whereNumber('solicitud');
            Route::post('/solicitudes/{solicitud}/resolution', [$controller, 'resolution'])->whereNumber('solicitud');
            Route::get('/solicitudes/{solicitud}/files/{kind}', [$controller, 'download'])->whereNumber('solicitud')->name('secretary.files.download');
        });

        Route::prefix('coordinator')->name('coordinator.')->middleware('role:coordinador')->group(function (): void {
            Route::get('/solicitudes/{solicitud}/academic-documents', [AcademicDocumentController::class, 'show'])->whereNumber('solicitud');
            Route::post('/solicitudes/{solicitud}/academic-documents', [AcademicDocumentController::class, 'store'])->whereNumber('solicitud');
            Route::get('/solicitudes/{solicitud}/academic-documents/{documento}/pdf', [AcademicDocumentController::class, 'pdf'])->whereNumber(['solicitud', 'documento']);
            Route::get('/solicitudes/{solicitud}/academic-documents/{documento}/edit', [AcademicDocumentController::class, 'edit'])->whereNumber(['solicitud', 'documento']);
            Route::post('/solicitudes/{solicitud}/academic-documents/{documento}/edit', [AcademicDocumentController::class, 'update'])->whereNumber(['solicitud', 'documento']);
            Route::post('/solicitudes/{solicitud}/academic-documents/{documento}/prepare-real-signature', [AcademicDocumentController::class, 'prepareRealSignature'])->whereNumber(['solicitud', 'documento']);

            Route::get('/procedure-change/catalog', [ProcedureChangeController::class, 'catalog']);
            Route::patch('/solicitudes/{solicitud}/procedure', [ProcedureChangeController::class, 'update'])->whereNumber('solicitud');
            Route::get('/student-register/catalog', [StudentRegisterController::class, 'catalog']);
            Route::get('/student-register/cycle-summary', [StudentImportController::class, 'cycleSummary']);
            Route::post('/student-register', [StudentImportController::class, 'store'])->middleware('throttle:20,1');
            Route::patch('/student-register/cycles', [StudentImportController::class, 'assignCycles'])->middleware('throttle:10,1');
            Route::post('/student-register/solicitudes', [StudentRegisterController::class, 'store'])->middleware('throttle:20,1');
            Route::get('/student-register/template', [StudentImportController::class, 'template']);
            Route::get('/student-register', [StudentImportController::class, 'index']);
            Route::patch('/student-register/{registro}', [StudentImportController::class, 'update'])->whereNumber('registro');
            Route::post('/student-imports/preview', [StudentImportController::class, 'preview'])->middleware('throttle:10,1');
            Route::post('/student-imports/{import}/confirm', [StudentImportController::class, 'confirm'])->whereNumber('import')->middleware('throttle:10,1');
            Route::get('/student-imports/{import}/errors', [StudentImportController::class, 'errors'])->whereNumber('import');
            Route::get('/catalogo', CoordinatorCatalogController::class)->name('catalogo');
            Route::get('/requirements', [CoordinatorRequirementController::class, 'index'])->name('requirements.index');
            Route::post('/requirements', [CoordinatorRequirementController::class, 'store'])->middleware('role:administrador')->name('requirements.store');
            Route::put('/requirements/{requirement}', [CoordinatorRequirementController::class, 'update'])->whereNumber('requirement')->middleware('role:administrador')->name('requirements.update');
            Route::delete('/requirements/{requirement}', [CoordinatorRequirementController::class, 'destroy'])->whereNumber('requirement')->middleware('role:administrador')->name('requirements.destroy');
            Route::post('/students/validate', [CoordinatorStudentController::class, 'validateIdentity'])->middleware('throttle:30,1');
            Route::post('/students/{student}/validate', [CoordinatorStudentController::class, 'validateIdentity'])->whereNumber('student')->middleware('throttle:30,1');
            Route::post('/students', [CoordinatorStudentController::class, 'store'])->middleware('throttle:20,1');
            Route::post('/students/{student}/solicitudes', [CoordinatorStudentController::class, 'newSolicitud'])->whereNumber('student')->middleware('throttle:20,1');
            Route::post('/students/{student}/credentials', [CredentialsController::class, 'resendStudent'])->whereNumber('student')->middleware('throttle:5,1');
            Route::put('/students/{student}', [CoordinatorStudentController::class, 'update'])->whereNumber('student');
            Route::delete('/students/{student}', [CoordinatorStudentController::class, 'destroy'])->whereNumber('student');
            Route::patch('/students/{student}/status', [CoordinatorStudentController::class, 'status'])->whereNumber('student');
            Route::get('/students', [CoordinatorStudentController::class, 'index'])->name('students.index');
            Route::get('/students/{student}', [CoordinatorStudentController::class, 'show'])->whereNumber('student')->name('students.show');

            Route::get('/solicitudes', [CoordinatorSolicitudController::class, 'index'])->name('solicitudes.index');
            Route::get('/solicitudes/{solicitud}', [CoordinatorSolicitudController::class, 'show'])->whereNumber('solicitud')->name('solicitudes.show');
            Route::get('/solicitudes/{solicitud}/origin-curricula', [CoordinatorSolicitudController::class, 'originCurricula'])->whereNumber('solicitud');
            Route::get('/solicitudes/{solicitud}/documents', [CoordinatorDocumentController::class, 'index'])->whereNumber('solicitud')->name('solicitudes.documents.index');
            Route::put('/solicitudes/{solicitud}/documents/checklist', [CoordinatorDocumentController::class, 'saveChecklist'])->whereNumber('solicitud')->middleware('throttle:20,1');
            Route::get('/documents/{documento}', [CoordinatorDocumentController::class, 'show'])->whereNumber('documento')->name('documents.show');
            Route::get('/documents/{documento}/download', [CoordinatorDocumentController::class, 'download'])->whereNumber('documento')->name('documents.download');
            Route::post('/solicitudes/{solicitud}/documents/validate', [CoordinatorDocumentController::class, 'validateMany'])->whereNumber('solicitud')->middleware('throttle:20,1');
            Route::patch('/documents/{documento}/review', [CoordinatorDocumentController::class, 'review'])->whereNumber('documento')->name('documents.review');
            Route::post('/documents/{documento}/verification', [CoordinatorDocumentController::class, 'verify'])->whereNumber('documento')->name('documents.verification');

            Route::get('/curricula/subjects-template', [SubjectImportController::class, 'template']);
            Route::post('/curricula/{malla}/subjects/import', [SubjectImportController::class, 'store'])->whereNumber('malla')->middleware('throttle:10,1');
            Route::get('/curricula', [CoordinatorCurriculumController::class, 'index'])->name('curricula.index');
            Route::post('/curricula', [CoordinatorCurriculumController::class, 'store'])->name('curricula.store');
            Route::get('/curricula/{malla}', [CoordinatorCurriculumController::class, 'show'])->whereNumber('malla')->name('curricula.show');
            Route::match(['put', 'patch'], '/curricula/{malla}', [CoordinatorCurriculumController::class, 'update'])->whereNumber('malla')->name('curricula.update');
            Route::patch('/curricula/{malla}/status', [CoordinatorCurriculumController::class, 'updateStatus'])->whereNumber('malla')->name('curricula.status');
            Route::get('/curricula/{malla}/subjects', [CoordinatorSubjectController::class, 'index'])->whereNumber('malla')->name('curricula.subjects.index');
            Route::post('/curricula/{malla}/subjects', [CoordinatorSubjectController::class, 'store'])->whereNumber('malla')->name('curricula.subjects.store');
            Route::get('/subjects/{asignatura}', [CoordinatorSubjectController::class, 'show'])->whereNumber('asignatura')->name('subjects.show');
            Route::match(['put', 'patch'], '/subjects/{asignatura}', [CoordinatorSubjectController::class, 'update'])->whereNumber('asignatura')->name('subjects.update');
            Route::get('/subjects/{asignatura}/syllabus-topics', [CoordinatorSyllabusTopicController::class, 'index'])->whereNumber('asignatura')->name('subjects.syllabus.index');
            Route::post('/subjects/{asignatura}/syllabus-topics', [CoordinatorSyllabusTopicController::class, 'store'])->whereNumber('asignatura')->name('subjects.syllabus.store');
            Route::put('/syllabus-topics/{tema}', [CoordinatorSyllabusTopicController::class, 'update'])->whereNumber('tema')->name('syllabus.update');

            Route::get('/solicitudes/{solicitud}/comparisons', [CoordinatorComparisonController::class, 'index'])->whereNumber('solicitud')->name('solicitudes.comparisons.index');
            Route::post('/solicitudes/{solicitud}/compare-curricula', [CoordinatorComparisonController::class, 'finalize'])->whereNumber('solicitud')->middleware('throttle:10,1')->name('solicitudes.comparisons.finalize');
            Route::post('/solicitudes/{solicitud}/comparisons', [CoordinatorComparisonController::class, 'store'])->whereNumber('solicitud')->name('solicitudes.comparisons.store');
            Route::put('/comparisons/{comparacion}', [CoordinatorComparisonController::class, 'update'])->whereNumber('comparacion')->name('comparisons.update');
            Route::delete('/comparisons/{comparacion}', [CoordinatorComparisonController::class, 'destroy'])->whereNumber('comparacion')->name('comparisons.destroy');
            Route::get('/solicitudes/{solicitud}/result', [CoordinatorAnalysisResultController::class, 'show'])->whereNumber('solicitud')->name('solicitudes.result.show');
            Route::post('/solicitudes/{solicitud}/result', [CoordinatorAnalysisResultController::class, 'store'])->whereNumber('solicitud')->name('solicitudes.result.store');
            Route::post('/solicitudes/{solicitud}/technical-report', [CoordinatorTechnicalReportController::class, 'store'])->whereNumber('solicitud')->name('solicitudes.technical_report.store');
            Route::post('/solicitudes/{solicitud}/technical-report/format', [CoordinatorTechnicalReportController::class, 'updateFormat'])->whereNumber('solicitud');
            Route::get('/solicitudes/{solicitud}/technical-report', [CoordinatorTechnicalReportController::class, 'download'])->whereNumber('solicitud')->name('solicitudes.technical_report.download');
            Route::post('/solicitudes/{solicitud}/state', [CoordinatorSolicitudStateController::class, 'store'])->whereNumber('solicitud')->name('solicitudes.state.store');
            Route::post('/solicitudes/{solicitud}/resolution', [CoordinatorResolutionController::class, 'store'])->whereNumber('solicitud')->name('solicitudes.resolucion.store');
            Route::get('/solicitudes/{solicitud}/resolution/download', [CoordinatorResolutionController::class, 'download'])->whereNumber('solicitud')->name('solicitudes.resolucion.download');
            Route::get('/reports/solicitudes', [CoordinatorReportController::class, 'solicitudes'])->name('reports.solicitudes');
        });
    });
});

````

## backend-homologacion-main/app/Http/Controllers/Api/UserSigningCertificateController.php

SHA-256 del archivo original: `b286403028001dff67ad37301cd0f6b97715c3b8b51f88deb33db94a61fdf170`

````php
<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DocumentSignatureRecord;
use App\Models\ExpedienteDocumento;
use App\Services\DocumentSigningService;
use App\Services\RegisteredCertificateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

class UserSigningCertificateController extends Controller
{
    public function authorization(Request $request, int $documento): JsonResponse
    {
        $doc = app(DocumentSigningService::class)->owned($request->user(), $documento, forRegisteredCertificate: true);
        app(DocumentSigningService::class)->original($doc);

        return response()->json(['data' => ['documento' => $doc->id, 'version' => $doc->version, 'sha256' => $doc->sha256]]);
    }

    public function source(Request $request, int $documento): Response
    {
        $service = app(DocumentSigningService::class);
        $doc = $service->owned($request->user(), $documento, forRegisteredCertificate: true);

        return response($service->original($doc))->header('Content-Type', 'application/pdf')->header('Content-Disposition', 'inline; filename="documento-para-firmar.pdf"')->header('Cache-Control', 'no-store');
    }

    public function sign(Request $request, int $documento, RegisteredCertificateService $service): JsonResponse
    {
        abort_if(app()->isProduction() && ! $request->isSecure(), 400, 'Utiliza HTTPS.');
        $doc = app(DocumentSigningService::class)->owned($request->user(), $documento, forRegisteredCertificate: true);
        $twoSignatures = $doc->tipo === 'informe' && $doc->solicitud->circuito_electronico;
        $data = $request->validate([
            'certificado' => ['required', 'file', 'extensions:p12,pfx', 'max:2048'],
            'certificado_password' => ['required', 'string', 'max:255'],
            'version' => ['required', 'integer', 'min:1'], 'sha256' => ['required', 'string', 'size:64'], 'confirmar' => ['required', 'accepted'],
            'enviar' => ['sometimes', 'boolean'],
            'posicion' => ['required', 'array:pagina,x1,y1,x2,y2'],
            'posicion.pagina' => ['required', 'integer', 'min:1'],
            'posicion.x1' => ['required', 'numeric', 'min:-20000', 'max:20000'],
            'posicion.y1' => ['required', 'numeric', 'min:-20000', 'max:20000'],
            'posicion.x2' => ['required', 'numeric', 'gt:posicion.x1', 'max:20000'],
            'posicion.y2' => ['required', 'numeric', 'gt:posicion.y1', 'max:20000'],
            'segunda_posicion' => [$twoSignatures ? 'required' : 'sometimes', 'array:pagina,x1,y1,x2,y2'],
            'segunda_posicion.pagina' => ['required_with:segunda_posicion', 'integer', 'min:1'],
            'segunda_posicion.x1' => ['required_with:segunda_posicion', 'numeric', 'min:-20000', 'max:20000'],
            'segunda_posicion.y1' => ['required_with:segunda_posicion', 'numeric', 'min:-20000', 'max:20000'],
            'segunda_posicion.x2' => ['required_with:segunda_posicion', 'numeric', 'gt:segunda_posicion.x1', 'max:20000'],
            'segunda_posicion.y2' => ['required_with:segunda_posicion', 'numeric', 'gt:segunda_posicion.y1', 'max:20000'],
        ]);
        $doc = $service->sign($request->user(), $documento, $request->file('certificado'), $data);

        return response()->json(['message' => $doc->remitido_at ? 'Informe firmado y enviado a Secretaría.' : 'PDF firmado y comprobado criptográficamente.', 'data' => ['documento' => $doc->id, 'firma_estado' => $doc->firma_estado, 'revocacion_verificada' => false, 'enviado' => (bool) $doc->remitido_at]]);
    }

    public function verify(Request $request, string $verification): JsonResponse|Response
    {
        $record = DocumentSignatureRecord::where('verification_id', $verification)->firstOrFail();
        $doc = ExpedienteDocumento::findOrFail($record->expediente_documento_id);
        $disk = Storage::disk('local');
        $intact = $doc->ruta_firmado && $disk->exists($doc->ruta_firmado) && hash_equals($record->hash_sha256, hash('sha256', $disk->get($doc->ruta_firmado)));

        if (! $request->expectsJson()) {
            return response()->view('signatures.verification', ['record' => $record, 'document' => $doc, 'intact' => (bool) $intact], $intact ? 200 : 409)->header('Cache-Control', 'no-store')->header('X-Content-Type-Options', 'nosniff');
        }

        return response()->json(['data' => ['documento' => $doc->tipo, 'version' => $doc->version, 'titular' => $record->titular, 'emisor' => $record->emisor, 'firmado_at' => $record->firmado_at, 'hash_sha256' => $record->hash_sha256, 'estado' => $intact ? $record->estado : 'alterado', 'archivo_integro' => (bool) $intact, 'revocacion_verificada' => false]], $intact ? 200 : 409);
    }
}

````

## backend-homologacion-main/app/Http/Controllers/Api/DocumentSignatureController.php

SHA-256 del archivo original: `9590544f8ade385f737e91cb7e72ff040c55edd342e5c5bccef1efccc462e808`

````php
<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ExpedienteDocumento;
use App\Services\DocumentSigningService;
use App\Services\PyHankoSignedPdfVerifier;
use App\Services\SignatureTrustService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DocumentSignatureController extends Controller
{
    private function owned(Request $r, int $documento): ExpedienteDocumento
    {
        return app(DocumentSigningService::class)->owned($r->user(), $documento);
    }

    public function challenge(Request $r, int $documento, PyHankoSignedPdfVerifier $verifier): JsonResponse
    {
        $doc = $this->owned($r, $documento);
        app(SignatureTrustService::class)->ensureCurrent();
        abort_unless($verifier->available(), 503, 'Firma no configurada: faltan autoridades de confianza y listas de revocación vigentes.');
        $token = Crypt::encryptString(json_encode(['documento' => $doc->id, 'hash' => $doc->sha256, 'usuario' => $r->user()->id, 'expira' => now()->addMinutes(5)->timestamp, 'nonce' => Str::random(40)], JSON_THROW_ON_ERROR));

        return response()->json(['challenge' => $token, 'expires_in' => 300, 'documento' => $doc->id, 'version' => $doc->version, 'firmante' => ['nombre' => $r->user()->nombres_completos, 'email' => $r->user()->email]]);
    }

    public function store(Request $r, int $documento, PyHankoSignedPdfVerifier $verifier): JsonResponse
    {
        abort_if(app()->isProduction() && ! $r->isSecure(), 400, 'La firma debe utilizar HTTPS.');
        $doc = $this->owned($r, $documento);
        $data = $r->validate(['challenge' => ['required', 'string'], 'current_password' => ['required', 'string'], 'certificado' => ['required', 'file', 'extensions:p12,pfx', 'max:2048'], 'certificado_password' => ['required', 'string', 'max:255'], 'confirmar' => ['required', 'accepted']]);
        if (! Hash::check($data['current_password'], $r->user()->password)) {
            throw ValidationException::withMessages(['current_password' => 'La contraseña de acceso al sistema UEB no coincide con la cuenta '.$r->user()->email.'. Ingresa la misma contraseña que utilizas para iniciar sesión.']);
        }
        try {
            $challenge = json_decode(Crypt::decryptString($data['challenge']), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            abort(422, 'La autorización de firma no es válida.');
        }
        abort_unless(($challenge['documento'] ?? null) === $doc->id && ($challenge['usuario'] ?? null) === $r->user()->id && ($challenge['expira'] ?? 0) >= now()->timestamp && hash_equals($doc->sha256, $challenge['hash'] ?? ''), 409, 'La autorización caducó o el documento cambió. Revisa la nueva versión.');
        $path = 'firmas-entrada/'.Str::uuid().'.pdf';
        $disk = Storage::disk('local');
        $disk->makeDirectory('firmas-entrada');
        try {
            abort_unless($doc->ruta_pdf && $disk->exists($doc->ruta_pdf) && hash_equals($doc->sha256, hash('sha256', $disk->get($doc->ruta_pdf))), 409, 'El documento original cambió. Genera una nueva versión.');
            $verifier->execute(['action' => 'sign', 'original' => $disk->path($doc->ruta_pdf), 'output' => $disk->path($path), 'identity' => $r->user()->cedula, 'certificate' => base64_encode(file_get_contents($r->file('certificado')->getRealPath())), 'password' => $data['certificado_password']]);
            app(DocumentSigningService::class)->accept($r->user(), $doc, $path, $verifier);

            return response()->json(['message' => 'Firma electrónica verificada. La versión firmada queda protegida.']);
        } catch (\Throwable $exception) {
            DB::table('movimientos_expediente')->insert(['solicitud_id' => $doc->solicitud_id, 'usuario_id' => $r->user()->id, 'tipo' => 'firma_fallida', 'observacion' => 'No se completó la firma verificable del documento '.$doc->id.', versión '.$doc->version.'. No se alteró el expediente.', 'created_at' => now(), 'updated_at' => now()]);
            throw $exception;
        } finally {
            $disk->delete($path);
        }
    }
}

````

## backend-homologacion-main/app/Http/Controllers/Api/FirmaEcController.php

SHA-256 del archivo original: `83ac5a3f1206c103a853f6b992fc771bf7748abe66013ee8d420a10cb3bd1be6`

````php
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

````

## backend-homologacion-main/app/Http/Controllers/Api/DemonstrationSignatureController.php

SHA-256 del archivo original: `77ed3e0ed3886abee343bd8bdeaa17a26cf6bbec5494e4b4bceaf6b39526cae6`

````php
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

````

## backend-homologacion-main/app/Http/Controllers/Api/Admin/SignatureConfigurationController.php

SHA-256 del archivo original: `dc03ca61e4afbcfccf419f52c962b6577fc0695ea19ff899c5c378aea366bebe`

````php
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

````

## backend-homologacion-main/app/Http/Controllers/Api/Admin/FirmaEcConfigurationController.php

SHA-256 del archivo original: `a39ddffc8e4be836ba3bea4f00342aec5c63d994700c52f2b5833f1276aae7ea`

````php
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

````

## backend-homologacion-main/app/Services/RegisteredCertificateService.php

SHA-256 del archivo original: `c0cf627912cc5e455bdd3efded9ea50bb91486f749c0ac9bd3bd3e8f900929d4`

````php
<?php

namespace App\Services;

use App\Models\DocumentSignatureRecord;
use App\Models\ExpedienteDocumento;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class RegisteredCertificateService
{
    private function locked(User $user, Closure $operation): mixed
    {
        try {
            return Cache::lock('user-signing-certificate:'.$user->id, 180)->block(5, $operation);
        } catch (LockTimeoutException) {
            abort(409, 'Hay otra operación de firma en curso. Espera a que termine.');
        }
    }

    private function certificateOperation(User $user, Closure $operation): array
    {
        $key = 'certificate-password-attempts:'.$user->id;
        abort_if(RateLimiter::tooManyAttempts($key, 5), 429, 'Demasiadas contraseñas incorrectas. Intenta nuevamente en 15 minutos.');
        try {
            $result = $operation();
            RateLimiter::clear($key);

            return $result;
        } catch (HttpResponseException $exception) {
            if (($exception->getResponse()->getData(true)['code'] ?? null) === 'SIGN_CERTIFICATE_OPEN_FAILED') {
                RateLimiter::hit($key, 900);
            }
            throw $exception;
        }
    }

    public function sign(User $user, int $documentId, UploadedFile $file, #[\SensitiveParameter] array $data): ExpedienteDocumento
    {
        return $this->locked($user, function () use ($user, $documentId, $file, $data): ExpedienteDocumento {
            try {
                return Cache::lock('document-signature:'.$documentId, 180)->block(5, function () use ($user, $documentId, $file, $data): ExpedienteDocumento {
                    $signing = app(DocumentSigningService::class);
                    $doc = $signing->owned($user, $documentId, forRegisteredCertificate: true);
                    abort_unless($doc->version === (int) $data['version'] && hash_equals((string) $doc->sha256, $data['sha256']), 409, 'El documento cambió. Previsualiza la versión actual antes de firmar.');
                    $signing->original($doc);
                    $disk = Storage::disk('local');
                    $uuid = (string) Str::uuid();
                    $path = 'firmas-entrada/'.$uuid.'.pdf';
                    $disk->makeDirectory('firmas-entrada');
                    $persistedPath = null;
                    try {
                        $evidence = $this->certificateOperation($user, fn () => app(PyHankoSignedPdfVerifier::class)->execute([
                            'action' => 'sign_registered', 'original' => $disk->path($doc->ruta_pdf), 'output' => $disk->path($path),
                            'certificate' => base64_encode(file_get_contents($file->getRealPath())), 'password' => $data['certificado_password'],
                            'position' => $data['posicion'],
                            ...($doc->tipo === 'informe' && $doc->solicitud->circuito_electronico ? ['second_position' => $data['segunda_posicion']] : []),
                            'verification_url' => route('signature-verifications.show', $uuid),
                        ]));

                        return DB::transaction(function () use ($signing, $user, $doc, $path, $evidence, $uuid, $data, &$persistedPath): ExpedienteDocumento {
                            $signing->accept($user, $doc, $path, app(RegisteredCertificatePdfVerifier::class));
                            $signed = $doc->fresh();
                            $persistedPath = $signed->ruta_firmado;
                            DocumentSignatureRecord::create([
                                'verification_id' => $uuid, 'expediente_documento_id' => $signed->id, 'user_id' => $user->id,
                                'titular' => $evidence['certificate_details']['titular'], 'emisor' => $evidence['certificate_details']['emisor'], 'serial' => $evidence['certificate_details']['serial'],
                                'huella_sha256' => $evidence['certificate_fingerprint'], 'hash_sha256' => $signed->firma_sha256,
                                'estado' => $signed->firma_evidencia['verification_status'], 'firmado_at' => $signed->firma_verificada_at,
                                'reporte' => $signed->firma_evidencia,
                            ]);

                            if (! empty($data['enviar'])) {
                                abort_unless($signed->expediente_id && $signed->tipo === 'informe' && $user->hasRole('coordinador'), 422, 'Este documento no tiene una remisión de informe a Secretaría.');
                                app(DecanatoWorkflowService::class)->sendReport($user, $signed->solicitud_id);
                            }

                            return $signed->fresh();
                        });
                    } catch (\Throwable $exception) {
                        if ($persistedPath) {
                            $disk->delete($persistedPath);
                        }
                        throw $exception;
                    } finally {
                        $disk->delete($path);
                    }
                });
            } catch (LockTimeoutException) {
                abort(409, 'El documento ya se está firmando. Espera a que termine.');
            }
        });
    }
}

````

## backend-homologacion-main/app/Services/RegisteredCertificatePdfVerifier.php

SHA-256 del archivo original: `b5395edba9337f1415b4e51feba956af221c15ef1842c638231c1dfbdb31aa09`

````php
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

````

## backend-homologacion-main/app/Services/DocumentSigningService.php

SHA-256 del archivo original: `de9a31cd2b05bbb8f1ae12c1b09ade2ae29885aed1b3a83aa08e30db0e6ff309`

````php
<?php

namespace App\Services;

use App\Contracts\SignedPdfVerifier;
use App\Models\EstadoSolicitud;
use App\Models\ExpedienteDocumento;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DocumentSigningService
{
    public function owned(User $user, int $document, bool $forSigning = true, bool $forDemonstration = false, bool $forRegisteredCertificate = false): ExpedienteDocumento
    {
        abort_unless($user->cuenta_activa && ! $user->must_change_password, 403, 'La cuenta debe estar activa y tener una contraseña definitiva.');
        $doc = ExpedienteDocumento::whereHas('solicitud', function ($query) use ($user): void {
            if ($user->hasRole('coordinador')) {
                $query->where('coordinador_id', $user->id);
            } elseif ($user->hasRole('decano')) {
                $query->whereHas('decanatoExpediente', fn ($e) => $e->where('decano_id', $user->id)->whereIn('facultad_id', $user->facultadesDecano()->where('activa', true)->pluck('facultades.id')));
            } else {
                abort(403);
            }
        })->findOrFail($document);
        abort_unless($doc->tipo === ($user->hasRole('decano') ? 'resolucion' : 'informe'), 403, 'Tu rol no puede firmar este tipo de documento.');
        if (! $forSigning) {
            return $doc;
        }
        abort_unless(! $doc->demostracion_autorizada_at && ! $doc->firma_verificada_at && $doc->solicitud->documentosGenerados()->where('tipo', $doc->tipo)->max('version') === $doc->version, 409, 'La versión ya fue firmada o sustituida.');
        if ($doc->expediente_id) {
            abort_unless($doc->expediente->estado === ($doc->tipo === 'informe' ? 'informe_pendiente_firma' : 'resolucion_enviada'), 409, 'El documento no está en una etapa que permita firmarlo.');
        } else {
            abort_unless($doc->solicitud->isRecognition() && $doc->tipo === 'informe', 409);
        }
        $generatedDemoReport = ($forRegisteredCertificate || ($forDemonstration && app(DemonstrationSignatureService::class)->enabledFor($user->id)))
            && $doc->tipo === 'informe'
            && $doc->plantilla_id === null
            && $doc->autor_id === $user->id
            && filled($doc->ruta_pdf)
            && $doc->solicitud->resultado?->ruta_informe_tecnico === $doc->ruta_pdf
            && in_array(app(SolicitudWorkflowService::class)->currentState($doc->solicitud), ['informe_pendiente_firma', 'decanato_informe_pendiente_firma'], true);
        $generatedDemoResolution = ($forRegisteredCertificate || ($forDemonstration && app(DemonstrationSignatureService::class)->enabledFor($user->id)))
            && $doc->tipo === 'resolucion'
            && $doc->plantilla_id === null
            && ($doc->contenido['generada_automaticamente'] ?? false)
            && $doc->autor_id === $doc->expediente?->secretaria_id;
        if ($generatedDemoResolution) {
            app(DecanatoWorkflowService::class)->assertResolutionCurrent($doc->expediente, $doc);
        }
        abort_unless($generatedDemoReport || $generatedDemoResolution || ($doc->plantilla_id && $doc->plantilla?->validado_at && ! ($doc->contenido['plantilla_provisional'] ?? true)), 409, 'Genera el documento con una plantilla institucional validada antes de firmar.');

        return $doc;
    }

    public function original(ExpedienteDocumento $doc): string
    {
        $disk = Storage::disk('local');
        abort_unless($doc->ruta_pdf && $disk->exists($doc->ruta_pdf), 409, 'El PDF original no está disponible. Genera una nueva versión.');
        $bytes = $disk->get($doc->ruta_pdf);
        abort_unless($doc->sha256 && hash_equals($doc->sha256, hash('sha256', $bytes)), 409, 'El documento original cambió. Genera una nueva versión.');

        return $bytes;
    }

    public function accept(User $user, ExpedienteDocumento $doc, string $path, SignedPdfVerifier $verifier): void
    {
        abort_if($doc->demostracion_autorizada_at, 409, 'Crea una nueva versión para firmarla realmente.');
        if ($doc->expediente_id) {
            app(DecanatoWorkflowService::class)->acceptSignedPdf($user, $doc->id, $path, $verifier);

            return;
        }
        DB::transaction(function () use ($user, $doc, $path, $verifier): void {
            $user = User::lockForUpdate()->findOrFail($user->id);
            $s = $doc->solicitud()->lockForUpdate()->firstOrFail();
            $locked = $this->owned($user, $doc->id, forRegisteredCertificate: $verifier instanceof RegisteredCertificatePdfVerifier);
            $this->original($locked);
            $disk = Storage::disk('local');
            $bytes = $disk->get($path);
            $evidence = $verifier->verify($disk->path($path), $disk->path($locked->ruta_pdf), $user);
            abort_unless(filled($evidence['certificate_fingerprint'] ?? null) && filled($evidence['signed_at'] ?? null) && hash_equals(hash('sha256', $bytes), $evidence['verified_hash'] ?? ''), 422, 'No se pudo acreditar el PDF y firmante esperados.');
            $stored = 'expedientes-firmados/'.Str::uuid().'.pdf';
            abort_unless($disk->put($stored, $bytes), 500);
            $locked->update(['ruta_firmado' => $stored, 'firma_sha256' => $evidence['verified_hash'], 'firma_evidencia' => $evidence, 'firmante_id' => $user->id, 'firma_verificada_at' => now()]);
            $s->historialEstados()->create(['estado_solicitud_id' => EstadoSolicitud::where('nombre', 'terminado')->value('id'), 'usuario_responsable_id' => $user->id, 'observacion' => 'Informe de Reconocimiento firmado y verificado. Disponible para el estudiante.']);
            DB::table('movimientos_expediente')->insert(['solicitud_id' => $s->id, 'usuario_id' => $user->id, 'tipo' => 'firma', 'observacion' => 'Firma del informe de Reconocimiento verificada. Versión '.$locked->version.'.', 'created_at' => now(), 'updated_at' => now()]);
        });
    }
}

````

## backend-homologacion-main/app/Services/DecanatoWorkflowService.php

SHA-256 del archivo original: `003785a9bbcf3a56b5b5d840d07d2281a4d0d96606a7313f3e7585f6b739e29e`

````php
<?php

namespace App\Services;

use App\Contracts\SignedPdfVerifier;
use App\Models\DecanatoExpediente;
use App\Models\EstadoSolicitud;
use App\Models\ExpedienteDocumento;
use App\Models\Solicitud;
use App\Models\User;
use App\Notifications\SolicitudActivityNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DecanatoWorkflowService
{
    public function __construct(private SignedPdfVerifier $verifier) {}

    public function query(User $actor): Builder
    {
        $q = DecanatoExpediente::query()->whereHas('solicitud.tramiteProceso.tipoTramite', fn ($t) => $t->where('nombre', 'homologacion'));
        if ($actor->hasRole('coordinador')) {
            return $q->whereHas('solicitud', fn ($s) => $s->where('coordinador_id', $actor->id));
        }
        if ($actor->hasRole('secretaria')) {
            return $q->whereHas('solicitud', fn ($s) => $s->whereIn('carrera_id', app(SecretaryService::class)->careerIds($actor)))->whereNotNull('informe_enviado_at');
        }
        if ($actor->hasRole('decano')) {
            return $q->where('decano_id', $actor->id)->whereIn('facultad_id', $actor->facultadesDecano()->where('activa', true)->pluck('facultades.id'));
        }
        abort(403);
    }

    public function owned(User $actor, int $solicitudId, bool $lock = false): DecanatoExpediente
    {
        return $this->query($actor)->where('solicitud_id', $solicitudId)->when($lock, fn ($q) => $q->lockForUpdate())->firstOrFail();
    }

    public function begin(User $coordinator, Solicitud $solicitud): DecanatoExpediente
    {
        return DB::transaction(function () use ($coordinator, $solicitud) {
            $s = Solicitud::lockForUpdate()->findOrFail($solicitud->id);
            abort_unless($coordinator->hasRole('coordinador') && $s->coordinador_id === $coordinator->id, 403);
            abort_if($s->isRecognition(), 409, 'Reconocimiento no utiliza Secretaría ni Decanato.');
            if ($existing = $s->decanatoExpediente()->first()) {
                return $existing;
            }
            abort_unless($s->circuito_electronico, 409, 'El expediente utiliza el circuito anterior; requiere una migración administrativa explícita.');
            abort_unless($s->carrera?->facultad_id && $s->secretaria_id, 409, 'Configure facultad y Secretaría responsable antes de iniciar el circuito electrónico.');
            $path = $s->resultado?->ruta_informe_tecnico;
            abort_unless($path && Storage::disk('local')->exists($path), 409, 'Genere primero el informe técnico.');
            $e = DecanatoExpediente::create(['solicitud_id' => $s->id, 'facultad_id' => $s->carrera->facultad_id, 'secretaria_id' => $s->secretaria_id]);
            $prepared = $s->documentosGenerados()->where('tipo', 'informe')->orderByDesc('version')->first();
            if ($prepared) {
                $prepared->update(['expediente_id' => $e->id]);
            } else {
                $e->documentos()->create(['tipo' => 'informe', 'version' => 1, 'autor_id' => $coordinator->id, 'ruta_pdf' => $path, 'sha256' => hash('sha256', Storage::disk('local')->get($path))]);
            }
            $this->event($e, $coordinator, 'informe_pendiente_firma', 'Informe técnico preparado. Pendiente de firma electrónica verificable del Coordinador.');

            return $e;
        });
    }

    public function latest(DecanatoExpediente $e, string $type): ExpedienteDocumento
    {
        return $e->documentos()->where('tipo', $type)->orderByDesc('version')->firstOrFail();
    }

    public function signedPath(ExpedienteDocumento $doc): string
    {
        if ($doc->demostracion_autorizada_at) {
            return app(DemonstrationSignatureService::class)->path($doc);
        }
        abort_unless($doc->firma_verificada_at && $doc->firmante_id && $doc->ruta_firmado && $doc->firma_sha256, 409, 'El documento requiere una firma electrónica verificada.');
        abort_unless(Storage::disk('local')->exists($doc->ruta_firmado) && hash_equals($doc->firma_sha256, hash('sha256', Storage::disk('local')->get($doc->ruta_firmado))), 409, 'No se pudo comprobar la integridad del documento firmado.');

        return $doc->ruta_firmado;
    }

    /** Entrada interna para el adaptador de firma; no acepta indicadores de firma del navegador. */
    public function acceptSignedPdf(User $signer, int $documentId, string $signedPath, ?SignedPdfVerifier $verifier = null): ExpedienteDocumento
    {
        abort_unless($signer->cuenta_activa, 403, 'La cuenta firmante debe estar activa.');

        return DB::transaction(function () use ($signer, $documentId, $signedPath, $verifier) {
            $signer = User::lockForUpdate()->findOrFail($signer->id);
            abort_unless($signer->cuenta_activa, 403, 'La cuenta firmante debe estar activa.');
            $initial = ExpedienteDocumento::findOrFail($documentId);
            $e = $this->owned($signer, $initial->expediente->solicitud_id, true);
            $doc = $this->latest($e, $initial->tipo);
            abort_unless($doc->id === $documentId && ! $doc->demostracion_autorizada_at && ! $doc->firma_verificada_at, 409, 'La versión ya fue firmada o sustituida.');
            $report = $doc->tipo === 'informe';
            abort_unless($report ? ($signer->hasRole('coordinador') && $e->estado === 'informe_pendiente_firma') : ($signer->hasRole('decano') && $e->estado === 'resolucion_enviada'), 409, 'La versión no está disponible para su firma.');
            abort_unless($doc->ruta_pdf && Storage::disk('local')->exists($doc->ruta_pdf), 409, 'Debe generarse el PDF definitivo antes de firmar.');
            abort_unless($doc->sha256 && hash_equals($doc->sha256, hash('sha256', Storage::disk('local')->get($doc->ruta_pdf))), 409, 'El PDF original cambió después de prepararlo. Genere una nueva versión.');
            abort_unless(str_starts_with($signedPath, 'firmas-entrada/') && ! str_contains($signedPath, '..') && Storage::disk('local')->exists($signedPath), 422, 'Archivo de firma no disponible.');
            $bytes = Storage::disk('local')->get($signedPath);
            abort_unless(str_starts_with($bytes, '%PDF-'), 422, 'El documento firmado debe ser un PDF.');
            $evidence = ($verifier ?? $this->verifier)->verify(Storage::disk('local')->path($signedPath), Storage::disk('local')->path($doc->ruta_pdf), $signer);
            abort_unless(filled($evidence['certificate_fingerprint'] ?? null) && filled($evidence['signed_at'] ?? null) && filled($evidence['provider'] ?? null) && hash_equals(hash('sha256', $bytes), $evidence['verified_hash'] ?? ''), 422, 'La verificación no acredita el documento y firmante esperados.');
            $stored = 'expedientes-firmados/'.$doc->id.'-'.Str::uuid().'.pdf';
            abort_unless(Storage::disk('local')->put($stored, $bytes), 500, 'No se pudo conservar el documento firmado.');
            $doc->update(['ruta_firmado' => $stored, 'firma_sha256' => hash('sha256', $bytes), 'firmante_id' => $signer->id, 'firma_verificada_at' => now(), 'firma_evidencia' => $evidence]);
            if (! $report) {
                $this->event($e, $signer, 'resolucion_firmada', 'Resolución firmada electrónicamente por el Decano. Disponible en Secretaría.');
            } else {
                $this->event($e, $signer, null, 'Firma electrónica del informe verificada. Versión '.$doc->version.'.');
            }

            return $doc->refresh();
        });
    }

    public function sendReport(User $actor, int $id): void
    {
        DB::transaction(function () use ($actor, $id) {
            $e = $this->owned($actor, $id, true);
            abort_unless($actor->hasRole('coordinador') && $e->estado === 'informe_pendiente_firma', 409);
            $doc = $this->latest($e, 'informe');
            abort_if($doc->version < $e->informe_version_minima, 409, 'El informe fue devuelto. Genere y firme una nueva versión.');
            $this->signedPath($doc);
            abort_unless(($doc->firmante_id === $actor->id || (app(DemonstrationSignatureService::class)->completed($doc) && $doc->demostracion_usuario_id === $actor->id)), 409, 'El informe debe estar firmado por el Coordinador responsable.');
            $available = User::role('secretaria')->where('cuenta_activa', true)->whereHas('carrerasSecretaria', fn ($q) => $q->whereKey($e->solicitud->carrera_id)->where('activa', true)->whereHas('facultad', fn ($f) => $f->where('activa', true)))->lockForUpdate()->exists();
            abort_unless($available, 409, 'No hay una Secretaría activa y autorizada para recibir el informe de esta carrera.');
            $e->update(['informe_enviado_at' => now()]);
            $doc->update(['remitido_at' => now()]);
            $this->event($e, $actor, 'informe_enviado', 'Informe técnico firmado enviado electrónicamente a Secretaría del Decanato.');
        });
    }

    public function receiveReport(User $actor, int $id): void
    {
        DB::transaction(function () use ($actor, $id) {
            $e = $this->owned($actor, $id, true);
            abort_unless($actor->hasRole('secretaria'), 403);
            if ($e->informe_recibido_at) {
                return;
            }
            abort_unless($e->estado === 'informe_enviado', 409);
            $this->signedPath($this->latest($e, 'informe'));
            $e->update(['informe_recibido_at' => now()]);
            $this->event($e, $actor, 'informe_recibido', 'Secretaría confirmó electrónicamente la recepción del informe firmado.');
        });
    }

    public function council(User $actor, int $id, array $data): void
    {
        DB::transaction(function () use ($actor, $id, $data) {
            $e = $this->owned($actor, $id, true);
            abort_unless($actor->hasRole('secretaria') && in_array($e->estado, ['informe_recibido', 'resolucion_borrador', 'resolucion_devuelta'], true), 409, 'No se puede cambiar la decisión en esta etapa.');
            abort_if($e->documentos()->where('tipo', 'resolucion')->whereNotNull('firma_verificada_at')->exists(), 409, 'Una decisión respaldada por resolución firmada requiere un procedimiento de rectificación.');
            $e->update(['consejo_resultado' => $data['resultado'], 'consejo_fecha' => $data['fecha'], 'consejo_referencia' => $data['referencia']]);
            $this->event($e, $actor, null, 'Decisión oficial del Consejo registrada: '.$data['resultado'].'. Referencia: '.$data['referencia'].'.');
        });
    }

    public function saveResolution(User $actor, int $id, array $data): ExpedienteDocumento
    {
        return DB::transaction(function () use ($actor, $id, $data) {
            $e = $this->owned($actor, $id, true);
            abort_unless($actor->hasRole('secretaria') && in_array($e->estado, ['informe_recibido', 'resolucion_borrador', 'resolucion_devuelta'], true), 409, 'La resolución no está disponible para edición.');
            abort_unless($e->consejo_resultado && $e->consejo_referencia, 409, 'Registre primero la decisión oficial del Consejo.');
            $version = (int) $e->documentos()->where('tipo', 'resolucion')->max('version') + 1;
            $template = isset($data['plantilla_id']) ? app(AcademicDocumentService::class)->templates($e->solicitud, 'resolucion')->findOrFail($data['plantilla_id']) : null;
            $doc = $e->documentos()->create(['plantilla_id' => $template?->id, 'tipo' => 'resolucion', 'version' => $version, 'autor_id' => $actor->id, 'contenido' => [...$data, 'resultado_oficial' => $e->consejo_resultado, 'consejo_fecha' => $e->consejo_fecha->toDateString(), 'consejo_referencia' => $e->consejo_referencia, 'plantilla_provisional' => $template === null, 'plantilla_version' => $template?->version]]);
            $path = 'resoluciones-borradores/'.$doc->id.'-'.Str::uuid().'.pdf';
            abort_unless(Storage::disk('local')->put($path, $template ? app(InstitutionalTemplateService::class)->render($template, app(InstitutionalTemplateService::class)->data($e->solicitud, $data), app(InstitutionalTemplateService::class)->rows($e->solicitud)) : app(AcademicReportPdf::class)->renderResolution($e, $doc->contenido)), 500, 'No se pudo generar la vista previa.');
            $doc->update(['ruta_pdf' => $path, 'sha256' => hash('sha256', Storage::disk('local')->get($path))]);
            $this->event($e, $actor, 'resolucion_borrador', 'Borrador de resolución guardado. Versión '.$version.'. Plantilla provisional.');

            return $doc;
        });
    }

    public function generateResolution(User $actor, int $id): ExpedienteDocumento
    {
        return DB::transaction(function () use ($actor, $id): ExpedienteDocumento {
            $e = $this->owned($actor, $id, true);
            abort_unless($actor->hasRole('secretaria') && in_array($e->estado, ['informe_recibido', 'resolucion_borrador', 'resolucion_devuelta'], true), 409, 'Confirme la recepción del informe antes de generar la resolución.');
            $report = $this->latest($e, 'informe');
            $this->signedPath($report);
            $result = $e->solicitud->resultado;
            abort_unless($result && in_array($result->conclusion_general, ['total', 'parcial', 'rechazada'], true), 409, 'Falta el resultado del análisis académico.');
            $existing = $e->documentos()->where('tipo', 'resolucion')->orderByDesc('version')->first();
            if ($e->estado === 'resolucion_borrador' && ($existing?->contenido['generada_automaticamente'] ?? false)) {
                $this->assertResolutionCurrent($e, $existing);

                return $existing;
            }
            $template = app(AcademicDocumentService::class)->templates($e->solicitud, 'resolucion')->first();
            $version = (int) $e->documentos()->where('tipo', 'resolucion')->max('version') + 1;
            $outcome = $e->consejo_resultado ?? ($result->conclusion_general === 'rechazada' ? 'rechazado' : 'aprobado');
            $data = [
                'numero' => 'RES-'.now('America/Guayaquil')->year.'-EXP-'.$id.'-V'.$version,
                'antecedentes' => 'Solicitud de homologación de '.$e->solicitud->estudiante->nombres_completos.', identificación '.$e->solicitud->estudiante->cedula.', carrera de destino '.$e->solicitud->carrera->nombre.'. Informe técnico versión '.$report->version.' emitido por la Coordinación responsable.',
                'fundamentos' => 'La resolución se sustenta en el informe técnico y las equivalencias registradas en el expediente. Resultado académico: '.$result->conclusion_general.'. Créditos reconocidos: '.$result->total_creditos_reconocidos.'. Cobertura: '.($result->porcentaje_cobertura ?? 0).'%.',
                'disposiciones' => ($outcome === 'aprobado' ? 'Reconocer las asignaturas y créditos detallados en el informe técnico.' : ($outcome === 'rechazado' ? 'No conceder la homologación conforme al resultado documentado.' : 'Devolver el expediente para revisión conforme a la decisión registrada.')).' Remitir la resolución al Decano de la facultad para revisión y firma; posteriormente, a Secretaría y al Coordinador para finalizar el proceso.',
                'generada_automaticamente' => true, 'informe_id' => $report->id, 'informe_sha256' => $report->sha256,
                'resultado_academico' => $result->conclusion_general, 'resultado_oficial' => $outcome,
                'fecha_generacion' => now('America/Guayaquil')->toDateString(),
                'origen_decision' => $e->consejo_resultado ? 'consejo' : 'informe_tecnico',
                'consejo_referencia' => $e->consejo_referencia, 'consejo_fecha' => $e->consejo_fecha?->toDateString(),
                'plantilla_provisional' => $template === null, 'plantilla_version' => $template?->version,
            ];
            $bytes = $template
                ? app(InstitutionalTemplateService::class)->render($template, [...app(InstitutionalTemplateService::class)->data($e->solicitud, $data), 'resultado_oficial' => $outcome], app(InstitutionalTemplateService::class)->rows($e->solicitud))
                : app(AcademicReportPdf::class)->renderResolution($e, $data);
            $path = 'resoluciones-borradores/'.$id.'-'.Str::uuid().'.pdf';
            abort_unless(Storage::disk('local')->put($path, $bytes), 500, 'No se pudo generar la resolución.');
            $doc = $e->documentos()->create(['plantilla_id' => $template?->id, 'tipo' => 'resolucion', 'version' => $version, 'autor_id' => $actor->id, 'contenido' => $data, 'ruta_pdf' => $path, 'sha256' => hash('sha256', $bytes)]);
            $this->event($e, $actor, 'resolucion_borrador', 'Resolución generada automáticamente desde el informe técnico. Versión '.$version.'. Pendiente de revisión y firma del Decano.');

            return $doc;
        });
    }

    public function assertResolutionCurrent(DecanatoExpediente $e, ExpedienteDocumento $doc): void
    {
        if ($doc->contenido['generada_automaticamente'] ?? false) {
            $report = $this->latest($e, 'informe');
            $this->signedPath($report);
            abort_unless(($doc->contenido['informe_id'] ?? null) === $report->id && ($doc->contenido['informe_sha256'] ?? null) === $report->sha256 && ($doc->contenido['resultado_academico'] ?? null) === $e->solicitud->resultado?->conclusion_general, 409, 'El informe cambió. Genere una nueva resolución.');
            if (($doc->contenido['origen_decision'] ?? null) !== 'consejo') {
                abort_if($e->consejo_resultado !== null, 409, 'Se registró una decisión posterior. Genere una nueva resolución.');

                return;
            }
        }
        abort_unless(($doc->contenido['resultado_oficial'] ?? null) === $e->consejo_resultado && ($doc->contenido['consejo_referencia'] ?? null) === $e->consejo_referencia && ($doc->contenido['consejo_fecha'] ?? null) === $e->consejo_fecha?->toDateString(), 409, 'La decisión registrada cambió. Genere una nueva resolución.');
    }

    public function sendResolution(User $actor, int $id, ?int $deanId = null): void
    {
        DB::transaction(function () use ($actor, $id, $deanId) {
            $e = $this->owned($actor, $id, true);
            abort_unless($actor->hasRole('secretaria') && $e->estado === 'resolucion_borrador', 409);
            if ($deanId === null) {
                $deans = User::role('decano')->where('cuenta_activa', true)->whereHas('facultadesDecano', fn ($q) => $q->where('facultades.id', $e->facultad_id)->where('activa', true))->lockForUpdate()->get();
                abort_unless($deans->count() === 1, 422, 'El Administrador debe asignar un único Decano activo a esta facultad.');
                $deanId = $deans->sole()->id;
            }
            $dean = User::lockForUpdate()->findOrFail($deanId);
            abort_unless($dean->cuenta_activa && $dean->hasRole('decano') && $dean->facultadesDecano()->whereKey($e->facultad_id)->where('activa', true)->exists(), 422, 'Seleccione un Decano activo de la facultad del expediente.');
            $this->signedPath($this->latest($e, 'informe'));
            $doc = $this->latest($e, 'resolucion');
            $this->assertResolutionCurrent($e, $doc);
            $e->update(['decano_id' => $dean->id]);
            $doc->update(['remitido_at' => now()]);
            $this->event($e, $actor, 'resolucion_enviada', 'Informe firmado y resolución versión '.$doc->version.' remitidos al Decano para revisión y firma.');
        });
    }

    public function returnResolution(User $actor, int $id, string $reason): void
    {
        DB::transaction(function () use ($actor, $id, $reason) {
            $e = $this->owned($actor, $id, true);
            abort_unless($actor->hasRole('decano') && $e->estado === 'resolucion_enviada', 409);
            abort_if($this->latest($e, 'resolucion')->firma_verificada_at !== null, 409, 'Una resolución firmada no se devuelve para editar.');
            $this->event($e, $actor, 'resolucion_devuelta', 'El Decano devolvió la resolución para corrección: '.$reason);
        });
    }

    public function remitFinal(User $actor, int $id): void
    {
        DB::transaction(function () use ($actor, $id) {
            $e = $this->owned($actor, $id, true);
            abort_unless($actor->hasRole('secretaria') && $e->estado === 'resolucion_firmada', 409, 'Se requiere la resolución firmada por el Decano.');
            $this->signedPath($this->latest($e, 'informe'));
            $resolution = $this->latest($e, 'resolucion');
            $this->signedPath($resolution);
            $this->assertResolutionCurrent($e, $resolution);
            $generatedSignedResolution = ($resolution->contenido['generada_automaticamente'] ?? false) && $resolution->firma_verificada_at && ($resolution->firma_evidencia['provider'] ?? null) === 'pyHanko-0.36.0-registered-certificate';
            abort_if(($resolution->contenido['plantilla_provisional'] ?? true) && ! app(DemonstrationSignatureService::class)->completed($resolution) && ! $generatedSignedResolution, 409, 'La plantilla de resolución aún es provisional. Valide el formato institucional antes de la remisión final.');
            abort_unless(($resolution->firmante_id === $e->decano_id || (app(DemonstrationSignatureService::class)->completed($resolution) && $resolution->demostracion_usuario_id === $e->decano_id)), 409, 'La resolución no está firmada por el Decano responsable.');
            $e->update(['remision_final_at' => now(), 'estado' => 'documentos_remitidos']);
            $this->event($e, $actor, null, 'Informe técnico y resolución remitidos al Coordinador. Pendiente de recepción y finalización.', 'decanato_documentos_remitidos');
        });
    }

    public function returnReport(User $actor, int $id, string $reason): void
    {
        DB::transaction(function () use ($actor, $id, $reason): void {
            $e = $this->owned($actor, $id, true);
            abort_unless($actor->hasRole('secretaria') && in_array($e->estado, ['informe_enviado', 'informe_recibido'], true), 409);
            abort_if($e->consejo_resultado || $e->documentos()->where('tipo', 'resolucion')->exists(), 409, 'La decisión oficial requiere un procedimiento de rectificación independiente.');
            $e->update(['informe_version_minima' => $this->latest($e, 'informe')->version + 1, 'informe_enviado_at' => null, 'informe_recibido_at' => null]);
            $this->event($e, $actor, 'informe_pendiente_firma', 'Secretaría devuelve el informe para crear y firmar una nueva versión: '.$reason);
        });
    }

    public function rectifyResolution(User $actor, int $id, string $reason): void
    {
        DB::transaction(function () use ($actor, $id, $reason): void {
            $e = $this->owned($actor, $id, true);
            abort_unless($actor->hasRole('secretaria') && $e->estado === 'resolucion_firmada' && ! $e->remision_final_at, 409, 'Los documentos ya remitidos requieren un procedimiento institucional de rectificación.');
            $this->event($e, $actor, 'resolucion_devuelta', 'Se solicita una nueva versión de la resolución. La versión firmada anterior se conserva íntegra. Motivo: '.$reason);
        });
    }

    public function receiveFinal(User $actor, int $id): void
    {
        DB::transaction(function () use ($actor, $id) {
            $e = $this->owned($actor, $id, true);
            abort_unless($actor->hasRole('coordinador') && $e->remision_final_at, 409);
            if ($e->coordinador_recibido_at) {
                return;
            }
            $e->update(['coordinador_recibido_at' => now()]);
            $this->signedPath($this->latest($e, 'informe'));
            $resolution = $this->latest($e, 'resolucion');
            $this->signedPath($resolution);
            $this->assertResolutionCurrent($e, $resolution);
            $e->solicitud->update(['cerrado_at' => now()]);
            $this->event($e, $actor, null, 'El Coordinador confirmó los documentos finales y dio por terminado el proceso.', 'terminado');
            if (! app(DemonstrationSignatureService::class)->caseHasDemo($id)) {
                $outcome = $resolution->contenido['resultado_oficial'] ?? $e->consejo_resultado;
                $e->solicitud->estudiante->notify(new SolicitudActivityNotification($id, 'resultado_oficial', 'Tu proceso de homologación ha terminado. Resultado: '.($outcome === 'rechazado' ? 'rechazo' : ($outcome === 'aprobado' ? 'aprobación' : 'devolución para revisión')).'. El informe técnico y la resolución están disponibles.', null, true));
            }
        });
    }

    private function event(DecanatoExpediente $e, User $actor, ?string $state, string $message, ?string $parentState = null): void
    {
        if ($state) {
            $e->update(['estado' => $state]);
            $parentState = 'decanato_'.$state;
        }
        if (app(DemonstrationSignatureService::class)->caseHasDemo($e->solicitud_id)) {
            $message = '[Demostración sin firma criptográfica] '.str_replace(['firmados', 'firmado', 'firmada'], ['autorizados', 'autorizado', 'autorizada'], $message);
        }
        DB::table('movimientos_expediente')->insert(['solicitud_id' => $e->solicitud_id, 'usuario_id' => $actor->id, 'tipo' => 'decanato', 'observacion' => $message, 'created_at' => now(), 'updated_at' => now()]);
        $recipients = match ($state) {
            'informe_enviado', 'resolucion_devuelta', 'resolucion_firmada' => User::role('secretaria')->where('cuenta_activa', true)->whereHas('carrerasSecretaria', fn ($q) => $q->whereKey($e->solicitud->carrera_id)->where('activa', true)->whereHas('facultad', fn ($f) => $f->where('activa', true)))->pluck('id')->all(),
            'informe_recibido', 'informe_pendiente_firma' => [$e->solicitud->coordinador_id],
            'resolucion_enviada' => [$e->decano_id],
            default => $parentState === 'cerrado' ? [$e->solicitud->coordinador_id] : [],
        };
        if (app(DemonstrationSignatureService::class)->caseHasDemo($e->solicitud_id)) {
            $recipients = [];
        }
        foreach (array_unique(array_filter($recipients)) as $recipientId) {
            if ($recipientId === $actor->id) {
                continue;
            }
            User::findOrFail($recipientId)->notify(new SolicitudActivityNotification($e->solicitud_id, $state ?? 'remision_final', $message, 'decanato/'.$e->solicitud_id, true));
        }
        if ($parentState) {
            $s = $e->solicitud;
            $previous = $s->ultimoHistorialEstado()->with('estadoSolicitud')->first()?->estadoSolicitud?->nombre;
            $s->historialEstados()->create(['estado_solicitud_id' => EstadoSolicitud::where('nombre', $parentState)->firstOrFail()->id, 'usuario_responsable_id' => $actor->id, 'etapa_origen' => $previous, 'observacion' => $message]);
        }
    }
}

````

## backend-homologacion-main/app/Services/PyHankoSignedPdfVerifier.php

SHA-256 del archivo original: `1c2e0891d8a352a41d77d57dd6fc89dc87aab4173f2b159377187f19f37787b7`

````php
<?php

namespace App\Services;

use App\Contracts\SignedPdfVerifier;
use App\Models\User;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;

class PyHankoSignedPdfVerifier implements SignedPdfVerifier
{
    public function available(): bool
    {
        return app(SignatureTrustService::class)->status()['available'];
    }

    public function execute(#[\SensitiveParameter] array $payload): array
    {
        $inspection = in_array($payload['action'] ?? '', ['inspect_external_signature', 'inspect_certificate', 'sign_registered', 'verify_registered'], true);
        abort_unless($inspection ? is_file((string) config('signatures.python')) : $this->available(), 503, 'La firma requiere configurar el motor PDF y los datos de validación.');
        $paths = $inspection ? [] : app(SignatureTrustService::class)->paths();
        if (in_array($payload['action'] ?? '', ['sign_registered', 'verify_registered'], true)) {
            $trust = app(SignatureTrustService::class)->paths();
            $configuredRoots = (string) config('signatures.trust_roots');
            $bundledRoots = resource_path('signing/trust/securitydata-ca2.pem');
            $rootPath = $trust['roots'] ?? (is_file($configuredRoots) && is_readable($configuredRoots) ? $configuredRoots : $bundledRoots);
            $paths = is_file($rootPath) && is_readable($rootPath) ? ['roots' => $rootPath] : [];
        }
        $payload = [...$payload, ...$paths];
        $result = Process::env(config('signatures.process_environment', []))->timeout((int) config('signatures.timeout'))->input(json_encode($payload, JSON_THROW_ON_ERROR))->run([config('signatures.python'), resource_path('signing/pdf_signing.py')]);
        $data = json_decode($result->output(), true);
        if (! $result->successful() || ! ($data['ok'] ?? false)) {
            $messages = [
                'SIGN_POSITION_INVALID' => 'La posición de la firma no cabe en la página seleccionada. Coloca el sello dentro del documento.',
                'SIGN_CERTIFICATE_OPEN_FAILED' => 'No se pudo abrir el archivo .p12/.pfx. Comprueba la contraseña del archivo de firma y que el archivo no esté dañado.',
                'SIGN_IDENTITY_MISMATCH' => 'La cédula o pasaporte del certificado no coincide con la identificación de la cuenta que está firmando. Revisa el titular del archivo y los datos de tu cuenta.',
                'SIGN_IDENTITY_UNREADABLE' => 'No se pudo obtener una identificación única del titular en el certificado. Debe revisarse la compatibilidad de sus campos con la entidad emisora.',
                'SIGN_CERTIFICATE_EXPIRED' => 'El certificado o una autoridad de su cadena está vencido. Revisa la vigencia de tu firma y actualiza la cadena de confianza.',
                'SIGN_CERTIFICATE_NOT_YET_VALID' => 'El certificado todavía no está vigente. Comprueba sus fechas y la fecha del servidor.',
                'SIGN_CERTIFICATE_REVOKED' => 'El certificado o una autoridad de su cadena figura revocado. No se puede utilizar para firmar.',
                'SIGN_REVOCATION_UNAVAILABLE' => 'No hay información de revocación vigente suficiente para esta cadena. Actualiza las revocaciones desde Administración → Firma electrónica.',
                'SIGN_CHAIN_UNTRUSTED' => 'La cadena emisora de este certificado no está configurada o está incompleta. Deben cargarse las autoridades y revocaciones que corresponden a la entidad emisora de tu archivo.',
                'SIGN_CERTIFICATE_INVALID' => 'El certificado no superó la validación de confianza, vigencia o uso permitido. Revisa su cadena de certificación.',
                'SIGN_PDF_INTEGRITY' => 'El PDF firmado no coincide íntegramente con esta versión. Genera una nueva versión del documento.',
                'SIGN_PDF_CREATION_ERROR' => 'El certificado se abrió, pero el motor no pudo incorporarlo al PDF. Debe revisarse la compatibilidad del certificado y del documento.',
                'SIGN_PDF_VERIFICATION_ERROR' => 'El PDF se generó, pero no superó la comprobación final de la firma. El documento permanece sin firmar.',
                'SIGN_ENGINE_FAILURE' => 'El motor no pudo completar la firma. Informa al Administrador el código SIGN_ENGINE_FAILURE para revisar la compatibilidad del certificado y el PDF.',
            ];
            $code = isset($messages[$data['error_code'] ?? '']) ? $data['error_code'] : 'SIGN_ENGINE_FAILURE';
            $type = (string) ($data['exception_type'] ?? '');
            $stage = (string) ($data['stage'] ?? '');
            Log::warning('No se completó la firma electrónica.', ['error_code' => $code, 'exception_type' => preg_match('/^[A-Za-z_]{1,80}$/D', $type) ? $type : 'UnknownError', 'stage' => in_array($stage, ['certificate', 'identity', 'chain', 'pdf_sign', 'pdf_verify'], true) ? $stage : 'unknown']);
            if ($code === 'SIGN_IDENTITY_UNREADABLE' && is_array($data['identity_structure'] ?? null)) {
                $reason = $data['identity_structure']['reason'] ?? null;
                $structure = ['reason' => in_array($reason, ['encoding', 'conflicting', 'missing'], true) ? $reason : 'unknown'];
                foreach (['subject_oids', 'extension_oids', 'alternative_oids'] as $key) {
                    $oids = $data['identity_structure'][$key] ?? [];
                    $structure[$key] = is_array($oids) ? array_values(array_filter(array_slice($oids, 0, 40), fn ($oid) => is_string($oid) && preg_match('/^[0-9]+(?:\.[0-9]+){1,25}$/D', $oid) && strlen($oid) <= 150)) : [];
                }
                Log::warning('Estructura de identificación del certificado sin valores personales.', $structure);
            }
            $message = $messages[$code];
            $comparison = $data['identity_comparison'] ?? null;
            if ($code === 'SIGN_IDENTITY_MISMATCH' && is_array($comparison)) {
                $account = $comparison['account'] ?? '';
                $certificate = $comparison['certificate'] ?? '';
                $sources = ['securitydata' => 'identificación Security Data', 'lazzate' => 'identificación Lazzate / eNext', 'documented_holder' => 'identificación del titular', 'subject_serial_number' => 'número de serie del titular'];
                $source = $sources[$comparison['source'] ?? ''] ?? null;
                if (is_string($account) && is_string($certificate) && preg_match('/^\*{4}[A-Z0-9]{0,4}$/D', $account) && preg_match('/^\*{4}[A-Z0-9]{0,4}$/D', $certificate) && $source) {
                    $message .= ' Cuenta: '.$account.'. Identificador leído del archivo: '.$certificate.' ('.$source.').';
                }
            }
            throw new HttpResponseException(response()->json(['success' => false, 'message' => $message, 'code' => $code], 422));
        }

        return $data['evidence'];
    }

    public function verify(string $signedPath, string $originalPath, User $expectedSigner): array
    {
        return $this->execute(['action' => 'verify', 'signed' => $signedPath, 'original' => $originalPath, 'identity' => $expectedSigner->cedula]);
    }
}

````

## backend-homologacion-main/app/Services/SignatureTrustService.php

SHA-256 del archivo original: `26d5f65bbb808424dcf6b1c642517e44e5ba6f4b667c18abc107f7c1efc51404`

````php
<?php

namespace App\Services;

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class SignatureTrustService
{
    public function paths(): ?array
    {
        $roots = (string) config('signatures.trust_roots');
        $crls = (string) config('signatures.crls');
        if ($roots !== '' || $crls !== '') {
            return is_file($roots) && is_readable($roots) && is_file($crls) && is_readable($crls) ? compact('roots', 'crls') : null;
        }
        $manifest = $this->manifest();
        if (! $manifest || Carbon::parse($manifest['valid_until'])->isPast()) {
            return null;
        }
        $disk = Storage::disk('local');
        foreach (['roots', 'crls'] as $key) {
            $path = 'signatures/trust/'.$manifest['version'].'/'.$key.'.pem';
            if (! $disk->exists($path) || ! hash_equals($manifest['hashes'][$key], hash('sha256', $disk->get($path)))) {
                return null;
            }
            $paths[$key] = $disk->path($path);
        }

        return $paths;
    }

    public function manifest(): ?array
    {
        $raw = Storage::disk('local')->get('signatures/trust/active.json');
        $data = $raw ? json_decode($raw, true) : null;
        if (! is_array($data) || ! Str::isUuid($data['version'] ?? '') || ! isset($data['valid_until'], $data['hashes']['roots'], $data['hashes']['crls'])) {
            return null;
        }

        try {
            Carbon::parse($data['valid_until']);
        } catch (\Throwable) {
            return null;
        }

        return $data;
    }

    public function status(): array
    {
        $enabled = (bool) config('signatures.enabled');
        $runtime = is_file((string) config('signatures.python'));
        $configured = $this->paths() !== null;

        return ['available' => $enabled && $runtime && $configured, 'enabled' => $enabled, 'runtime_ready' => $runtime, 'configured' => $configured, 'reason' => ! $enabled ? 'La firma está deshabilitada en el servidor.' : (! $runtime ? 'El motor de firma no está instalado.' : (! $configured ? 'Falta actualizar la confianza y las revocaciones de Security Data desde Administración → Firma electrónica.' : null)), 'configuration' => $this->manifest()];
    }

    public function ensureCurrent(): void
    {
        if (! config('signatures.enabled') || config('signatures.trust_roots') || config('signatures.crls')) {
            return;
        }
        $manifest = $this->manifest();
        if ($manifest && ($manifest['provider'] ?? '') !== 'Security Data CA-2') {
            return;
        }
        if (! $manifest || Carbon::parse($manifest['valid_until'])->lessThan(now()->addHour())) {
            try {
                $this->refresh();
            } catch (\Throwable $exception) {
                if ($this->paths() === null) {
                    throw $exception;
                }
            }
        }
    }

    public function refresh(?int $actorId = null): array
    {
        return $this->install(null, null, $actorId, 'Security Data CA-2: repositorios públicos oficiales');
    }

    public function install(?UploadedFile $roots, ?UploadedFile $crls, ?int $actorId, string $reference): array
    {
        $disk = Storage::disk('local');
        $version = (string) Str::uuid();
        $directory = 'signatures/trust/'.$version;
        $disk->makeDirectory($directory);
        try {
            $rootPath = $directory.'/roots.pem';
            $crlPath = $directory.'/crls.pem';
            if ($roots && $crls) {
                abort_unless($disk->put($rootPath, file_get_contents($roots->getRealPath())) && $disk->put($crlPath, file_get_contents($crls->getRealPath())), 500, 'No se pudo guardar la configuración.');
                $inspection = $this->worker(['action' => 'inspect_trust', 'roots' => $disk->path($rootPath), 'crls' => $disk->path($crlPath)]);
            } else {
                abort_unless($disk->put($rootPath, file_get_contents(resource_path('signing/trust/securitydata-ca2.pem'))), 500);
                $inspection = $this->worker(['action' => 'refresh_securitydata', 'output' => $disk->path($crlPath)]);
            }
            $manifest = [...$inspection, 'version' => $version, 'provider' => $roots ? 'Configuración administrativa' : 'Security Data CA-2', 'updated_by' => $actorId, 'updated_at' => now()->toIso8601String(), 'reference' => $reference, 'hashes' => ['roots' => hash('sha256', $disk->get($rootPath)), 'crls' => hash('sha256', $disk->get($crlPath))]];
            $json = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            abort_unless($disk->put($directory.'/manifest.json', $json), 500);
            File::replace($disk->path('signatures/trust/active.json'), $json);

            return $manifest;
        } catch (\Throwable $exception) {
            $disk->delete([$directory.'/roots.pem', $directory.'/crls.pem', $directory.'/manifest.json']);
            throw $exception;
        }
    }

    public function worker(#[\SensitiveParameter] array $payload): array
    {
        abort_unless(is_file((string) config('signatures.python')), 503, 'El motor de firma no está instalado.');
        $result = Process::env(config('signatures.process_environment', []))->timeout((int) config('signatures.timeout'))->input(json_encode($payload, JSON_THROW_ON_ERROR))->run([config('signatures.python'), resource_path('signing/pdf_signing.py')]);
        $data = json_decode($result->output(), true);
        if (($data['error_code'] ?? '') === 'TRUST_INTERMEDIATE_REVOCATION_MISSING') {
            throw new HttpResponseException(response()->json(['success' => false, 'code' => 'TRUST_INTERMEDIATE_REVOCATION_MISSING', 'message' => 'Falta una CRL o ARL vigente emitida por la CA raíz para comprobar la revocación de la CA intermedia. Solicita ese archivo o su enlace oficial a la entidad emisora. Se conserva la configuración anterior.'], 422));
        }
        abort_unless($result->successful() && ($data['ok'] ?? false), 422, 'No se pudo validar la configuración o consultar las revocaciones. Revisa la cadena de autoridades, su vigencia y la conexión con Security Data.');

        return $data['evidence'];
    }
}

````

## backend-homologacion-main/app/Services/FirmaEcService.php

SHA-256 del archivo original: `500d5898b37afae87155facd93a7c6aa7ccd8badd33335ed0a99d6a4a2733502`

````php
<?php

namespace App\Services;

use App\Models\ExpedienteDocumento;
use App\Models\FirmaEcRequest;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class FirmaEcService
{
    public function __construct(private FirmaEcConfiguration $configuration, private DocumentSigningService $documents) {}

    public function current(User $user, int $document): array
    {
        $this->documents->owned($user, $document, false);
        $attempt = FirmaEcRequest::where('documento_id', $document)->where('user_id', $user->id)->orderByRaw("CASE WHEN status = 'completed' THEN 0 WHEN status = 'pending' THEN 1 ELSE 2 END")->latest('created_at')->latest('id')->first();
        if ($attempt && $attempt->status === 'pending' && $attempt->expires_at->isPast()) {
            $attempt->update(['status' => 'expired', 'launch_url' => null]);
        }
        $status = $this->configuration->status();

        return ['available' => $status['available'], 'reason' => $status['reason'], 'environment' => $status['environment'], 'attempt' => $attempt ? $this->present($attempt) : null];
    }

    public function start(User $user, int $document): array
    {
        abort_unless($this->configuration->status()['available'], 503, 'FirmaEC no está listo. El Administrador debe configurar el servicio institucional, sus claves y la URL HTTPS de retorno.');

        return DB::transaction(function () use ($user, $document): array {
            $user = User::lockForUpdate()->findOrFail($user->id);
            $initial = ExpedienteDocumento::findOrFail($document);
            $initial->solicitud()->lockForUpdate()->firstOrFail();
            $doc = $this->documents->owned($user, $document);
            $identity = $user->cedula;
            abort_unless(is_string($identity) && preg_match('/^[A-Za-z0-9]{5,30}$/D', $identity), 409, 'La cuenta necesita una identificación válida del titular del certificado.');
            $bytes = $this->documents->original($doc);
            abort_if(strlen($bytes) > 4 * 1024 * 1024, 422, 'El documento supera el límite de 4 MB para esta integración.');
            $settings = $this->configuration->read();
            $fingerprint = $this->configuration->fingerprint();
            $id = (string) Str::uuid();
            $name = 'ueb-'.$id.'.pdf';
            try {
                $response = Http::connectTimeout(5)->timeout(25)->withoutRedirecting()->withHeaders(['X-API-KEY' => $settings['api_key'], 'Accept' => 'text/plain'])->post(rtrim($settings['service_url'], '/').'/documentos', ['sistema' => $settings['system'], 'cedula' => $identity, 'documentos' => [['nombre' => $name, 'documento' => base64_encode($bytes)]]]);
            } catch (ConnectionException) {
                $this->fail('FIRMAEC_CONNECTION_FAILED', 'No se pudo conectar con el servicio institucional de FirmaEC. No se registró ninguna firma.', 502);
            }
            if ($response->status() === 403 || $response->status() === 401) {
                $this->fail('FIRMAEC_ACCESS_DENIED', 'El servicio FirmaEC rechazó las credenciales o el nombre del sistema. Debe revisarlos el Administrador.', 502);
            }
            if ($response->status() !== 201 || strlen($response->body()) > 16384) {
                $this->fail('FIRMAEC_INVALID_RESPONSE', 'FirmaEC no aceptó el documento o devolvió una respuesta incompatible. El trámite conserva su estado.', 502);
            }
            $token = trim($response->body());
            if (! preg_match('/^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/D', $token)) {
                $this->fail('FIRMAEC_INVALID_RESPONSE', 'FirmaEC no devolvió una autorización válida.', 502);
            }
            $part = explode('.', $token)[1];
            $claims = json_decode(base64_decode(strtr($part, '-_', '+/'), true) ?: '', true);
            if (! is_array($claims) || ! is_int($claims['exp'] ?? null) || $claims['exp'] <= now()->timestamp || ($claims['cedula'] ?? null) !== $identity || ($claims['sistema'] ?? null) !== $settings['system']) {
                $this->fail('FIRMAEC_INVALID_RESPONSE', 'La autorización devuelta por FirmaEC no corresponde al sistema y titular esperados o está vencida.', 502);
            }
            $parameters = ['token' => $token, 'razon' => 'Firma de '.$doc->tipo.' UEB. Versión '.$doc->version];
            if ($settings['environment'] === 'pruebas') {
                $parameters['pre'] = 'true';
            }
            if ($settings['mode'] === 'descentralizada') {
                $parameters['url'] = rtrim($settings['api_url'], '/');
            }
            $url = 'firmaec://'.$settings['system'].'/firmar?'.http_build_query($parameters, '', '&', PHP_QUERY_RFC3986);
            FirmaEcRequest::where('documento_id', $doc->id)->where('status', 'pending')->update(['status' => 'cancelled', 'launch_url' => null]);
            $attempt = new FirmaEcRequest(['documento_id' => $doc->id, 'user_id' => $user->id, 'version' => $doc->version, 'identity' => $identity, 'original_hash' => $doc->sha256, 'configuration_hash' => $fingerprint, 'remote_name' => $name, 'launch_url' => $url, 'expires_at' => now()->setTimestamp(min($claims['exp'], now()->addMinutes(5)->timestamp))]);
            $attempt->id = $id;
            $attempt->save();

            return $this->present($attempt->refresh());
        });
    }

    public function cancel(User $user, int $document, string $attemptId): void
    {
        $this->documents->owned($user, $document, false);
        DB::transaction(function () use ($user, $document, $attemptId): void {
            $attempt = FirmaEcRequest::whereKey($attemptId)->where('documento_id', $document)->where('user_id', $user->id)->lockForUpdate()->firstOrFail();
            if ($attempt->status === 'pending') {
                $attempt->update(['status' => 'cancelled', 'launch_url' => null]);
            }
        });
    }

    /** Called only by the callback controller after authenticating X-API-KEY. */
    public function receive(array $receipt): void
    {
        $path = 'firmas-entrada/firmaec-'.Str::uuid().'.pdf';
        $disk = Storage::disk('local');
        try {
            DB::transaction(function () use ($receipt, $path, $disk): void {
                $initial = FirmaEcRequest::where('remote_name', $receipt['nombreDocumento'])->firstOrFail();
                $user = User::lockForUpdate()->findOrFail($initial->user_id);
                ExpedienteDocumento::findOrFail($initial->documento_id)->solicitud()->lockForUpdate()->firstOrFail();
                $attempt = FirmaEcRequest::whereKey($initial->id)->lockForUpdate()->firstOrFail();
                $bytes = base64_decode($receipt['archivo'], true);
                abort_unless(is_string($bytes) && strlen($bytes) <= 4 * 1024 * 1024 && str_starts_with($bytes, '%PDF-'), 422, 'FirmaEC no devolvió un PDF permitido.');
                $hash = hash('sha256', $bytes);
                if ($attempt->status === 'completed') {
                    abort_unless(hash_equals($attempt->signed_hash, $hash), 409, 'Este intento ya recibió otro documento.');

                    return;
                }
                abort_unless($attempt->status === 'pending' && $attempt->expires_at->isFuture(), 409, 'El intento fue cancelado o caducó. Inicia una nueva firma.');
                abort_unless(hash_equals($attempt->configuration_hash, $this->configuration->fingerprint()), 409, 'La configuración de FirmaEC cambió. Inicia una nueva firma.');
                abort_unless($user->cedula === $attempt->identity && $receipt['cedula'] === $attempt->identity, 409, 'La identificación de la cuenta cambió o no corresponde al intento.');
                $doc = $this->documents->owned($user, $attempt->documento_id);
                abort_unless($doc->version === $attempt->version && hash_equals($doc->sha256, $attempt->original_hash), 409, 'La versión preparada cambió. Revisa el documento e inicia una nueva firma.');
                $this->documents->original($doc);
                abort_unless($disk->put($path, $bytes), 500, 'No se pudo recibir el PDF firmado.');
                $this->documents->accept($user, $doc, $path, new FirmaEcSignedPdfVerifier($receipt, $attempt->id));
                $attempt->update(['status' => 'completed', 'signed_hash' => $hash, 'completed_at' => now(), 'launch_url' => null, 'error_code' => null]);
            });
        } catch (\Throwable $exception) {
            $code = 'FIRMAEC_RECEIPT_REJECTED';
            if ($exception instanceof HttpResponseException) {
                $response = $exception->getResponse();
                $reported = $response instanceof JsonResponse ? $response->getData(true)['code'] ?? '' : '';
                if (is_string($reported) && preg_match('/^SIGN_[A-Z_]{1,50}$/D', $reported)) {
                    $code = $reported;
                }
            }
            FirmaEcRequest::where('remote_name', $receipt['nombreDocumento'])->where('status', 'pending')->update(['status' => 'failed', 'error_code' => $code, 'launch_url' => null]);
            throw $exception;
        } finally {
            $disk->delete($path);
        }
    }

    private function present(FirmaEcRequest $attempt): array
    {
        return ['id' => $attempt->id, 'documento' => $attempt->documento_id, 'version' => $attempt->version, 'status' => $attempt->status, 'expires_at' => $attempt->expires_at->toIso8601String(), 'launch_url' => $attempt->status === 'pending' ? $attempt->launch_url : null, 'error_code' => $attempt->error_code];
    }

    private function fail(string $code, string $message, int $status): never
    {
        throw new HttpResponseException(response()->json(['success' => false, 'message' => $message, 'code' => $code], $status));
    }
}

````

## backend-homologacion-main/app/Services/FirmaEcConfiguration.php

SHA-256 del archivo original: `9ad4722584bf3fdbd38c2cb7eec0e372a1a81119046e9955cdb2155ceede236f`

````php
<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class FirmaEcConfiguration
{
    private const PATH = 'signatures/firmaec/configuration.enc';

    public function read(): array
    {
        $defaults = config('signatures.firmaec');
        if (! Storage::disk('local')->exists(self::PATH)) {
            return $defaults;
        }
        try {
            return [...$defaults, ...json_decode(Crypt::decryptString(Storage::disk('local')->get(self::PATH)), true, 32, JSON_THROW_ON_ERROR)];
        } catch (\Throwable) {
            abort(503, 'No se puede leer la configuración protegida de FirmaEC. Debe revisarla el Administrador.');
        }
    }

    public function fingerprint(): string
    {
        return hash('sha256', json_encode($this->read(), JSON_THROW_ON_ERROR));
    }

    public function status(): array
    {
        $data = $this->read();
        $runtime = is_file((string) config('signatures.python'));
        $missing = [];
        foreach (['service_url', 'system', 'api_key', 'callback_key'] as $key) {
            if (blank($data[$key] ?? null)) {
                $missing[] = $key;
            }
        }
        if (($data['mode'] ?? '') === 'descentralizada' && blank($data['api_url'] ?? null)) {
            $missing[] = 'api_url';
        }
        $callback = rtrim(config('app.url'), '/').route('firmaec.callback', [], false);
        $secure = $this->secureUrl($callback);
        $valid = $this->secureUrl($data['service_url'] ?? '') && (($data['mode'] ?? '') !== 'descentralizada' || $this->secureUrl($data['api_url'] ?? ''));
        $valid = $valid && in_array($data['mode'], ['centralizada', 'descentralizada'], true) && in_array($data['environment'], ['pruebas', 'produccion'], true) && preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_-]{0,79}$/D', $data['system']);
        foreach (['api_key', 'callback_key'] as $key) {
            $valid = $valid && is_string($data[$key]) && strlen($data[$key]) >= 16 && strlen($data[$key]) <= 512 && ! preg_match('/[\x00-\x20\x7f]/', $data[$key]);
        }
        $valid = $valid && ! hash_equals($data['api_key'], $data['callback_key']);
        $ready = count($missing) === 0 && $runtime && $secure && $valid;

        return [
            'enabled' => (bool) $data['enabled'], 'configured' => $ready,
            'available' => (bool) $data['enabled'] && $ready,
            'mode' => $data['mode'], 'environment' => $data['environment'],
            'service_url' => $data['service_url'], 'api_url' => $data['api_url'], 'system' => $data['system'],
            'api_key_configured' => filled($data['api_key']), 'callback_key_configured' => filled($data['callback_key']),
            'callback_url' => $callback, 'callback_https' => $secure, 'runtime_ready' => $runtime,
            'missing' => $missing,
            'reason' => ! $data['enabled'] ? 'FirmaEC todavía no está habilitado por el Administrador.' : (! $ready ? 'Completa los datos del servicio FirmaEC y configura una URL HTTPS pública del sistema para recibir el documento firmado.' : null),
            'updated_at' => $data['updated_at'] ?? null,
        ];
    }

    public function save(#[\SensitiveParameter] array $data, int $actor): array
    {
        $previous = $this->read();
        $data['api_key'] = filled($data['api_key'] ?? null) ? $data['api_key'] : $previous['api_key'];
        $data['callback_key'] = filled($data['callback_key'] ?? null) ? $data['callback_key'] : $previous['callback_key'];
        if ($data['enabled']) {
            $errors = [];
            foreach (['api_key', 'callback_key'] as $key) {
                if (strlen($data[$key]) < 16 || strlen($data[$key]) > 512 || preg_match('/[\x00-\x20\x7f]/', $data[$key])) {
                    $errors[$key] = 'Introduce una clave institucional de al menos 16 caracteres, sin espacios ni saltos de línea.';
                }
            }
            if (! $this->secureUrl($data['service_url'])) {
                $errors['service_url'] = 'Utiliza la URL HTTPS del servicio FirmaEC, sin credenciales, parámetros ni fragmentos.';
            }
            if ($data['mode'] === 'descentralizada' && ! $this->secureUrl($data['api_url'] ?? '')) {
                $errors['api_url'] = 'La modalidad descentralizada necesita la URL HTTPS del componente API de FirmaEC.';
            }
            if (hash_equals($data['api_key'], $data['callback_key'])) {
                $errors['callback_key'] = 'Utiliza una clave de retorno diferente de la clave de envío.';
            }
            if ($errors) {
                throw ValidationException::withMessages($errors);
            }
        }
        $disk = Storage::disk('local');
        $disk->makeDirectory('signatures/firmaec');
        $settings = [...$data, 'updated_by' => $actor, 'updated_at' => now()->toIso8601String()];
        File::replace($disk->path(self::PATH), Crypt::encryptString(json_encode($settings, JSON_THROW_ON_ERROR)), 0600);

        return $this->status();
    }

    private function secureUrl(string $url): bool
    {
        $parts = parse_url($url);

        return filter_var($url, FILTER_VALIDATE_URL) && ($parts['scheme'] ?? '') === 'https' && isset($parts['host']) && ! isset($parts['query']) && ! isset($parts['fragment']) && ! isset($parts['user']) && ! isset($parts['pass']);
    }
}

````

## backend-homologacion-main/app/Services/FirmaEcSignedPdfVerifier.php

SHA-256 del archivo original: `11f3bd26d7af0b97b342f81ba1c80152a452d5993379f2ac9449fca99a350945`

````php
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

````

## backend-homologacion-main/app/Services/DemonstrationSignatureService.php

SHA-256 del archivo original: `6d3c3dcab5b661bedd73534286c8064173811ca63f31595b90b1982d3877e693`

````php
<?php

namespace App\Services;

use App\Models\EstadoSolicitud;
use App\Models\ExpedienteDocumento;
use App\Models\Solicitud;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class DemonstrationSignatureService
{
    public function enabledFor(int $userId): bool
    {
        if (! config('signatures.demo_enabled')) {
            return false;
        }

        $allowedUsers = config('signatures.demo_users', []);
        if ($allowedUsers !== [] && ! in_array($userId, $allowedUsers, true)) {
            return false;
        }

        return User::whereKey($userId)->whereHas('roles', fn ($query) => $query->whereIn('roles.nombre', ['coordinador', 'decano']))->exists();
    }

    public function completed(ExpedienteDocumento $doc): bool
    {
        return $doc->demostracion_autorizada_at !== null && $this->enabledFor((int) $doc->demostracion_usuario_id) && $doc->demostracion_sha256 && hash_equals($doc->demostracion_sha256, (string) $doc->sha256);
    }

    public function caseHasDemo(int $solicitudId): bool
    {
        return ExpedienteDocumento::where('solicitud_id', $solicitudId)->orderByDesc('version')->get(['tipo', 'version', 'demostracion_autorizada_at'])->unique('tipo')->contains(fn ($doc) => $doc->demostracion_autorizada_at !== null);
    }

    public function path(ExpedienteDocumento $doc): string
    {
        abort_unless($this->completed($doc), 409, 'La autorización de demostración no está habilitada. Se requiere una nueva versión para firma real.');
        $bytes = app(DocumentSigningService::class)->original($doc);
        abort_unless(hash_equals($doc->demostracion_sha256, hash('sha256', $bytes)), 409, 'El documento de prueba cambió.');

        return $doc->ruta_pdf;
    }

    public function authorize(User $user, int $id, string $hash, int $version): void
    {
        abort_unless($this->enabledFor($user->id), 403, 'La cuenta no está habilitada para demostraciones.');
        DB::transaction(function () use ($user, $id, $hash, $version): void {
            $user = User::lockForUpdate()->findOrFail($user->id);
            $initial = ExpedienteDocumento::findOrFail($id);
            $s = Solicitud::lockForUpdate()->findOrFail($initial->solicitud_id);
            if ($initial->expediente_id) {
                $s->decanatoExpediente()->lockForUpdate()->firstOrFail();
            }
            $doc = app(DocumentSigningService::class)->owned($user, $id, forDemonstration: true);
            abort_unless($doc->version === $version && hash_equals((string) $doc->sha256, $hash), 409, 'La versión revisada cambió.');
            app(DocumentSigningService::class)->original($doc);
            $doc->update(['demostracion_autorizada_at' => now(), 'demostracion_usuario_id' => $user->id, 'demostracion_sha256' => $hash]);
            DB::table('movimientos_expediente')->insert(['solicitud_id' => $s->id, 'usuario_id' => $user->id, 'tipo' => 'firma_demo', 'observacion' => 'Paso de firma autorizado para demostración. Documento '.$doc->id.', versión '.$doc->version.'. Sin firma criptográfica ni validez oficial.', 'created_at' => now(), 'updated_at' => now()]);
            if ($doc->expediente_id && $doc->tipo === 'resolucion') {
                $doc->expediente->update(['estado' => 'resolucion_firmada']);
                $state = 'decanato_resolucion_firmada';
            } elseif (! $doc->expediente_id) {
                $state = 'terminado';
            } else {
                $state = null;
            }
            if ($state) {
                $s->historialEstados()->create(['estado_solicitud_id' => EstadoSolicitud::where('nombre', $state)->firstOrFail()->id, 'usuario_responsable_id' => $user->id, 'observacion' => 'Avance de demostración autorizado. No acredita firma electrónica ni aprobación oficial.']);
            }
        });
    }
}

````

## backend-homologacion-main/app/Models/ExpedienteDocumento.php

SHA-256 del archivo original: `b9255d39c475016980ae500734fd732aac56dea955ed6a22046fe48cbfd83c86`

````php
<?php

namespace App\Models;

use App\Services\DemonstrationSignatureService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExpedienteDocumento extends Model
{
    protected static function booted(): void
    {
        static::creating(function (self $doc): void {
            if (! $doc->solicitud_id && $doc->expediente_id) {
                $doc->solicitud_id = DecanatoExpediente::findOrFail($doc->expediente_id)->solicitud_id;
            }
        });
        static::updating(function (self $doc): void {
            if (($doc->getOriginal('firma_verificada_at') || $doc->getOriginal('demostracion_autorizada_at')) && $doc->isDirty(['contenido', 'ruta_pdf', 'sha256', 'ruta_firmado', 'firma_sha256', 'firmante_id', 'plantilla_id', 'solicitud_id', 'expediente_id', 'tipo', 'version'])) {
                abort(409, 'La versión firmada es inmutable. Crea una nueva versión para corregirla.');
            }
        });
    }

    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(Solicitud::class);
    }

    public function plantilla(): BelongsTo
    {
        return $this->belongsTo(InstitutionalTemplate::class, 'plantilla_id');
    }

    protected $appends = ['paso_firma_completado', 'firma_estado', 'firma_revocacion_verificada'];

    public function getFirmaEstadoAttribute(): ?string
    {
        return $this->firma_verificada_at ? ($this->firma_evidencia['verification_status'] ?? 'valida') : null;
    }

    public function getFirmaRevocacionVerificadaAttribute(): ?bool
    {
        return $this->firma_verificada_at && array_key_exists('revocation_checked', $this->firma_evidencia ?? []) ? (bool) $this->firma_evidencia['revocation_checked'] : null;
    }

    public function getPasoFirmaCompletadoAttribute(): bool
    {
        return $this->firma_verificada_at !== null || app(DemonstrationSignatureService::class)->completed($this);
    }

    protected $guarded = ['id'];

    protected $hidden = ['ruta_pdf', 'ruta_firmado', 'firma_evidencia'];

    protected function casts(): array
    {
        return ['contenido' => 'array', 'firma_evidencia' => 'array', 'remitido_at' => 'datetime', 'firma_verificada_at' => 'datetime', 'demostracion_autorizada_at' => 'datetime'];
    }

    public function expediente(): BelongsTo
    {
        return $this->belongsTo(DecanatoExpediente::class, 'expediente_id');
    }
}

````

## backend-homologacion-main/app/Models/DocumentSignatureRecord.php

SHA-256 del archivo original: `71d1a7f3de262602fd18fac472ea95ba6695ecc260510f615e6a6fb649107365`

````php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DocumentSignatureRecord extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['reporte' => 'array', 'firmado_at' => 'immutable_datetime'];
    }
}

````

## backend-homologacion-main/app/Models/FirmaEcRequest.php

SHA-256 del archivo original: `84b3b7437177063b72051a58878564063a6488a181fb8ea10abb29095e49c7d7`

````php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FirmaEcRequest extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = ['id'];

    protected $hidden = ['identity', 'configuration_hash', 'launch_url'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'completed_at' => 'datetime', 'launch_url' => 'encrypted'];
    }
}

````

## backend-homologacion-main/app/Models/UserSigningCertificate.php

SHA-256 del archivo original: `a42e315ed5f803d4d2b22a85b71c71dd8cca01e69637e4f85f3d9c746cdb37e9`

````php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserSigningCertificate extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['ruta_archivo'];

    protected function casts(): array
    {
        return ['valido_desde' => 'immutable_datetime', 'valido_hasta' => 'immutable_datetime', 'registrado_at' => 'immutable_datetime'];
    }
}

````

## backend-homologacion-main/resources/signing/pdf_signing.py

SHA-256 del archivo original: `18cd5752c650fc547cbcd33720da260dad87363cbce65384bab91df7da271596`

````python
"""PAdES signing worker. Secrets enter through stdin and stay in process memory."""
import base64
import asyncio
import hashlib
import io
import json
import logging
import re
import sys
from datetime import datetime, timezone
from pathlib import Path

from asn1crypto import core, crl, pem
from cryptography import x509
from pyhanko.keys import load_certs_from_pemder
from pyhanko.pdf_utils.incremental_writer import IncrementalPdfFileWriter
from pyhanko.pdf_utils import generic
from pyhanko.pdf_utils.reader import PdfFileReader
from pyhanko.sign import signers
from pyhanko.sign.diff_analysis import DEFAULT_DIFF_POLICY, DiffResult, ModificationLevel
from pyhanko.sign.diff_analysis.policies import StandardDiffPolicy
from pyhanko.sign.diff_analysis.rules.file_structure_rules import CatalogModificationRule
from pyhanko.sign.signers.pdf_signer import DSSContentSettings, SigDSSPlacementPreference
from pyhanko.sign.fields import MDPPerm, SigSeedSubFilter
from pyhanko.sign.fields import SigFieldSpec
from pyhanko.stamp import QRStampStyle
from pyhanko.pdf_utils.text import TextBoxStyle
from pyhanko.sign.validation import validate_pdf_signature
from pyhanko.sign.validation.status import SignatureCoverageLevel
from pyhanko_certvalidator import CertificateValidator, ValidationContext
from pyhanko_certvalidator.errors import ExpiredError, InsufficientRevinfoError, NotYetValidError, PathBuildingError, PathValidationError, RevokedError
from securitydata_trust import TrustFailure, inspect as inspect_trust, refresh as refresh_trust


class SignatureFailure(ValueError):
    def __init__(self, code, identity_comparison=None, identity_reason=None):
        self.code = code
        self.identity_comparison = identity_comparison
        self.identity_reason = identity_reason
        super().__init__(code)


def run_stage(name, callback):
    try:
        return callback()
    except Exception as exception:
        exception.signing_stage = getattr(exception, 'signing_stage', name)
        raise


def failure_code(exception):
    current, seen = exception, set()
    while current is not None and id(current) not in seen:
        seen.add(id(current))
        if isinstance(current, (SignatureFailure, TrustFailure)):
            return current.code
        for kind, code in [(RevokedError, 'SIGN_CERTIFICATE_REVOKED'), (ExpiredError, 'SIGN_CERTIFICATE_EXPIRED'), (NotYetValidError, 'SIGN_CERTIFICATE_NOT_YET_VALID'), (InsufficientRevinfoError, 'SIGN_REVOCATION_UNAVAILABLE'), (PathBuildingError, 'SIGN_CHAIN_UNTRUSTED'), (PathValidationError, 'SIGN_CERTIFICATE_INVALID')]:
            if isinstance(current, kind):
                return code
        current = current.__cause__ or current.__context__
    return {'certificate': 'SIGN_CERTIFICATE_OPEN_FAILED', 'identity': 'SIGN_IDENTITY_UNREADABLE', 'chain': 'SIGN_CERTIFICATE_INVALID', 'pdf_sign': 'SIGN_PDF_CREATION_ERROR', 'pdf_verify': 'SIGN_PDF_VERIFICATION_ERROR'}.get(getattr(exception, 'signing_stage', ''), 'SIGN_ENGINE_FAILURE')


def identity_text(raw):
    for _ in range(3):
        if isinstance(raw, str):
            return raw
        if not isinstance(raw, bytes):
            break
        try:
            raw = core.Asn1Value.load(raw, strict=True).native
        except ValueError:
            text = raw.decode('utf-8')
            if text.isprintable():
                return text
            break
    raise SignatureFailure('SIGN_IDENTITY_UNREADABLE', identity_reason='encoding')


def context(roots_path, crls_path):
    certificates = list(load_certs_from_pemder([roots_path]))
    roots = [certificate for certificate in certificates if certificate.subject == certificate.issuer]
    if not roots:
        raise ValueError("No configured trust roots")
    raw = Path(crls_path).read_bytes()
    revocations = (
        [crl.CertificateList.load(data) for _, _, data in pem.unarmor(raw, multiple=True)]
        if pem.detect(raw) else [crl.CertificateList.load(raw)]
    )
    # Only administrator-managed trust and revocation data. No network requests to
    # URLs supplied by untrusted certificates. Missing/expired CRLs fail closed.
    return ValidationContext(
        trust_roots=roots, other_certs=[certificate for certificate in certificates if certificate not in roots], crls=revocations, allow_fetching=False,
        revocation_mode="require",
    )


def identity(certificate, expected):
    try:
        return check_identity(certificate, expected)
    except SignatureFailure as exception:
        if exception.code == 'SIGN_IDENTITY_UNREADABLE':
            parsed = x509.load_der_x509_certificate(certificate.dump())
            exception.identity_structure = {
                'reason': exception.identity_reason,
                'subject_oids': [attribute.oid.dotted_string for attribute in parsed.subject],
                'extension_oids': [extension.oid.dotted_string for extension in parsed.extensions],
                'alternative_oids': [],
            }
            for extension in parsed.extensions:
                if isinstance(extension.value, x509.SubjectAlternativeName):
                    for name in extension.value:
                        if isinstance(name, x509.OtherName):
                            exception.identity_structure['alternative_oids'].append(name.type_id.dotted_string)
                        elif isinstance(name, x509.DirectoryName):
                            exception.identity_structure['alternative_oids'].extend(attribute.oid.dotted_string for attribute in name.value)
        raise


def check_identity(certificate, expected):
    parsed = x509.load_der_x509_certificate(certificate.dump())
    holder_oids = {x509.ObjectIdentifier('1.3.6.1.4.1.37746.3.1'): 'securitydata', x509.ObjectIdentifier('1.3.6.1.4.1.59382.3.1'): 'lazzate'}
    identifiers, sources = [], set()

    def collect(value, oid):
        identifiers.append(value)
        sources.add(holder_oids[oid])

    for oid in holder_oids:
        for attribute in parsed.subject.get_attributes_for_oid(oid):
            collect(attribute.value, oid)
    for extension in parsed.extensions:
        if extension.oid in holder_oids:
            collect(identity_text(extension.value.value), extension.oid)
        elif isinstance(extension.value, x509.SubjectAlternativeName):
            for name in extension.value:
                if isinstance(name, x509.OtherName) and name.type_id in holder_oids:
                    collect(identity_text(name.value), name.type_id)
                elif isinstance(name, x509.DirectoryName):
                    for oid in holder_oids:
                        for attribute in name.value.get_attributes_for_oid(oid):
                            collect(attribute.value, oid)
    source = next(iter(sources)) if len(sources) == 1 else 'documented_holder'
    if not identifiers:
        source = 'subject_serial_number'
        identifiers = [attribute.value for attribute in parsed.subject.get_attributes_for_oid(x509.NameOID.SERIAL_NUMBER)]
    normalized = {re.sub(r"[^A-Z0-9]", "", number.upper()) for number in identifiers}
    if len(normalized) != 1 or not all(normalized):
        raise SignatureFailure('SIGN_IDENTITY_UNREADABLE', identity_reason='conflicting' if len(normalized) > 1 else 'missing')
    number = normalized.pop()
    expected = re.sub(r"[^A-Z0-9]", "", expected.upper())
    if number not in {expected, "IDCEC" + expected} or not expected:
        mask = lambda value: '****' + (value[-4:] if len(value) > 4 else '')
        raise SignatureFailure('SIGN_IDENTITY_MISMATCH', {'account': mask(expected), 'certificate': mask(number), 'source': source})


def inspect_external_signature(signed_path, original_path, expected=None, expected_count=1):
    """Cryptography and PDF correspondence only; NEVER establishes CA trust.

    The internal FirmaEC adapter combines this with an authenticated validation
    receipt from the institution's configured FirmaEC service.
    """
    original = Path(original_path).read_bytes()
    signed = Path(signed_path).read_bytes()
    if not signed.startswith(original) or len(signed) <= len(original):
        raise SignatureFailure('SIGN_PDF_INTEGRITY')
    with io.BytesIO(signed) as source, io.BytesIO(original) as original_source:
        reader = PdfFileReader(source, strict=True)
        original_reader = PdfFileReader(original_source, strict=True)
        signatures = reader.embedded_regular_signatures
        if original_reader.embedded_regular_signatures or len(signatures) != expected_count:
            raise SignatureFailure('SIGN_PDF_INTEGRITY')
        signature = signatures[-1]
        if expected_count == 2:
            if {s.field_name for s in signatures} != {'FirmaUEB', 'FirmaUEB2'}:
                raise SignatureFailure('SIGN_PDF_INTEGRITY')
            if signatures[0].signer_cert.dump() != signature.signer_cert.dump():
                raise SignatureFailure('SIGN_PDF_INTEGRITY')
            first_status = validate_pdf_signature(signatures[0], ValidationContext(trust_roots=[], allow_fetching=False))
            if not first_status.intact or not first_status.valid or not first_status.docmdp_ok or first_status.coverage != SignatureCoverageLevel.ENTIRE_REVISION:
                raise SignatureFailure('SIGN_PDF_INTEGRITY')
        if expected is not None:
            identity(signature.signer_cert, expected)
        certificate = x509.load_der_x509_certificate(signature.signer_cert.dump())
        now = datetime.now(timezone.utc)
        if certificate.not_valid_before_utc > now:
            raise SignatureFailure('SIGN_CERTIFICATE_NOT_YET_VALID')
        if certificate.not_valid_after_utc < now:
            raise SignatureFailure('SIGN_CERTIFICATE_EXPIRED')
        status = validate_pdf_signature(signature, ValidationContext(trust_roots=[], allow_fetching=False))
        if not status.intact or not status.valid:
            raise SignatureFailure('SIGN_PDF_INTEGRITY')
        if status.coverage != SignatureCoverageLevel.ENTIRE_FILE or not status.docmdp_ok:
            raise SignatureFailure('SIGN_PDF_INTEGRITY')
        base = reader.get_historical_resolver(original_reader.total_revisions - 1)
        # First signatures create an AcroForm and may add a certification policy.
        # Compare against an empty form without altering the persisted original.
        if '/AcroForm' not in base.root:
            empty_form = generic.DictionaryObject({generic.pdf_name('/Fields'): generic.ArrayObject()})
            flags = reader.root['/AcroForm'].get('/SigFlags')
            if flags is not None:
                if not isinstance(flags, generic.NumberObject) or flags not in (1, 3):
                    raise SignatureFailure('SIGN_PDF_INTEGRITY')
                empty_form[generic.pdf_name('/SigFlags')] = flags
            base.root['/AcroForm'] = empty_form
        permissions = reader.root.get('/Perms')
        if permissions is not None and (not isinstance(permissions, generic.DictionaryObject) or set(permissions) != {'/DocMDP'} or permissions['/DocMDP'] is not signatures[0].sig_object):
            raise SignatureFailure('SIGN_PDF_INTEGRITY')
        rules = DEFAULT_DIFF_POLICY.global_rules
        policy = StandardDiffPolicy(global_rules=[CatalogModificationRule(ignored_keys=rules[0].ignored_keys | {'/Perms'}), *rules[1:]], form_rule=DEFAULT_DIFF_POLICY.form_rule)
        try:
            differences = policy.review_file(reader, base)
        except Exception as exception:
            raise SignatureFailure('SIGN_PDF_INTEGRITY') from exception
        if not isinstance(differences, DiffResult) or differences.modification_level > ModificationLevel.FORM_FILLING or not differences.changed_form_fields.issubset({s.field_name for s in signatures}):
            raise SignatureFailure('SIGN_PDF_INTEGRITY')
        return {
            'certificate_fingerprint': hashlib.sha256(signature.signer_cert.dump()).hexdigest(),
            'certificate_serial': str(certificate.serial_number),
            'signed_at': (signature.self_reported_timestamp or now).isoformat(),
            'verified_at': now.isoformat(),
            'verified_hash': hashlib.sha256(signed).hexdigest(),
            'original_hash': hashlib.sha256(original).hexdigest(),
            'provider': 'pyHanko-cryptographic-inspection-only',
            'trust_validated': False,
            'timestamp_trusted': False,
        }


def verify(signed_path, original_path, expected, roots_path, crls_path):
    original = Path(original_path).read_bytes()
    signed = Path(signed_path).read_bytes()
    if not signed.startswith(original) or len(signed) <= len(original):
        raise SignatureFailure('SIGN_PDF_INTEGRITY')
    with io.BytesIO(signed) as source:
        reader = PdfFileReader(source, strict=True)
        signatures = reader.embedded_regular_signatures
        if len(signatures) != 1:
            raise SignatureFailure('SIGN_PDF_INTEGRITY')
        signature = signatures[0]
        identity(signature.signer_cert, expected)
        status = validate_pdf_signature(signature, context(roots_path, crls_path))
        if not status.bottom_line or not status.intact or not status.valid or not status.trusted:
            raise SignatureFailure('SIGN_CERTIFICATE_INVALID')
        if status.coverage != SignatureCoverageLevel.ENTIRE_FILE or not status.docmdp_ok:
            raise SignatureFailure('SIGN_PDF_INTEGRITY')
        return {
            "certificate_fingerprint": hashlib.sha256(signature.signer_cert.dump()).hexdigest(),
            "signed_at": (signature.self_reported_timestamp or datetime.now(timezone.utc)).isoformat(),
            "verified_at": datetime.now(timezone.utc).isoformat(),
            "verified_hash": hashlib.sha256(signed).hexdigest(),
            "original_hash": hashlib.sha256(original).hexdigest(),
            "provider": "pyHanko-0.36.0-PAdES",
            "revocation": "validated-with-administrator-managed-crls",
            "timestamp_trusted": False,
        }


def sign(request):
    try:
        signer = run_stage('certificate', lambda: signers.SimpleSigner.load_pkcs12_data(
            base64.b64decode(request["certificate"], validate=True), [],
            passphrase=request["password"].encode("utf-8"),
        ))
    except (ValueError, TypeError) as exception:
        raise SignatureFailure('SIGN_CERTIFICATE_OPEN_FAILED') from exception
    if signer is None:
        raise SignatureFailure('SIGN_CERTIFICATE_OPEN_FAILED')
    run_stage('identity', lambda: identity(signer.signing_cert, request["identity"]))
    now = datetime.now(timezone.utc)
    validity = signer.signing_cert['tbs_certificate']['validity']
    if now < validity['not_before'].native:
        raise SignatureFailure('SIGN_CERTIFICATE_NOT_YET_VALID')
    if now >= validity['not_after'].native:
        raise SignatureFailure('SIGN_CERTIFICATE_EXPIRED')
    validation = context(request['roots'], request['crls'])
    run_stage('chain', lambda: asyncio.run(CertificateValidator(signer.signing_cert, intermediate_certs=list(signer.cert_registry), validation_context=validation).async_validate_path()))
    metadata = signers.PdfSignatureMetadata(
        field_name="FirmaUEB", md_algorithm="sha256", certify=True,
        subfilter=SigSeedSubFilter.PADES,
        docmdp_permissions=MDPPerm.NO_CHANGES,
        validation_context=validation,
        embed_validation_info=True,
        dss_settings=DSSContentSettings(include_vri=False, placement=SigDSSPlacementPreference.TOGETHER_WITH_SIGNATURE),
    )
    with open(request["original"], "rb") as source, open(request["output"], "wb") as output:
        run_stage('pdf_sign', lambda: signers.sign_pdf(IncrementalPdfFileWriter(source), metadata, signer=signer, output=output))
    return run_stage('pdf_verify', lambda: verify(request["output"], request["original"], request["identity"], request["roots"], request["crls"]))


def registered_signer(request):
    try:
        signer = signers.SimpleSigner.load_pkcs12_data(
            base64.b64decode(request['certificate'], validate=True), [],
            passphrase=request['password'].encode('utf-8'),
        )
    except (ValueError, TypeError) as exception:
        raise SignatureFailure('SIGN_CERTIFICATE_OPEN_FAILED') from exception
    if signer is None:
        raise SignatureFailure('SIGN_CERTIFICATE_OPEN_FAILED')
    if request.get('identity') is not None:
        identity(signer.signing_cert, request['identity'])
    cert = x509.load_der_x509_certificate(signer.signing_cert.dump())
    now = datetime.now(timezone.utc)
    if cert.not_valid_before_utc > now:
        raise SignatureFailure('SIGN_CERTIFICATE_NOT_YET_VALID')
    if cert.not_valid_after_utc <= now:
        raise SignatureFailure('SIGN_CERTIFICATE_EXPIRED')
    return signer


def certificate_details(certificate):
    cert = x509.load_der_x509_certificate(certificate.dump())
    return {
        'titular': str(certificate.subject.native.get('common_name') or certificate.subject.human_friendly),
        'emisor': certificate.issuer.human_friendly,
        'serial': str(cert.serial_number),
        'huella_sha256': hashlib.sha256(certificate.dump()).hexdigest(),
        'valido_desde': cert.not_valid_before_utc.isoformat(),
        'valido_hasta': cert.not_valid_after_utc.isoformat(),
    }


def verify_registered(request):
    with open(request['signed'], 'rb') as source:
        count = len(PdfFileReader(source).embedded_regular_signatures)
    if count not in (1, 2):
        raise SignatureFailure('SIGN_PDF_INTEGRITY')
    evidence = inspect_external_signature(request['signed'], request['original'], request.get('identity'), count)
    with open(request['signed'], 'rb') as source:
        reader = PdfFileReader(source)
        signature = reader.embedded_regular_signatures[-1]
        if any('/AP' not in item.sig_field or len(item.sig_field.get('/Rect', [])) != 4 for item in reader.embedded_regular_signatures):
            raise SignatureFailure('SIGN_PDF_INTEGRITY')
        rectangle = signature.sig_field.get('/Rect', [])
        evidence['visible_stamp'] = bool(len(rectangle) == 4 and rectangle[2] > rectangle[0] and rectangle[3] > rectangle[1] and '/AP' in signature.sig_field)
        evidence['digest_algorithm'] = signature.md_algorithm
        evidence['certificate_details'] = certificate_details(signature.signer_cert)
        evidence['stamp_rectangle'] = [float(value) for value in rectangle]
        page_reference = signature.sig_field.raw_get('/P').reference
        evidence['stamp_page'] = next(index + 1 for index in range(int(reader.root['/Pages']['/Count'])) if reader.find_page_for_modification(index)[0].reference == page_reference)
        evidence['signature_count'] = count
    trusted = False
    if request.get('roots'):
        try:
            roots = list(load_certs_from_pemder([request['roots']]))
            with open(request['signed'], 'rb') as source:
                signature = PdfFileReader(source).embedded_regular_signatures[0]
                validation = ValidationContext(trust_roots=roots, allow_fetching=False, revocation_mode='soft-fail')
                status = validate_pdf_signature(signature, validation)
                trusted = bool(status.trusted and status.valid and status.intact)
        except Exception:
            trusted = False
    return {**evidence, 'provider': 'pyHanko-0.36.0-registered-certificate',
            'cryptographic_valid': True, 'trust_validated': trusted,
            'verification_status': 'valida' if trusted else 'certificado_no_reconocido',
            'revocation_checked': False}


def sign_registered(request):
    signer = run_stage('certificate', lambda: registered_signer(request))
    details = certificate_details(signer.signing_cert)
    second_position = request.get('second_position')
    metadata = signers.PdfSignatureMetadata(field_name='FirmaUEB', md_algorithm='sha512',
        subfilter=SigSeedSubFilter.PADES, certify=True, docmdp_permissions=MDPPerm.FILL_FORMS if second_position else MDPPerm.NO_CHANGES)
    style = QRStampStyle(stamp_text='Firmado electronicamente por:\n%(firmante)s\nFecha: %(ts)s',
        border_width=1, text_box_style=TextBoxStyle(font_size=7), qr_inner_size=32)
    with open(request['original'], 'rb') as source, open(request['output'], 'wb') as output:
        writer = IncrementalPdfFileWriter(source)
        def validate_position(position):
            page_index = int(position['pagina']) - 1
            if not 0 <= page_index < int(writer.root['/Pages']['/Count']):
                raise SignatureFailure('SIGN_POSITION_INVALID')
            page = writer.find_page_for_modification(page_index)[0].get_object()
            inherited = page
            while '/MediaBox' not in inherited and '/Parent' in inherited:
                inherited = inherited['/Parent']
            media = [float(value) for value in inherited['/MediaBox']]
            cropped = page
            while '/CropBox' not in cropped and '/Parent' in cropped:
                cropped = cropped['/Parent']
            crop = [float(value) for value in cropped.get('/CropBox', media)]
            bounds = (max(media[0], crop[0]), max(media[1], crop[1]), min(media[2], crop[2]), min(media[3], crop[3]))
            box = tuple(float(position[key]) for key in ('x1', 'y1', 'x2', 'y2'))
            if not (bounds[0] - 0.001 <= box[0] < box[2] <= bounds[2] + 0.001 and bounds[1] - 0.001 <= box[1] < box[3] <= bounds[3] + 0.001 and max(box[2] - box[0], box[3] - box[1]) >= 100 and min(box[2] - box[0], box[3] - box[1]) >= 32):
                raise SignatureFailure('SIGN_POSITION_INVALID')
            return page_index, (max(box[0], bounds[0]), max(box[1], bounds[1]), min(box[2], bounds[2]), min(box[3], bounds[3]))
        position = request['position']
        if second_position:
            from pyhanko.sign.fields import append_signature_field
            first_page, first_box = validate_position(position)
            second_page, second_box = validate_position(second_position)
            if first_page == second_page and first_box[0] < second_box[2] and second_box[0] < first_box[2] and first_box[1] < second_box[3] and second_box[1] < first_box[3]:
                raise SignatureFailure('SIGN_POSITION_INVALID')
            append_signature_field(writer, SigFieldSpec('FirmaUEB', on_page=first_page, box=first_box))
            append_signature_field(writer, SigFieldSpec('FirmaUEB2', on_page=second_page, box=second_box))
            first = io.BytesIO()
            pdf_signer = signers.PdfSigner(metadata, signer=signer, stamp_style=style)
            run_stage('pdf_sign', lambda: pdf_signer.sign_pdf(writer, output=first, appearance_text_params={'firmante': details['titular'], 'url': request['verification_url']}))
            first.seek(0)
            second_metadata = signers.PdfSignatureMetadata(field_name='FirmaUEB2', md_algorithm='sha512', subfilter=SigSeedSubFilter.PADES)
            second_signer = signers.PdfSigner(second_metadata, signer=signer, stamp_style=style)
            run_stage('pdf_sign', lambda: second_signer.sign_pdf(IncrementalPdfFileWriter(first), output=output, appearance_text_params={'firmante': details['titular'], 'url': request['verification_url']}))
            output.flush()
            evidence = run_stage('pdf_verify', lambda: verify_registered({**request, 'signed': request['output']}))
            if evidence['signature_count'] != 2:
                raise SignatureFailure('SIGN_PDF_INTEGRITY')
            return evidence
        page_index = int(position['pagina']) - 1
        if not 0 <= page_index < int(writer.root['/Pages']['/Count']):
            raise SignatureFailure('SIGN_POSITION_INVALID')
        try:
            page = writer.find_page_for_modification(page_index)[0].get_object()
        except (IndexError, ValueError) as exception:
            raise SignatureFailure('SIGN_POSITION_INVALID') from exception
        inherited = page
        while '/MediaBox' not in inherited and '/Parent' in inherited:
            inherited = inherited['/Parent']
        media = [float(value) for value in inherited['/MediaBox']]
        cropped = page
        while '/CropBox' not in cropped and '/Parent' in cropped:
            cropped = cropped['/Parent']
        crop = [float(value) for value in cropped.get('/CropBox', media)]
        bounds = (max(media[0], crop[0]), max(media[1], crop[1]), min(media[2], crop[2]), min(media[3], crop[3]))
        box = tuple(float(position[key]) for key in ('x1', 'y1', 'x2', 'y2'))
        if not (bounds[0] - 0.001 <= box[0] < box[2] <= bounds[2] + 0.001 and bounds[1] - 0.001 <= box[1] < box[3] <= bounds[3] + 0.001 and max(box[2] - box[0], box[3] - box[1]) >= 100 and min(box[2] - box[0], box[3] - box[1]) >= 32):
            raise SignatureFailure('SIGN_POSITION_INVALID')
        box = (max(box[0], bounds[0]), max(box[1], bounds[1]), min(box[2], bounds[2]), min(box[3], bounds[3]))
        pdf_signer = signers.PdfSigner(metadata, signer=signer, stamp_style=style,
            new_field_spec=SigFieldSpec(sig_field_name='FirmaUEB', on_page=page_index, box=box))
        run_stage('pdf_sign', lambda: pdf_signer.sign_pdf(writer, output=output,
            appearance_text_params={'firmante': details['titular'], 'url': request['verification_url']}))
    return run_stage('pdf_verify', lambda: verify_registered({**request, 'signed': request['output']}))


def main():
    logging.disable(logging.CRITICAL)
    try:
        request = json.load(sys.stdin)
        if request['action'] == 'inspect_certificate':
            evidence = run_stage('certificate', lambda: certificate_details(registered_signer(request).signing_cert))
        elif request['action'] == 'sign_registered':
            evidence = sign_registered(request)
        elif request['action'] == 'verify_registered':
            evidence = run_stage('pdf_verify', lambda: verify_registered(request))
        elif request["action"] == "inspect_trust":
            evidence = inspect_trust(request["roots"], request["crls"])
        elif request["action"] == "refresh_securitydata":
            evidence = refresh_trust(request["output"])
        elif request["action"] == "sign":
            evidence = sign(request)
        elif request["action"] == "inspect_external_signature":
            evidence = run_stage('pdf_verify', lambda: inspect_external_signature(request['signed'], request['original'], request['identity']))
        else:
            evidence = verify(request["signed"], request["original"], request["identity"], request["roots"], request["crls"])
        print(json.dumps({"ok": True, "evidence": evidence}))
    except Exception as exception:
        # Do not print certificate contents, passwords, paths or exception frames.
        print(json.dumps({"ok": False, "error_code": failure_code(exception), "exception_type": type(exception).__name__, "stage": getattr(exception, 'signing_stage', ''), "identity_comparison": getattr(exception, 'identity_comparison', None), "identity_structure": getattr(exception, 'identity_structure', None), "error": "No se pudo completar la firma verificable."}))
        return 1
    return 0


if __name__ == "__main__":
    sys.exit(main())

````

## backend-homologacion-main/resources/signing/securitydata_trust.py

SHA-256 del archivo original: `5990af44b82a057fe45112ff6436213acc8b5b9517279a837d018ddc602d231f`

````python
"""Public Security Data CA-2 revocation retrieval; no signer data is transmitted."""
import socket
import urllib.request
from datetime import datetime, timezone
from pathlib import Path

from asn1crypto import pem
from cryptography import x509
from cryptography.hazmat.primitives import hashes
from cryptography.hazmat.primitives.serialization import Encoding

MAXIMUM = 16 * 1024 * 1024
ROOT_SHA256 = "503b5960fa8cc58f3367642a911fd8f8277e474d6891637fe56ca2a69f069cbd"
ROOT_DN = "CN=AUTORIDAD DE CERTIFICACION RAIZ CA-2 SECURITY DATA,OU=ENTIDAD DE CERTIFICACION DE INFORMACION,O=SECURITY DATA S.A. 2,C=EC"


class TrustFailure(ValueError):
    def __init__(self, code):
        self.code = code
        super().__init__(code)


def _tlv(tag, value):
    size = len(value)
    count = (size.bit_length() + 7) // 8
    length = bytes([size]) if size < 128 else bytes([0x80 + count]) + size.to_bytes(count, "big")
    return bytes([tag]) + length + value


def _parse(data):
    if len(data) < 2:
        raise ValueError("Truncated LDAP value")
    tag, size, offset = data[0], data[1], 2
    if size & 128:
        count = size & 127
        if count == 0 or count > 4 or len(data) < offset + count:
            raise ValueError("Invalid LDAP length")
        size = int.from_bytes(data[offset:offset + count], "big")
        offset += count
    if size > MAXIMUM or len(data) < offset + size:
        raise ValueError("Invalid LDAP size")
    return tag, data[offset:offset + size], data[offset + size:]


def _read_exact(connection, size):
    if size > MAXIMUM:
        raise ValueError("Oversized LDAP message")
    data = bytearray()
    while len(data) < size:
        chunk = connection.recv(size - len(data))
        if not chunk:
            raise ValueError("Truncated LDAP response")
        data.extend(chunk)
    return bytes(data)


def _read_message(connection):
    header = _read_exact(connection, 2)
    size = header[1]
    if size & 128:
        count = size & 127
        if count == 0 or count > 4:
            raise ValueError("Invalid LDAP header")
        length = _read_exact(connection, count)
        header += length
        size = int.from_bytes(length, "big")
    return header + _read_exact(connection, size)


def root_crl():
    # The issuer publishes its root ARL through this exact public LDAP endpoint.
    with socket.create_connection(("ldapsdca2.securitydata.net.ec", 389), timeout=10) as connection:
        bind = _tlv(2, b"\x03") + _tlv(4, b"") + _tlv(0x80, b"")
        connection.sendall(_tlv(0x30, _tlv(2, b"\x01") + _tlv(0x60, bind)))
        _, message, _ = _parse(_read_message(connection))
        _, _, operation = _parse(message)
        tag, result, _ = _parse(operation)
        code, status, _ = _parse(result)
        if tag != 0x61 or code != 10 or status != b"\x00":
            raise ValueError("Anonymous LDAP bind failed")
        query = (_tlv(4, ROOT_DN.encode()) + _tlv(10, b"\x00") + _tlv(10, b"\x00")
                 + _tlv(2, b"\x01") + _tlv(2, b"\x0a") + _tlv(1, b"\x00")
                 + _tlv(0x87, b"objectClass") + _tlv(0x30, _tlv(4, b"authorityRevocationList")))
        connection.sendall(_tlv(0x30, _tlv(2, b"\x02") + _tlv(0x63, query)))
        for _ in range(4):
            _, message, _ = _parse(_read_message(connection))
            _, _, operation = _parse(message)
            tag, entry, _ = _parse(operation)
            if tag == 0x65:
                break
            if tag != 0x64:
                raise ValueError("Unexpected LDAP response")
            _, _, attributes = _parse(entry)
            _, attributes, _ = _parse(attributes)
            while attributes:
                _, attribute, attributes = _parse(attributes)
                _, name, values = _parse(attribute)
                _, values, _ = _parse(values)
                if name.lower().split(b";")[0] == b"authorityrevocationlist":
                    tag, data, _ = _parse(values)
                    if tag == 4:
                        return data
        raise ValueError("Root revocation list unavailable")


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, request, response, code, message, headers, new_url):
        raise ValueError("Unexpected issuer redirect")


def leaf_crl():
    opener = urllib.request.build_opener(NoRedirect())
    for url in ["http://crl1.securitydata.net.ec/subca2crl1/crlfile.crl", "http://crl2.securitydata.net.ec/subca2crl2/crlfile.crl"]:
        try:
            with opener.open(url, timeout=10) as response:
                data = response.read(MAXIMUM + 1)
                if len(data) > MAXIMUM:
                    raise ValueError("Oversized revocation list")
                return data
        except (OSError, ValueError):
            continue
    raise ValueError("Issuer revocation list unavailable")


def inspect(roots_path, crls_path):
    raw = Path(roots_path).read_bytes()
    if b"PRIVATE KEY" in raw.upper():
        raise ValueError("Private material is not a trust anchor")
    certificates = x509.load_pem_x509_certificates(raw) if pem.detect(raw) else [x509.load_der_x509_certificate(raw)]
    if not certificates or len(certificates) > 32:
        raise ValueError("Invalid CA bundle")
    now = datetime.now(timezone.utc)
    for certificate in certificates:
        if not certificate.extensions.get_extension_for_class(x509.BasicConstraints).value.ca:
            raise ValueError("Only CA certificates may be configured")
        if not certificate.not_valid_before_utc <= now < certificate.not_valid_after_utc:
            raise ValueError("CA certificate outside validity period")
        issuers = [candidate for candidate in certificates if candidate.subject == certificate.issuer]
        if not any(_issued_by(certificate, issuer) for issuer in issuers):
            raise ValueError("Incomplete or invalid CA chain")
    raw = Path(crls_path).read_bytes()
    lists = [x509.load_der_x509_crl(data) for label, _, data in pem.unarmor(raw, multiple=True) if label == "X509 CRL"] if pem.detect(raw) else [x509.load_der_x509_crl(raw)]
    if not lists or len(lists) > 64:
        raise ValueError("Invalid revocation bundle")
    for revocations in lists:
        issuers = [certificate for certificate in certificates if certificate.subject == revocations.issuer]
        if not any(revocations.is_signature_valid(issuer.public_key()) for issuer in issuers):
            raise ValueError("Revocation signature does not match a configured CA")
        if not revocations.last_update_utc <= now < (revocations.next_update_utc or now):
            raise ValueError("Revocation information outside validity period")
        for certificate in certificates:
            if certificate.subject != certificate.issuer and certificate.issuer == revocations.issuer and revocations.get_revoked_certificate_by_serial_number(certificate.serial_number):
                raise ValueError("A configured intermediate CA is revoked")
    for certificate in certificates:
        if certificate.subject != certificate.issuer and not any(item.issuer == certificate.issuer for item in lists):
            raise TrustFailure('TRUST_INTERMEDIATE_REVOCATION_MISSING')
    return {"certificates": [{"subject": c.subject.rfc4514_string(), "sha256": c.fingerprint(hashes.SHA256()).hex(), "expires_at": c.not_valid_after_utc.isoformat()} for c in certificates], "valid_until": min([c.next_update_utc for c in lists] + [c.not_valid_after_utc for c in certificates]).isoformat()}


def _issued_by(certificate, issuer):
    try:
        certificate.verify_directly_issued_by(issuer)
        return True
    except Exception:
        return False


def refresh(output_path):
    bundle = Path(__file__).parent / "trust/securitydata-ca2.pem"
    certificates = x509.load_pem_x509_certificates(bundle.read_bytes())
    roots = [c for c in certificates if c.subject == c.issuer]
    if len(roots) != 1 or roots[0].fingerprint(hashes.SHA256()).hex() != ROOT_SHA256:
        raise ValueError("Unexpected Security Data trust anchor")
    data = []
    for value in [root_crl(), leaf_crl()]:
        item = x509.load_pem_x509_crl(value) if pem.detect(value) else x509.load_der_x509_crl(value)
        data.append(item.public_bytes(Encoding.PEM))
    Path(output_path).write_bytes(b"".join(data))
    return inspect(str(bundle), output_path)

````

## backend-homologacion-main/resources/signing/trust/securitydata-ca2.pem

SHA-256 del archivo original: `6814a113c042484e166524aee5c23121a6ee076cfd51c69de1cb17bb8dadf60c`

````text
-----BEGIN CERTIFICATE-----
MIIGMTCCBBmgAwIBAgIEQbvSUTANBgkqhkiG9w0BAQsFADCBmzELMAkGA1UEBhMC
RUMxHTAbBgNVBAoMFFNFQ1VSSVRZIERBVEEgUy5BLiAyMTAwLgYDVQQLDCdFTlRJ
REFEIERFIENFUlRJRklDQUNJT04gREUgSU5GT1JNQUNJT04xOzA5BgNVBAMMMkFV
VE9SSURBRCBERSBDRVJUSUZJQ0FDSU9OIFJBSVogQ0EtMiBTRUNVUklUWSBEQVRB
MB4XDTE5MTAxNTIxMjAxMloXDTM5MTAwNjIxMjAxMlowgZsxCzAJBgNVBAYTAkVD
MR0wGwYDVQQKDBRTRUNVUklUWSBEQVRBIFMuQS4gMjEwMC4GA1UECwwnRU5USURB
RCBERSBDRVJUSUZJQ0FDSU9OIERFIElORk9STUFDSU9OMTswOQYDVQQDDDJBVVRP
UklEQUQgREUgQ0VSVElGSUNBQ0lPTiBSQUlaIENBLTIgU0VDVVJJVFkgREFUQTCC
AiIwDQYJKoZIhvcNAQEBBQADggIPADCCAgoCggIBAMN8h43o0W88YbV2h+knLPcR
c9KnfWfdVDSZzSRFxLI7JjVMsjd1rU9CA4veB4qiqpSa4rwYUrACdvNexPJONpJg
vhgx6auj2wFOKDpge+6YxPFkXw8kN062JcSu/ZWO6cryF8clRywWnxBXBXlX3rdD
EFEPVHKHxLMiZLLaqxOBV52oQEqu5udNBctfHh5wyx/NHgdZWH7YWHMA9pnAIM3D
eyTACC/ssAoHYgfe3GsUW3fFYNDNnYy/jHv5xFGTeftnN27vMEonqIeHoSb+jHKY
KMSN3bZn0k0rUugwNUl3+Sa5EBIEtNoQJmqVfvzKGZUeMFk/3ZPGE04pmAOLXf0q
jq98um684vxLEWUoOkNi4RYOOO1najDNMtdo/TFG+IPO/faG8qCmq5CwM9KCay1e
EFGECX9Ihp3Qf1tafaI1mU4IcIWt0D4LlF6plxMzL7/ezHFOOoqeVqZSe9Gk7ofc
cVUL2z8P5di+wu/t1AlgqmzRlviLIk08mnMxVdX9C9z8vCZ0pso1C1hhPoA/rEiM
6FfKaUple/FxzfkgabbQhYRb6YyrR7cz90Cb4FzhKOZ8ocU4oueKVuBN1f0OVBdO
aw7IHzMqzjn7hM9msFf10PKcOJ2gCpSAJHln5+NWJAX8z6oXUOuiGh8I8BpgeUOb
WSC7xP5F3lNuOevch1dDAgMBAAGjezB5MA8GA1UdEwEB/wQFMAMBAf8wHwYDVR0j
BBgwFoAUhL+GZGhmemwf66SiuETDlQAd8W4wFgYDVR0gBA8wDTALBgkrBgEEAYKm
cgEwHQYDVR0OBBYEFIS/hmRoZnpsH+ukorhEw5UAHfFuMA4GA1UdDwEB/wQEAwIB
hjANBgkqhkiG9w0BAQsFAAOCAgEASD6yNRCQa76mbJ7tu9TvX38pEX/xAEIco5xn
liEHlD1YWv9fTRJjruz8tUcvDEm8J7C4oCmy9WqjDyLS0vnMZeRoN/7Z/55cAPiy
gyzfY+nl/KiM94zUP6Q7WaskW/uAwUsjbZL1dhgqR0WfUuw6749xwi7hSISV0NOP
u6kbXPoQd9F2He23Ze8begcdCbgygn887K5PKqfHl1XT1NYEmspmb4rEn+GpAO6J
cwEal4RmoE07gdl2nqUAugWLPt97OkvcqjkOpKisX6pdTVd0BEbRXmZvmB1GwtWH
5O4Cq3IUBWLjWhtmtJTmYeBaNjzLL1zraC0RuAj9rhMXpYEwJNUPSXZt6dCgWVjW
9v70dMcuVaAz2/cLmx1KGNEPJSVOm+9VrIvWit4kcpxEtcCP6eppgF+VAVUWnHze
j2nd7oBwVXtsyhPlRN3CT3Bs1mE/Cb/tLJxuhiax0lEa5Mc2EONdQgM5OzmSaOgH
yfxUBxiudNWAjyxV/NN4A27Suh6/tjPKkXql3JTsYGkbOyWGaf3B/fCfDW4295XR
ayPtdunbLdadjTKt25jcqJ3xASY0CG76hJRi6zgiKoDXH0qpWKhYj7KmohoRLdMM
R+WMUU0zPcgCsnNoW4RJgXrjNW1WXysrRksIbg9JvXx63pZqjtGFlN4tpxL4rkab
Lk9Um9M=
-----END CERTIFICATE-----
-----BEGIN CERTIFICATE-----
MIIIJDCCBgygAwIBAgIEWJrokDANBgkqhkiG9w0BAQsFADCBmzELMAkGA1UEBhMC
RUMxHTAbBgNVBAoMFFNFQ1VSSVRZIERBVEEgUy5BLiAyMTAwLgYDVQQLDCdFTlRJ
REFEIERFIENFUlRJRklDQUNJT04gREUgSU5GT1JNQUNJT04xOzA5BgNVBAMMMkFV
VE9SSURBRCBERSBDRVJUSUZJQ0FDSU9OIFJBSVogQ0EtMiBTRUNVUklUWSBEQVRB
MB4XDTE5MTAxNTIyMTU1N1oXDTM5MDQwNzIyMTU1N1owgZkxCzAJBgNVBAYTAkVD
MR0wGwYDVQQKDBRTRUNVUklUWSBEQVRBIFMuQS4gMjEwMC4GA1UECwwnRU5USURB
RCBERSBDRVJUSUZJQ0FDSU9OIERFIElORk9STUFDSU9OMTkwNwYDVQQDDDBBVVRP
UklEQUQgREUgQ0VSVElGSUNBQ0lPTiBTVUJDQS0yIFNFQ1VSSVRZIERBVEEwggIi
MA0GCSqGSIb3DQEBAQUAA4ICDwAwggIKAoICAQDIEvPSI5HT5FJ6T+kkuTbOr4qV
6A+HtdPCurs4p51KBQ0+qawKxV9PaL/lMxBMlBF5IYr8rYOzUD2NL6Gj3/bRdFkK
R2HdVrSh3VTUQCq9F5KbTk0wIDlUARdt2GGdY/frbNH9f8lK1LwyU/3sGOGLiF27
RJJI4dcS/qkhz25IlPvvV0kORHOT7Ar0GFTX4fGnBX4c+zEL+/trNKN7SPgswYL5
lRHKQXXTpgDv0eWecBWCTz+4VDD0xX/VYYDRPmczMzIhCH+3nJmCPaTrmTMiL2MG
Zx0rgam9ckStqvGXyKurE0Hkn0uciaux4HcQDcdqkXJKCyyd7QSN87FMIUKjTttt
2KfO667rMrDK2h9QyzCMWPJ5NXjJY71NJQX6KLYOm9PydioN9H5owF6AcGW0QFiH
RgPsbhREnDL4ZflDmok+S/9TrcJQVrLjfnuoGRtqnPErKNeMebtZGx5crqjc2+fW
gBvdJtLldZryfi5nrcdYGEKYiU4b349aXWNWmwpP/Tcew0dYiWaA3NHoJRifOVM+
Wswiv94OXqZCABxKdEXbql9iCnAUiow1LYZmgEg8GwnFXseTw4zwtObPh6rKuQVl
2yySywk2zeDmAZ9hAh7IBmKVhWE/lfWrdhifaKtHuyulPrdfPKKOIR6Lb4ZAluDa
/a5rp98tKdQogeuA4QIDAQABo4ICbjCCAmowDwYDVR0TAQH/BAUwAwEB/zAfBgNV
HSMEGDAWgBSEv4ZkaGZ6bB/rpKK4RMOVAB3xbjCBhgYDVR0gBH8wfTB7BgorBgEE
AYKmcgEJMG0wawYIKwYBBQUHAgEWX2h0dHBzOi8vd3d3LnNlY3VyaXR5ZGF0YS5u
ZXQuZWMvd3AtY29udGVudC9kb3dubG9hZHMvTm9ybWF0aXZhcy9wX2NlcnRpZmlj
YWNpb24vZGVjbGFyYWNpb24ucGRmMIIBfAYDVR0fBIIBczCCAW8wggFroIHEoIHB
hoG+bGRhcDovL2xkYXBzZGNhMi5zZWN1cml0eWRhdGEubmV0LmVjL0NOPUFVVE9S
SURBRCBERSBDRVJUSUZJQ0FDSU9OIFJBSVogQ0EtMiBTRUNVUklUWSBEQVRBLE9V
PUVOVElEQUQgREUgQ0VSVElGSUNBQ0lPTiBERSBJTkZPUk1BQ0lPTixPPVNFQ1VS
SVRZIERBVEEgUy5BLiAyLEM9RUM/YXV0aG9yaXR5UmV2b2NhdGlvbkxpc3Q/YmFz
ZaKBoaSBnjCBmzE7MDkGA1UEAwwyQVVUT1JJREFEIERFIENFUlRJRklDQUNJT04g
UkFJWiBDQS0yIFNFQ1VSSVRZIERBVEExMDAuBgNVBAsMJ0VOVElEQUQgREUgQ0VS
VElGSUNBQ0lPTiBERSBJTkZPUk1BQ0lPTjEdMBsGA1UECgwUU0VDVVJJVFkgREFU
QSBTLkEuIDIxCzAJBgNVBAYTAkVDMB0GA1UdDgQWBBSMusoRV3glgB1rCktVv42u
Yt29jzAOBgNVHQ8BAf8EBAMCAYYwDQYJKoZIhvcNAQELBQADggIBAICvaRPs/FWq
rIBCtnaIEH/PE+IpOBxG2AAzkkZ4M+zAObtTW7G8dTCBFBX22KWMt3O63jhrwWen
5sCn/acs1sbyax21lBjgRWGHd1tCYgghb7BYRr/QoBhQ8E4z1M26HsEN2lPri7oP
gEQkpTZJQhP9mNLYUwdIZa64pcTJHyM3+z+sT/Qisa4MP4cmd/UQVuAmydlU7sbA
e8pFE2md/5R9PDQd29vs7OLb6tHTQAxkBoS3faEVXJhW6Kwa6jvFRgr5P4BVIGbo
F9yooW/F7xiukyvHwSOLx8odf0X0gpg3mWIEe3hGe/HM/miHCob8KEDPnsFd1E99
l+EPiLvjt2Q5pyAhk7/9WwivWmFeUPjt9FBjnRRMLr94utLCx2dnYEl+EHWV9KlS
jRJI+LL9q/ekfnFUWI/r5IBh325WR7EC/hQPLuzpH54/ZKBgDs/0TqMN44Yb2N/u
7sWZEHxlraQIZ6TPjK3jOV0U1lVO+cc9IblwSlONReYh8IAeqBgTuLT2UQONXjyp
PdGuS1DFnSI3BsERswHalw392Xsz68+lJnTm89YreRMUD7C7X0iTTGILUP6t2EO1
7NXdYr7iCfAzXjGQnoUwBf/b/331sweZLzXvII9YKSdWfWlGb7o8A8Gs5qCXxHz7
SEm7ouyiw+vZY46dwodz3rnMb6hZkYTy
-----END CERTIFICATE-----

````

## backend-homologacion-main/resources/views/signatures/verification.blade.php

SHA-256 del archivo original: `c27e6f88146abd2eb6ccd9558c4074e80d7a32c547c99ad94f5abec36770989d`

````php
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>Verificación de firma electrónica · UEB</title>
    <style>
        *{box-sizing:border-box}body{margin:0;background:#f2f6fc;color:#193858;font:16px/1.6 system-ui,sans-serif}header{background:#123765;color:white;padding:22px max(20px,calc((100% - 820px)/2))}header strong{font-size:28px;letter-spacing:-1px}header p{margin:0;color:#d5e4f8;font-size:14px}main{max-width:860px;margin:30px auto;padding:0 20px}section{background:white;border:1px solid #dae5f2;border-radius:16px;padding:28px;box-shadow:0 6px 22px #1938580a}h1{font-size:25px;line-height:1.3;margin:0 0 18px}.status{padding:16px;border-radius:10px;background:#e9f7f0;color:#225c42;font-weight:700}.status.bad{background:#fff0ef;color:#922e29}.status.pending{background:#fff7e6;color:#73531d}.note{background:#fff7e6;color:#73531d;padding:16px;border-radius:10px;font-size:14px;margin-top:20px}dl{display:grid;grid-template-columns:170px minmax(0,1fr);gap:12px 20px;margin:24px 0}dt{color:#61738a}dd{margin:0;font-weight:600;overflow-wrap:anywhere}details{border-top:1px solid #e4ebf4;padding-top:18px}summary{cursor:pointer}code{display:block;overflow-wrap:anywhere;margin-top:12px;font-size:13px}footer{font-size:13px;color:#657890;margin-top:20px}@media(max-width:550px){section{padding:20px}dl{grid-template-columns:1fr;gap:3px}dd{margin-bottom:12px}}
    </style>
</head>
<body>
<header><strong>UEB</strong><p>Universidad Estatal de Bolívar</p></header>
<main><section>
    <h1>Verificación de firma electrónica</h1>
    <div class="status{{ ! $intact ? ' bad' : ($record->estado === 'valida' ? '' : ' pending') }}">{{ ! $intact ? 'No se pudo comprobar la integridad del archivo firmado.' : ($record->estado === 'valida' ? 'Archivo firmado y sin alteraciones.' : 'Archivo firmado y sin alteraciones; emisor sin verificar.') }}</div>
    <dl>
        <dt>Documento</dt><dd>{{ $document->tipo === 'informe' ? 'Informe técnico' : 'Resolución' }} · versión {{ $document->version }}</dd>
        <dt>Firmante</dt><dd>{{ $record->titular }}</dd>
        <dt>Entidad emisora</dt><dd>{{ $record->emisor }}</dd>
        <dt>Fecha de firma</dt><dd>{{ $record->firmado_at->timezone('America/Guayaquil')->format('d/m/Y H:i:s') }} (Ecuador)</dd>
        <dt>Confianza del emisor</dt><dd>{{ $record->estado === 'valida' ? 'Verificada' : 'Sin verificar' }}</dd>
    </dl>
    <p class="note">La firma se comprobó al generarse. {{ $record->estado === 'valida' ? 'Se confirmó la confianza en la entidad emisora.' : 'No se pudo confirmar la confianza en la entidad emisora del certificado.' }} No se comprobó si el certificado fue revocado. El resultado corresponde al archivo conservado en el servidor.</p>
    <details><summary>Ver huella de integridad del PDF (SHA-256)</summary><code>{{ $record->hash_sha256 }}</code></details>
</section><footer>La consulta no permite descargar documentos académicos ni acceder al expediente del estudiante.</footer></main>
</body></html>

````

## backend-homologacion-main/database/migrations/2026_10_26_024908_add_decanato_electronic_workflow.php

SHA-256 del archivo original: `dcd2ceb19c66c4a7f115f3c960480d74e8d45fd454ed2b6c5ebf0221316c9578`

````php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('roles')->insertOrIgnore(['nombre' => 'decano', 'created_at' => now(), 'updated_at' => now()]);
        foreach (['informe_pendiente_firma', 'informe_enviado', 'informe_recibido', 'resolucion_borrador', 'resolucion_enviada', 'resolucion_devuelta', 'resolucion_firmada'] as $state) {
            DB::table('estados_solicitud')->insertOrIgnore(['nombre' => 'decanato_'.$state, 'created_at' => now(), 'updated_at' => now()]);
        }
        Schema::create('decano_facultades', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('decano_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('facultad_id')->constrained('facultades')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['decano_id', 'facultad_id']);
        });
        Schema::table('solicitudes', function (Blueprint $table): void {
            $table->boolean('circuito_electronico')->default(false);
        });
        Schema::create('decanato_expedientes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('solicitud_id')->unique()->constrained('solicitudes')->restrictOnDelete();
            $table->foreignId('facultad_id')->constrained('facultades')->restrictOnDelete();
            $table->foreignId('secretaria_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('decano_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('estado', 40)->default('informe_pendiente_firma');
            $table->timestamp('informe_enviado_at')->nullable();
            $table->timestamp('informe_recibido_at')->nullable();
            $table->string('consejo_resultado', 20)->nullable();
            $table->date('consejo_fecha')->nullable();
            $table->string('consejo_referencia', 255)->nullable();
            $table->timestamp('remision_final_at')->nullable();
            $table->timestamp('coordinador_recibido_at')->nullable();
            $table->timestamps();
        });
        Schema::create('expediente_documentos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('expediente_id')->constrained('decanato_expedientes')->restrictOnDelete();
            $table->string('tipo', 20);
            $table->unsignedInteger('version');
            $table->json('contenido')->nullable();
            $table->string('ruta_pdf')->nullable();
            $table->string('sha256', 64)->nullable();
            $table->string('ruta_firmado')->nullable();
            $table->string('firma_sha256', 64)->nullable();
            $table->foreignId('autor_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('remitido_at')->nullable();
            $table->foreignId('firmante_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('firma_verificada_at')->nullable();
            $table->json('firma_evidencia')->nullable();
            $table->timestamps();
            $table->unique(['expediente_id', 'tipo', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expediente_documentos');
        Schema::dropIfExists('decanato_expedientes');
        Schema::table('solicitudes', fn (Blueprint $table) => $table->dropColumn('circuito_electronico'));
        Schema::dropIfExists('decano_facultades');
        // Los roles y estados permanecen para no borrar asignaciones o referencias históricas.
    }
};

````

## backend-homologacion-main/database/migrations/2026_10_26_145710_link_versioned_documents_to_requests.php

SHA-256 del archivo original: `93cf2d072ae795cd682ff00993fe7bb8c2108c416f7f0df7d3ece6eb26891bcc`

````php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('solicitudes', fn (Blueprint $t) => $t->boolean('documentacion_versionada')->default(false));
        Schema::table('expediente_documentos', function (Blueprint $t): void {
            $t->unsignedBigInteger('expediente_id')->nullable()->change();
            $t->foreignId('solicitud_id')->nullable()->constrained('solicitudes')->restrictOnDelete();
            $t->foreignId('plantilla_id')->nullable()->constrained('institutional_templates')->restrictOnDelete();
        });
        DB::table('estados_solicitud')->insertOrIgnore(['nombre' => 'informe_pendiente_firma', 'created_at' => now(), 'updated_at' => now()]);
        DB::statement('UPDATE expediente_documentos d SET solicitud_id = e.solicitud_id FROM decanato_expedientes e WHERE e.id = d.expediente_id');
        Schema::table('expediente_documentos', fn (Blueprint $t) => $t->unique(['solicitud_id', 'tipo', 'version']));
    }

    public function down(): void
    {
        if (DB::table('expediente_documentos')->whereNull('expediente_id')->exists()) {
            throw new RuntimeException('Hay documentos de Reconocimiento. Conserve los datos y use una migración correctiva.');
        }
        Schema::table('solicitudes', fn (Blueprint $t) => $t->dropColumn('documentacion_versionada'));
        Schema::table('expediente_documentos', function (Blueprint $t): void {
            $t->dropUnique(['solicitud_id', 'tipo', 'version']);
            $t->dropConstrainedForeignId('solicitud_id');
            $t->dropConstrainedForeignId('plantilla_id');
            $t->unsignedBigInteger('expediente_id')->nullable(false)->change();
        });
    }
};

````

## backend-homologacion-main/database/migrations/2026_10_27_011459_create_firma_ec_requests_table.php

SHA-256 del archivo original: `96d7af34662daa5804914846c1084daa1617fe741433979ca435b15ac8a8e93b`

````php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('firma_ec_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('documento_id')->constrained('expediente_documentos')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('identity', 30);
            $table->char('original_hash', 64);
            $table->char('configuration_hash', 64);
            $table->string('remote_name', 100)->unique();
            $table->text('launch_url')->nullable();
            $table->string('status', 20)->default('pending');
            $table->string('error_code', 60)->nullable();
            $table->char('signed_hash', 64)->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['documento_id', 'user_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('firma_ec_requests');
    }
};

````

## backend-homologacion-main/database/migrations/2026_10_27_183250_add_demonstration_authorization_to_expediente_documentos.php

SHA-256 del archivo original: `9dd77fa113e62bea40b64dd549e987bce2e187bc12bf4dd986dd070a2cfa0769`

````php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expediente_documentos', function (Blueprint $table): void {
            $table->timestamp('demostracion_autorizada_at')->nullable();
            $table->foreignId('demostracion_usuario_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('demostracion_sha256', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('expediente_documentos', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('demostracion_usuario_id');
            $table->dropColumn(['demostracion_autorizada_at', 'demostracion_sha256']);
        });
    }
};

````

## backend-homologacion-main/database/migrations/2026_10_27_235053_create_user_signing_certificates_table.php

SHA-256 del archivo original: `be452a11730b94f5718336c3d67148ec79b568c019f23ce1abe0173b8511f58d`

````php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('user_signing_certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->string('ruta_archivo');
            $table->string('titular', 500);
            $table->string('emisor', 1000);
            $table->text('serial');
            $table->string('huella_sha256', 64);
            $table->timestampTz('valido_desde');
            $table->timestampTz('valido_hasta');
            $table->timestampTz('registrado_at');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_signing_certificates');
    }
};

````

## backend-homologacion-main/database/migrations/2026_10_27_235054_create_document_signature_records_table.php

SHA-256 del archivo original: `379fccb5177cbb35537dfc05107fbf1bb4dbe2fa957412fd2f5266d3c3693977`

````php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('document_signature_records', function (Blueprint $table) {
            $table->id();
            $table->uuid('verification_id')->unique();
            $table->foreignId('expediente_documento_id')->unique()->constrained('expediente_documentos')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('titular', 500);
            $table->string('emisor', 1000);
            $table->text('serial');
            $table->string('huella_sha256', 64);
            $table->string('hash_sha256', 64);
            $table->string('estado', 60);
            $table->timestampTz('firmado_at');
            $table->json('reporte');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('document_signature_records');
    }
};

````

## backend-homologacion-main/database/migrations/2026_10_28_001900_purge_previously_stored_signing_certificates.php

SHA-256 del archivo original: `455242e3ed935cb02284e00507b3a3b19e553a109ab82b67c46912d4756116b3`

````php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $disk = Storage::disk('local');
        DB::table('user_signing_certificates')->orderBy('id')->each(function (object $certificate) use ($disk): void {
            if (preg_match('~^firmas/[0-9]+-[a-f0-9]{32}\.p12\.enc$~D', $certificate->ruta_archivo)) {
                if ($disk->exists($certificate->ruta_archivo) && ! $disk->delete($certificate->ruta_archivo)) {
                    throw new RuntimeException('No se pudo eliminar un certificado previamente almacenado.');
                }
            }
            DB::table('user_signing_certificates')->where('id', $certificate->id)->delete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Los certificados eliminados deliberadamente no se restauran.
    }
};

````

## frontend-homologacion-ueb-main/components/app/document-signature.tsx

SHA-256 del archivo original: `74a4870e5c9dd7444bb4b0af3e9c0f2eda9d2fda0b4fed6ebe122d49e10d3248`

````tsx
'use client'

import { UploadedCertificateSignature } from './uploaded-certificate-signature'

export function DocumentSignature({ id, onSigned, label, requestId, prepareDemo, sendToSecretariat, allowEdit }: { id: number; available: boolean; onSigned: () => void; label?: string; requestId?: number; prepareDemo?: boolean; sendToSecretariat?: boolean; allowEdit?: boolean }) {
  return <UploadedCertificateSignature id={id} onSigned={onSigned} label={label} requestId={requestId} prepareDemo={prepareDemo} sendToSecretariat={sendToSecretariat} allowEdit={allowEdit} />
}

````

## frontend-homologacion-ueb-main/components/app/uploaded-certificate-signature.tsx

SHA-256 del archivo original: `d877915cd47e27865d522f0f8dc54dfcf2549a304471f5d9fe00fb0e6ed94deb`

````tsx
'use client'

import { useState } from 'react'
import { FileKey2 } from 'lucide-react'
import { DocumentPreviewDialog } from './document-preview-dialog'

export function UploadedCertificateSignature({ id, onSigned, label = 'Colocar firma y firmar PDF', requestId, prepareDemo, sendToSecretariat = false, allowEdit = true }: { id: number; onSigned: () => void; label?: string; requestId?: number; prepareDemo?: boolean; sendToSecretariat?: boolean; allowEdit?: boolean }) {
  const [open, setOpen] = useState(false)
  return <section className="uploaded-certificate-signature" aria-label="Firmar con archivo de certificado">
    <div className="saved-certificate-heading"><FileKey2 size={23} aria-hidden="true" /><div><h4>Firmar documento</h4><p>Revisa el PDF, ubica el sello y selecciona tu certificado.</p></div></div>
    <button type="button" className="btn btn-primary" onClick={() => setOpen(true)}>{label}</button>
    {open && <DocumentPreviewDialog id={id} title={requestId ? 'Informe técnico' : 'Documento para firma'} previewPath={prepareDemo && requestId ? `/coordinator/solicitudes/${requestId}/academic-documents/${id}/pdf` : `/document-signatures/${id}/signature-source`} canSign allowEdit={allowEdit} requestId={requestId} prepareDemo={prepareDemo} sendToSecretariat={sendToSecretariat} onClose={() => setOpen(false)} onChanged={onSigned} />}
  </section>
}

````

## frontend-homologacion-ueb-main/components/app/document-preview-dialog.tsx

SHA-256 del archivo original: `49b3eeb4b0955820273ca371498e26b1e1503b1ed7c9c79560ba700ecfd4f386`

````tsx
'use client'

import { useEffect, useRef, useState, type FormEvent } from 'react'
import { Eye, EyeOff, FileText, Pencil, Send, X } from 'lucide-react'
import { api, pdfPreview, upload } from '@/lib/api'
import { Alert, Field, fieldError, useAction } from './ui'
import { PdfSignaturePositioner, type SignaturePosition } from './pdf-signature-positioner'

type Authorization = { documento: number; version: number; sha256: string }
type Texts = { numero: string; antecedentes: string; analisis: string; conclusiones: string; recomendaciones: string }
type Edit = Authorization & { textos: Texts }
type Props = { id: number; title: string; previewPath: string; canSign?: boolean; allowEdit?: boolean; prepareDemo?: boolean; requestId?: number; sendToSecretariat?: boolean; onClose: () => void; onChanged: () => void; onViewed?: () => void }
const fields: [keyof Texts, string][] = [['numero', 'Número o referencia'], ['antecedentes', 'Antecedentes'], ['analisis', 'Análisis'], ['conclusiones', 'Conclusiones'], ['recomendaciones', 'Recomendaciones']]

export function DocumentPreviewDialog({ id, title, previewPath, canSign = false, allowEdit = true, prepareDemo = false, requestId, sendToSecretariat = false, onClose, onChanged, onViewed }: Props) {
  const dialog = useRef<HTMLDialogElement>(null)
  const fileInput = useRef<HTMLInputElement>(null)
  const changed = useRef(false)
  const needsPreparation = useRef(prepareDemo)
  const viewed = useRef(onViewed)
  viewed.current = onViewed
  const action = useAction({ persistErrors: true })
  const [documentId, setDocumentId] = useState(id)
  const [source, setSource] = useState(previewPath)
  const [preview, setPreview] = useState<string | null>(null)
  const [previewError, setPreviewError] = useState<Error | null>(null)
  const [previewAttempt, setPreviewAttempt] = useState(0)
  const [step, setStep] = useState<'preview' | 'sign' | 'edit'>('preview')
  const [authorization, setAuthorization] = useState<Authorization | null>(null)
  const [edit, setEdit] = useState<Edit | null>(null)
  const [position, setPosition] = useState<SignaturePosition | null>(null)
  const [secondPosition, setSecondPosition] = useState<SignaturePosition | null>(null)
  const [file, setFile] = useState<File | null>(null)
  const [password, setPassword] = useState('')
  const [visible, setVisible] = useState(false)
  useEffect(() => {
    const element = dialog.current
    const previous = window.document.body.style.overflow
    element?.showModal(); window.document.body.style.overflow = 'hidden'
    return () => { element?.close(); window.document.body.style.overflow = previous }
  }, [])
  useEffect(() => {
    let disposed = false
    let url: string | null = null
    setPreview(null); setPreviewError(null)
    void pdfPreview(source).then(blob => { if (!disposed) { url = URL.createObjectURL(blob); setPreview(url); viewed.current?.() } }).catch(error => { if (!disposed) setPreviewError(error) })
    return () => { disposed = true; if (url) URL.revokeObjectURL(url) }
  }, [source, previewAttempt])

  function clearSecrets() {
    setFile(null); setPassword(''); setVisible(false)
    if (fileInput.current) fileInput.current.value = ''
  }
  function close() {
    if (action.busy) return
    clearSecrets()
    if (changed.current) onChanged()
    onClose()
  }
  async function prepareActionableDocument() {
    if (!needsPreparation.current || !requestId) return documentId
    const result = await api<{ data: { id: number } }>(`/coordinator/solicitudes/${requestId}/academic-documents/${documentId}/prepare-real-signature`, { method: 'POST', body: { confirmar: true } })
    needsPreparation.current = false; changed.current = true; setDocumentId(result.data.id); setSource(`/coordinator/solicitudes/${requestId}/academic-documents/${result.data.id}/pdf`)
    return result.data.id
  }
  async function beginSigning() {
    const result = await action.run(async () => {
      const current = await prepareActionableDocument()
      return api<{ data: Authorization }>(`/document-signatures/${current}/uploaded-certificate`, { fresh: true })
    })
    if (result) { clearSecrets(); setPosition(null); setSecondPosition(null); setAuthorization(result.data); setStep('sign') }
  }
  async function beginEditing() {
    if (!requestId) return
    const result = await action.run(async () => {
      const current = await prepareActionableDocument()
      return api<{ data: Edit }>(`/coordinator/solicitudes/${requestId}/academic-documents/${current}/edit`, { fresh: true })
    })
    if (result) { clearSecrets(); setAuthorization(null); setPosition(null); setEdit(result.data); setStep('edit') }
  }
  async function save(event: FormEvent) {
    event.preventDefault()
    if (!requestId || !edit) return
    const result = await action.run(() => api<{ data: { id: number } }>(`/coordinator/solicitudes/${requestId}/academic-documents/${documentId}/edit`, { method: 'POST', body: { version: edit.version, sha256: edit.sha256, textos: edit.textos, confirmar: true } }), 'Nueva versión guardada. Revisa el informe actualizado antes de firmarlo.')
    if (result) {
      changed.current = true; setDocumentId(result.data.id); setSource(`/coordinator/solicitudes/${requestId}/academic-documents/${result.data.id}/pdf`); setStep('preview'); setEdit(null); setAuthorization(null); setPosition(null)
    }
  }
  async function sign(event: FormEvent) {
    event.preventDefault()
    if (!authorization || !position || !file || (sendToSecretariat && !secondPosition) || authorization.documento !== documentId) return
    try {
      const result = await action.run(() => upload(`/document-signatures/${documentId}/uploaded-certificate`, {
        certificado: file, certificado_password: password, version: String(authorization.version), sha256: authorization.sha256, confirmar: '1',
        ...(sendToSecretariat ? { enviar: '1' } : {}),
        ...Object.fromEntries(Object.entries(position).map(([key, value]) => [`posicion[${key}]`, String(value)])),
        ...(sendToSecretariat && secondPosition ? Object.fromEntries(Object.entries(secondPosition).map(([key, value]) => [`segunda_posicion[${key}]`, String(value)])) : {}),
      }), sendToSecretariat ? 'Informe firmado y enviado a Secretaría.' : 'Documento firmado y disponible para continuar el proceso.')
      if (result) { onChanged(); onClose() }
    } finally { clearSecrets() }
  }
  return <dialog className="document-preview-dialog" ref={dialog} aria-labelledby="document-dialog-title" onCancel={event => { event.preventDefault(); close() }}>
    <header className="document-dialog-header"><div><FileText size={24} aria-hidden="true" /><div><h2 id="document-dialog-title">{title}</h2><p>{step === 'edit' ? 'Corrige los textos y guarda una nueva versión.' : step === 'sign' ? 'Ubica el sello y selecciona tu certificado para firmar.' : 'Revisa el documento antes de continuar.'}</p></div></div><button type="button" className="btn btn-ghost" aria-label="Cerrar documento" disabled={action.busy} onClick={close}><X size={22} /></button></header>
    <div className="document-dialog-body">
      <Alert error={action.error} message={action.message} />
      {step === 'preview' && <>{previewError ? <Alert error={previewError} onRetry={() => setPreviewAttempt(value => value + 1)} /> : preview ? <iframe title={title === 'Informe técnico' ? 'Vista previa del informe técnico' : 'Previsualización PDF del expediente'} src={preview} /> : <p role="status">Cargando documento…</p>}</>}
      {step === 'edit' && edit && <form id="document-edit-form" className="document-edit-form" onSubmit={save}><p>Los datos del estudiante y las equivalencias se conservan. Cada guardado crea una nueva versión del informe.</p>{fields.map(([key, label]) => <Field key={key} label={label} error={fieldError(action.error, `textos.${key}`)}>{key === 'numero' ? <input name={`report_${key}`} maxLength={255} disabled={action.busy} value={edit.textos[key] ?? ''} onChange={event => setEdit({ ...edit, textos: { ...edit.textos, [key]: event.target.value } })} /> : <textarea name={`report_${key}`} rows={4} maxLength={10000} disabled={action.busy} value={edit.textos[key] ?? ''} onChange={event => setEdit({ ...edit, textos: { ...edit.textos, [key]: event.target.value } })} />}</Field>)}</form>}
      {step === 'sign' && <form id="document-signature-form" className="uploaded-certificate-form" onSubmit={sign}>
        {sendToSecretariat && <h3>Primera firma: oficio</h3>}
        <PdfSignaturePositioner id={documentId} disabled={action.busy} onChange={setPosition} initialPage={sendToSecretariat ? 'first' : 'last'} />
        {sendToSecretariat && <><h3>Segunda firma: informe técnico</h3><PdfSignaturePositioner id={documentId} disabled={action.busy} onChange={setSecondPosition} /></>}
        <div className="form-grid document-certificate-fields"><Field label="Archivo de firma (.p12 o .pfx)" required error={fieldError(action.error, 'certificado')}><input ref={fileInput} name="signature_certificate" type="file" accept=".p12,.pfx" required disabled={action.busy} onChange={event => setFile(event.target.files?.[0] ?? null)} /></Field><Field label="Contraseña del certificado" required error={fieldError(action.error, 'certificado_password')}><div className="signature-secret"><input name="signature_certificate_password" type={visible ? 'text' : 'password'} required autoComplete="off" maxLength={255} disabled={action.busy} value={password} onChange={event => setPassword(event.target.value)} /><button type="button" className="btn btn-outline" disabled={action.busy} aria-label={visible ? 'Ocultar contraseña del certificado' : 'Mostrar contraseña del certificado'} onClick={() => setVisible(value => !value)}>{visible ? <EyeOff size={18} /> : <Eye size={18} />}</button></div></Field></div>
        <p className="field-hint">El archivo y su contraseña se usan solo para esta firma. No se guardan.</p>
      </form>}
    </div>
    <footer className="document-dialog-footer">
      <button type="button" className="btn btn-outline" disabled={action.busy} onClick={close}>Cancelar</button>
      {canSign && allowEdit && requestId && step !== 'edit' && <button type="button" className="btn btn-outline" disabled={action.busy || !preview} onClick={() => void beginEditing()}><Pencil size={16} />Editar</button>}
      {step === 'edit' ? <><button type="button" className="btn btn-outline" disabled={action.busy} onClick={() => { setEdit(null); setStep('preview') }}>Volver al documento</button><button type="submit" form="document-edit-form" className="btn btn-primary" disabled={action.busy}>Guardar y previsualizar</button></> : canSign && (step === 'sign' ? <button type="submit" form="document-signature-form" className="btn btn-primary" disabled={action.busy || !file || !password || !position || (sendToSecretariat && !secondPosition)}><Send size={17} />{action.busy ? 'Firmando y enviando…' : 'Firmar y enviar'}</button> : <button type="button" className="btn btn-primary" disabled={action.busy || !preview} onClick={() => void beginSigning()}><Send size={17} />{action.busy ? 'Preparando firma…' : 'Firmar y enviar'}</button>)}
    </footer>
  </dialog>
}

````

## frontend-homologacion-ueb-main/components/app/pdf-signature-positioner.tsx

SHA-256 del archivo original: `52ec8ff5b6db38232ec018c0944bfc5488b42b612b42ff7442ff0c2ebbd3cdc4`

````tsx
'use client'

import { useEffect, useRef, useState, type KeyboardEvent, type PointerEvent } from 'react'
import type { PDFDocumentProxy, PDFPageProxy } from 'pdfjs-dist'
import { Move, QrCode } from 'lucide-react'
import { pdfPreview } from '@/lib/api'

export type SignaturePosition = { pagina: number; x1: number; y1: number; x2: number; y2: number }
type Viewport = ReturnType<PDFPageProxy['getViewport']>
type Placement = { left: number; top: number }

export function PdfSignaturePositioner({ id, disabled, onChange, initialPage = 'last' }: { id: number; disabled: boolean; onChange: (position: SignaturePosition | null) => void; initialPage?: 'first' | 'last' }) {
  const container = useRef<HTMLDivElement>(null)
  const canvas = useRef<HTMLCanvasElement>(null)
  const dragging = useRef(false)
  const [document, setDocument] = useState<PDFDocumentProxy | null>(null)
  const [page, setPage] = useState(1)
  const [width, setWidth] = useState(700)
  const [viewport, setViewport] = useState<Viewport | null>(null)
  const [placement, setPlacement] = useState<Placement | null>(null)
  const [error, setError] = useState('')
  const [attempt, setAttempt] = useState(0)
  useEffect(() => {
    const element = container.current
    if (!element) return
    const observer = new ResizeObserver(([entry]) => setWidth(Math.min(900, Math.max(200, entry.contentRect.width))))
    observer.observe(element)
    return () => observer.disconnect()
  }, [])
  useEffect(() => {
    let disposed = false
    let loading: ReturnType<typeof import('pdfjs-dist')['getDocument']> | undefined
    setError(''); setDocument(null); setViewport(null); setPlacement(null); onChange(null)
    void (async () => {
      const [pdfjs, blob] = await Promise.all([import('pdfjs-dist'), pdfPreview(`/document-signatures/${id}/signature-source`)])
      if (disposed) return
      pdfjs.GlobalWorkerOptions.workerSrc = `/pdfjs/pdf.worker.min.mjs?v=${pdfjs.version}`
      loading = pdfjs.getDocument({ data: new Uint8Array(await blob.arrayBuffer()), standardFontDataUrl: '/pdfjs/standard_fonts/', cMapUrl: '/pdfjs/cmaps/', cMapPacked: true, wasmUrl: '/pdfjs/wasm/' })
      const pdf = await loading.promise
      if (!disposed) { setDocument(pdf); setPage(initialPage === 'first' ? 1 : pdf.numPages) }
    })().catch(reason => { if (!disposed) setError(reason instanceof Error ? reason.message : 'No se pudo abrir el PDF.') })
    return () => { disposed = true; void loading?.destroy() }
  }, [id, attempt, onChange, initialPage])
  useEffect(() => {
    if (!document || !canvas.current) return
    let disposed = false
    let rendering: ReturnType<PDFPageProxy['render']> | undefined
    setViewport(null); setPlacement(null); onChange(null)
    void (async () => {
      const pdfPage = await document.getPage(page)
      if (disposed || !canvas.current) return
      const base = pdfPage.getViewport({ scale: 1 })
      const view = pdfPage.getViewport({ scale: width / base.width })
      const density = Math.min(window.devicePixelRatio || 1, 2)
      canvas.current.width = Math.floor(view.width * density)
      canvas.current.height = Math.floor(view.height * density)
      rendering = pdfPage.render({ canvas: canvas.current, viewport: view, transform: density === 1 ? undefined : [density, 0, 0, density, 0, 0] })
      await rendering.promise
      if (!disposed) { setError(''); setViewport(view) }
    })().catch(reason => { if (!disposed) setError(reason instanceof Error ? reason.message : 'No se pudo mostrar la página.') })
    return () => { disposed = true; rendering?.cancel() }
  }, [document, page, width, onChange])

  const stampWidth = viewport ? Math.min(260 * viewport.scale, viewport.width - 4) : 260
  const stampHeight = viewport ? Math.min(60 * viewport.scale, viewport.height - 4) : 60
  function place(left: number, top: number) {
    if (!viewport || disabled) return
    const next = { left: Math.max(0, Math.min(viewport.width - stampWidth, left)), top: Math.max(0, Math.min(viewport.height - stampHeight, top)) }
    setPlacement(next)
    const first = viewport.convertToPdfPoint(next.left, next.top)
    const second = viewport.convertToPdfPoint(next.left + stampWidth, next.top + stampHeight)
    const round = (value: number) => Math.round(value * 1000) / 1000
    onChange({ pagina: page, x1: round(Math.min(first[0], second[0])), y1: round(Math.min(first[1], second[1])), x2: round(Math.max(first[0], second[0])), y2: round(Math.max(first[1], second[1])) })
  }
  function point(event: PointerEvent<HTMLDivElement>) {
    if (!viewport) return
    const bounds = event.currentTarget.getBoundingClientRect()
    place((event.clientX - bounds.left) * viewport.width / bounds.width - stampWidth / 2, (event.clientY - bounds.top) * viewport.height / bounds.height - stampHeight / 2)
  }
  function keyboard(event: KeyboardEvent<HTMLButtonElement>) {
    if (!placement || !['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].includes(event.key)) return
    event.preventDefault()
    const step = event.shiftKey ? 15 : 3
    place(placement.left + (event.key === 'ArrowLeft' ? -step : event.key === 'ArrowRight' ? step : 0), placement.top + (event.key === 'ArrowUp' ? -step : event.key === 'ArrowDown' ? step : 0))
  }
  return <div className="signature-positioner" ref={container}>
    <div className="signature-position-toolbar"><label>Página <select aria-label="Página para colocar la firma" disabled={!document || disabled} value={page} onChange={event => { setPage(Number(event.target.value)); setViewport(null); setPlacement(null); onChange(null) }}>{Array.from({ length: document?.numPages ?? 1 }, (_, index) => <option key={index} value={index + 1}>{index + 1} de {document?.numPages ?? 1}</option>)}</select></label><span><Move size={16} />Haz clic o arrastra para ubicar el sello</span></div>
    {error && <div className="alert alert-error" role="alert">No se pudo mostrar el PDF. {error} <button type="button" className="btn btn-outline" disabled={disabled} onClick={() => setAttempt(value => value + 1)}>Reintentar</button></div>}
    {!viewport && !error && <p role="status">Cargando página del documento…</p>}
    <div className="signature-page-scroll"><div className="signature-page" style={{ width, display: error ? 'none' : undefined }} onPointerDown={event => { if (!viewport || disabled) return; event.preventDefault(); dragging.current = true; event.currentTarget.setPointerCapture(event.pointerId); point(event) }} onPointerMove={event => { if (dragging.current) point(event) }} onPointerUp={event => { dragging.current = false; if (event.currentTarget.hasPointerCapture(event.pointerId)) event.currentTarget.releasePointerCapture(event.pointerId) }} onPointerCancel={() => { dragging.current = false }}>
      <canvas ref={canvas} aria-label={`Página ${page} del documento para ubicar la firma`} />
      {viewport && placement && <button type="button" className="signature-placement" disabled={disabled} aria-label="Posición del sello de firma; usa las flechas para moverlo" onKeyDown={keyboard} style={{ left: `${100 * placement.left / viewport.width}%`, top: `${100 * placement.top / viewport.height}%`, width: `${100 * stampWidth / viewport.width}%`, height: `${100 * stampHeight / viewport.height}%` }}><QrCode aria-hidden="true" /><span>Firma electrónica<small>Titular del certificado · Fecha · QR</small></span></button>}
    </div></div>
    <p className="field-hint" aria-live="polite">{placement ? `Sello colocado en la página ${page}. Puedes arrastrarlo o moverlo con las flechas del teclado.` : 'Selecciona un espacio libre del documento. La firma se insertará en esa posición.'}</p>
  </div>
}

````

## frontend-homologacion-ueb-main/components/app/firmaec-signature.tsx

SHA-256 del archivo original: `89c3389cb9982378244c5721522a5dd8a414fd2c1962f9f464fd13bd3f709a1d`

````tsx
'use client'

import { FormEvent, useEffect, useRef, useState } from 'react'
import { api, ApiError } from '@/lib/api'
import { Alert, Field, fieldError, useAction } from './ui'

type Attempt = { id: string; documento: number; version: number; status: 'pending' | 'completed' | 'failed' | 'expired' | 'cancelled'; expires_at: string; launch_url: string | null; error_code: string | null }
type Status = { available: boolean; reason: string | null; environment: string; attempt: Attempt | null }

export function FirmaEcSignature({ id, onSigned }: { id: number; onSigned: () => void }) {
  const action = useAction()
  const [status, setStatus] = useState<Status | null>(null)
  const [open, setOpen] = useState(false)
  const [password, setPassword] = useState('')
  const [confirmed, setConfirmed] = useState(false)
  const [checking, setChecking] = useState(true)
  const notified = useRef<string | null>(null)
  const completed = useRef(onSigned)
  const activeDocument = useRef(id)
  activeDocument.current = id
  completed.current = onSigned

  useEffect(() => {
    let active = true
    notified.current = null
    setStatus(null); setOpen(false); setPassword(''); setConfirmed(false); setChecking(true)
    void api<{data: Status}>(`/document-signatures/${id}/firmaec`, { fresh: true }).then(result => {
      if (active) setStatus(result.data)
    }).catch(error => { if (active) action.setError(error) }).finally(() => { if (active) setChecking(false) })
    return () => { active = false }
  }, [id])

  const pending = status?.attempt?.documento === id && status?.attempt?.status === 'pending'
  useEffect(() => {
    if (!pending) return
    let active = true
    let running = false
    const refresh = async () => {
      if (running || !active) return
      running = true
      try {
        const result = await api<{data: Status}>(`/document-signatures/${id}/firmaec`, { fresh: true })
        if (!active) return
        setStatus(result.data)
        action.setError(null)
        if (result.data.attempt?.status === 'completed' && notified.current !== result.data.attempt.id) {
          notified.current = result.data.attempt.id
          setOpen(false); setPassword(''); setConfirmed(false)
          completed.current()
        }
      } catch (error) { if (active) action.setError(error instanceof Error ? error : new ApiError('No se pudo consultar el estado de FirmaEC.', 0)) }
      finally { running = false }
    }
    const interval = window.setInterval(() => void refresh(), 4000)
    const focus = () => void refresh()
    window.addEventListener('focus', focus)
    return () => { active = false; window.clearInterval(interval); window.removeEventListener('focus', focus) }
  }, [id, pending])

  async function start(event: FormEvent) {
    event.preventDefault()
    try {
      const result = await action.run(() => api<{data: Attempt}>(`/document-signatures/${id}/firmaec`, { method: 'POST', body: { current_password: password, confirmar: confirmed } }))
      if (activeDocument.current !== id) return
      if (result) {
        if (result.data.documento !== id || !result.data.launch_url?.startsWith('firmaec://')) {
          action.setError(new ApiError('FirmaEC no devolvió un enlace válido para este documento.', 502))
          return
        }
        setStatus(previous => previous ? { ...previous, attempt: result.data } : null)
        setOpen(false); setConfirmed(false)
      }
    } finally { setPassword('') }
  }

  async function cancel() {
    if (!status?.attempt) return
    const result = await action.run(async () => {
      await api(`/document-signatures/${id}/firmaec/${status.attempt!.id}`, { method: 'DELETE' })
      return true
    })
    if (result && activeDocument.current === id) setStatus(previous => previous?.attempt ? { ...previous, attempt: { ...previous.attempt, status: 'cancelled', launch_url: null } } : previous)
  }

  return <div className="firmaec-signature">
    <h4>FirmaEC</h4>
    <Alert error={action.error} message={action.message} />
    <p>El certificado y su contraseña se seleccionan en la aplicación FirmaEC de tu equipo. Mantén esta página abierta para recibir el documento firmado.</p>
    {checking ? <p role="status">Consultando configuración de FirmaEC…</p> : !status?.available && <p role="status">{status?.reason || 'FirmaEC necesita la configuración del servicio institucional en Administración → Firma electrónica.'}</p>}
    {status?.available && status.environment === 'pruebas' && <p className="field-hint">Conexión al entorno de pruebas de FirmaEC. Utiliza documentos de prueba.</p>}
    {pending && status?.attempt ? <>
      <p role="status">Versión {status.attempt.version} preparada. Pendiente de firma y devolución desde FirmaEC.</p>
      {status.attempt.launch_url?.startsWith('firmaec://') && <a className="btn btn-primary" href={status.attempt.launch_url}>Abrir FirmaEC para firmar</a>}
      <p>Permite que el navegador abra FirmaEC, revisa el PDF y firma con tu propio certificado. La solicitud caduca a los 5 minutos; si no se abre, instala FirmaEC desde su sitio oficial.</p>
      <button type="button" className="btn btn-outline" disabled={action.busy} onClick={() => void cancel()}>Cancelar intento FirmaEC</button>
    </> : <>
      {status?.attempt?.status === 'completed' && <p role="status">Documento firmado y verificado con FirmaEC.</p>}
      {status?.attempt?.status === 'failed' && <p role="alert">El documento recibido no superó la validación. El trámite conserva su estado. Revisa el certificado, el titular y la versión e inicia un nuevo intento. Código: {status.attempt.error_code}</p>}
      {status?.attempt?.status === 'expired' && <p role="status">La solicitud FirmaEC caducó. Revisa el documento e inicia un nuevo intento.</p>}
      {status?.attempt?.status !== 'completed' && !open && <button type="button" className="btn btn-primary" disabled={checking || !status?.available || action.busy} onClick={() => { action.setError(null); setOpen(true) }}>Firmar con FirmaEC</button>}
      {open && <form className="form-grid firmaec-authorization" onSubmit={start}>
        <label><input type="checkbox" checked={confirmed} required disabled={action.busy} onChange={event => setConfirmed(event.target.checked)} /> Revisé esta versión del documento y autorizo enviarla al servicio institucional de FirmaEC para firmarla.</label>
        <Field label="Contraseña de acceso al sistema UEB para autorizar FirmaEC" required error={fieldError(action.error, 'current_password')} hint="La contraseña de tu certificado se introduce después, dentro de FirmaEC."><input required name="firmaec_current_password" type="password" autoComplete="current-password" value={password} disabled={action.busy} onChange={event => setPassword(event.target.value)} /></Field>
        <div className="form-actions"><button className="btn btn-primary" disabled={action.busy || !confirmed}>{action.busy ? 'Preparando documento…' : 'Preparar firma con FirmaEC'}</button><button type="button" className="btn btn-outline" disabled={action.busy} onClick={() => { setOpen(false); setPassword(''); setConfirmed(false) }}>Cancelar autorización FirmaEC</button></div>
      </form>}
    </>}
    <p><a href="https://www.firmadigital.gob.ec/descargar-firmaec/" target="_blank" rel="noopener noreferrer">Descargar FirmaEC oficial</a></p>
  </div>
}

````

## frontend-homologacion-ueb-main/components/app/demonstration-signature.tsx

SHA-256 del archivo original: `9289eabdef79af4bda2c5d62d4eda813089becbe01e74cd066b418a7b75606c6`

````tsx
'use client'
import { FormEvent, useState } from 'react'
import { api } from '@/lib/api'
import { Alert, Field, useAction } from './ui'
export function DemonstrationSignature({id,authorization,onSigned}:{id:number;authorization:{sha256:string;version:number};onSigned:()=>void}) {
 const action=useAction();const [confirming,setConfirming]=useState(false);const [password,setPassword]=useState('')
 async function submit(event:FormEvent){event.preventDefault();try{const result=await action.run(()=>api(`/document-signatures/${id}/demonstration`,{method:'POST',body:{...authorization,current_password:password,confirmar:true}}),'Paso completado correctamente.');if(result){setConfirming(false);onSigned()}}finally{setPassword('')}}
 return <div className="document-signature"><Alert error={action.error} message={action.message}/>{!confirming?<button type="button" className="btn btn-primary" onClick={()=>setConfirming(true)}>Firmar</button>:<form className="form-grid" onSubmit={submit}><p>Confirma que revisaste el documento y deseas continuar con esta versión.</p><Field label="Contraseña de acceso al sistema UEB" required><input name="demonstration_password" autoComplete="current-password" type="password" required value={password} disabled={action.busy} onChange={e=>setPassword(e.target.value)}/></Field><div className="form-actions"><button type="button" className="btn btn-outline" disabled={action.busy} onClick={()=>{setConfirming(false);setPassword('')}}>Cancelar</button><button className="btn btn-primary" disabled={action.busy}>{action.busy?'Procesando…':'Confirmar paso'}</button></div></form>}</div>
}

````

## frontend-homologacion-ueb-main/views/admin/signature-configuration.tsx

SHA-256 del archivo original: `fb7d32e6141377722258aedfd1e55e1599992e6d85ba022e59304ad62e8a56c1`

````tsx
'use client'

import { FormEvent, useState } from 'react'
import { ShieldCheck } from 'lucide-react'
import { api, upload } from '@/lib/api'
import { formatDate } from '@/lib/format'
import { Alert, Field, Loading, PageHeader, Panel, useAction, useAsync } from '@/components/app/ui'
import { FirmaEcConfiguration } from './firmaec-configuration'

type Status = { available: boolean; enabled: boolean; runtime_ready: boolean; reason: string | null; configuration: null | { provider: string; valid_until: string; updated_at: string; reference: string; certificates: { subject: string; sha256: string; expires_at: string }[] } }

export function SignatureConfiguration() {
  const current = useAsync(() => api<{data: Status}>('/admin/signature-configuration').then(r => r.data), [])
  const action = useAction()
  const [password, setPassword] = useState('')
  const [confirming, setConfirming] = useState(false)
  const [roots, setRoots] = useState<File | null>(null)
  const [revocations, setRevocations] = useState<File | null>(null)
  const [reference, setReference] = useState('')
  const [attempt, setAttempt] = useState(0)

  async function save(event: FormEvent) {
    event.preventDefault()
    if (!confirming) { setConfirming(true); return }
    try {
      const result = await action.run(() => upload('/admin/signature-configuration', { current_password: password, confirmar: '1', referencia: reference, ...(roots && revocations ? { autoridades: roots, revocaciones: revocations } : {}) }), 'Configuración de firma actualizada.')
      if (result) await current.reload()
    } finally {
      setPassword(''); setRoots(null); setRevocations(null); setConfirming(false); setAttempt(value => value + 1)
    }
  }

  return <>
    <PageHeader icon={ShieldCheck} kicker="ADMINISTRACIÓN" title="Firma electrónica" subtitle="Configuración compartida para las firmas del Coordinador y del Decano." />
    <FirmaEcConfiguration />
    <Alert error={action.error ?? current.error} message={action.message} />
    {current.loading && !current.data ? <Loading /> : <Panel title={current.data?.available ? 'Firma disponible' : 'Configuración pendiente'}>
      <p>{current.data?.reason ?? 'Los firmantes pueden cargar su archivo .p12/.pfx y sus contraseñas en el documento que les corresponde.'}</p>
      <p>La disponibilidad corresponde a las autoridades configuradas. Un certificado de otra entidad necesita su cadena de confianza y sus revocaciones vigentes.</p>
      {current.data?.configuration && <><p>{current.data.configuration.provider} · Actualizada: {formatDate(current.data.configuration.updated_at, true)} · Revocaciones válidas hasta: {formatDate(current.data.configuration.valid_until, true)}</p><details><summary>Autoridades de confianza</summary>{current.data.configuration.certificates.map(c => <p key={c.sha256}><strong>{c.subject}</strong><br />Vigencia: {formatDate(c.expires_at)}<br /><small>SHA-256: {c.sha256}</small></p>)}</details></>}
    </Panel>}
    <Panel title="Configurar firma real">
      <p><strong>Actualizar Security Data CA-2:</strong> sin archivos adjuntos se consultan sus repositorios públicos oficiales. La actualización comprueba la firma y vigencia de las listas de revocación.</p>
      <p><strong>Lazzate / eNext u otra cadena:</strong> abre la configuración avanzada y carga los dos paquetes públicos. Deben incluir la revocación de las autoridades intermedias y de los certificados de usuario. La carga sustituye la configuración activa; agrupa las entidades que necesites conservar en los mismos paquetes.</p>
      <form className="form-grid" onSubmit={save}>
        <Field label="Confirma la contraseña de tu cuenta de Administrador" required><input required type="password" autoComplete="current-password" disabled={action.busy} value={password} onChange={e => setPassword(e.target.value)} /></Field>
        <details><summary>Configuración avanzada con archivos públicos de autoridad</summary><p>Utiliza esta opción para otra cadena de certificación. Aquí se cargan certificados públicos de autoridad y CRL; los archivos personales .p12/.pfx se cargan únicamente al firmar un documento.</p><Field label="Autoridades raíz e intermedias (.pem/.cer/.crt/.der)"><input key={`roots-${attempt}`} type="file" accept=".pem,.cer,.crt,.der" disabled={action.busy} required={!!revocations} onChange={e => {setRoots(e.target.files?.[0] ?? null); setConfirming(false)}} /></Field><Field label="Listas de revocación (.pem/.crl/.der)"><input key={`crls-${attempt}`} type="file" accept=".pem,.crl,.der" disabled={action.busy} required={!!roots} onChange={e => {setRevocations(e.target.files?.[0] ?? null); setConfirming(false)}} /></Field><Field label="Referencia del origen de los archivos"><input maxLength={500} value={reference} disabled={action.busy} onChange={e => setReference(e.target.value)} /></Field></details>
        {confirming && <p role="alert">¿Confirmas la actualización de las autoridades y revocaciones utilizadas por todos los firmantes? La configuración anterior se conserva en su historial.</p>}
        <div className="form-actions"><button className="btn btn-primary" disabled={action.busy || !current.data?.runtime_ready}>{action.busy ? 'Comprobando configuración…' : confirming ? 'Confirmar configuración de firma' : 'Revisar actualización de firma'}</button>{confirming && <button type="button" className="btn btn-outline" disabled={action.busy} onClick={() => setConfirming(false)}>Cancelar</button>}</div>
      </form>
    </Panel>
  </>
}

````

## frontend-homologacion-ueb-main/views/admin/firmaec-configuration.tsx

SHA-256 del archivo original: `9ab71a95c388b7b9d9939681a767a22d51a69b0251618f65862c6e9d0c4552c0`

````tsx
'use client'

import { FormEvent, useEffect, useState } from 'react'
import { api } from '@/lib/api'
import { Alert, Field, Loading, Panel, fieldError, useAction, useAsync } from '@/components/app/ui'

type Status = { enabled: boolean; available: boolean; configured: boolean; mode: string; environment: string; system: string; service_url: string; api_url: string; api_key_configured: boolean; callback_key_configured: boolean; callback_url: string; callback_https: boolean; reason: string | null; runtime_ready: boolean }

export function FirmaEcConfiguration() {
  const current = useAsync(() => api<{data: Status}>('/admin/firmaec-configuration').then(result => result.data), [])
  const action = useAction()
  const [enabled, setEnabled] = useState(false)
  const [mode, setMode] = useState('descentralizada')
  const [environment, setEnvironment] = useState('pruebas')
  const [system, setSystem] = useState('')
  const [serviceUrl, setServiceUrl] = useState('')
  const [apiUrl, setApiUrl] = useState('')
  const [apiKey, setApiKey] = useState('')
  const [callbackKey, setCallbackKey] = useState('')
  const [password, setPassword] = useState('')
  const [confirmed, setConfirmed] = useState(false)

  useEffect(() => {
    const value = current.data
    if (!value || typeof value.enabled !== 'boolean') return
    setEnabled(value.enabled); setMode(value.mode); setEnvironment(value.environment); setSystem(value.system); setServiceUrl(value.service_url); setApiUrl(value.api_url)
  }, [current.data])

  async function save(event: FormEvent) {
    event.preventDefault()
    try {
      const result = await action.run(() => api<{data: Status; message: string}>('/admin/firmaec-configuration', { method: 'POST', body: { enabled, mode, environment, system, service_url: serviceUrl, api_url: apiUrl, api_key: apiKey || null, callback_key: callbackKey || null, current_password: password, confirmar: confirmed } }), 'Configuración FirmaEC guardada. Comprueba la conexión firmando un documento.')
      if (result) { setConfirmed(false); current.reload() }
    } finally { setPassword(''); setApiKey(''); setCallbackKey('') }
  }

  return <Panel title="Integración con FirmaEC">
    <Alert error={current.error ?? action.error} message={action.message} />
    <p>FirmaEC abre su aplicación en el equipo del firmante y devuelve el PDF a este sistema. El servicio institucional debe estar registrado y habilitado.</p>
    <p>Solicita a TI el nombre registrado del sistema, la URL del servicio y, en modalidad descentralizada, la URL del componente API. Las claves se introducen aquí y se guardan cifradas; nunca se muestran al firmante.</p>
    <details><summary>Datos que TI debe configurar en FirmaEC</summary><p>Registrar el sistema con su clave de envío, la URL completa de retorno indicada abajo y una clave de retorno independiente (campo apikeyrest del sistema en FirmaEC). La clave de envío se entrega a esta aplicación en texto original; FirmaEC administra su hash según su configuración.</p><p>Habilitar HTTPS, acceso de red entre ambos servidores y las autoridades, revocaciones y servicios de tiempo utilizados por FirmaEC. Instalar la aplicación actual de FirmaEC en los equipos de Coordinación y Decanato.</p><p><a href="https://www.firmadigital.gob.ec/informacion-para-desarrolladores/" target="_blank" rel="noopener noreferrer">Documentación oficial de integración</a></p></details>
    {current.loading ? <Loading /> : <>
      <p role="status">{current.data?.available ? 'Configuración lista para intentar la conexión. Falta acreditar el funcionamiento con una firma real.' : current.data?.reason || 'FirmaEC pendiente de configuración.'}</p>
      <p>URL de retorno que debe registrarse: <code>{current.data?.callback_url || 'Pendiente de configurar la URL del backend'}</code></p>
      {current.data && !current.data.callback_https && <p role="alert">El backend necesita su dirección pública HTTPS en APP_URL para recibir el retorno de FirmaEC. La dirección local de desarrollo no es accesible desde un servicio externo.</p>}
      <form className="form-grid firmaec-configuration" onSubmit={save}>
        <label><input type="checkbox" checked={enabled} disabled={action.busy} onChange={event => setEnabled(event.target.checked)} /> Habilitar FirmaEC institucional</label>
        <Field label="Modalidad"><select value={mode} disabled={action.busy} onChange={event => setMode(event.target.value)}><option value="descentralizada">Descentralizada · servidor institucional</option><option value="centralizada">Centralizada · servicio MINTEL autorizado</option></select></Field>
        <Field label="Entorno"><select value={environment} disabled={action.busy} onChange={event => setEnvironment(event.target.value)}><option value="pruebas">Pruebas</option><option value="produccion">Producción</option></select></Field>
        <Field label="Nombre del sistema registrado en FirmaEC" required={enabled} error={fieldError(action.error, 'system')}><input name="firmaec_system" required={enabled} maxLength={80} pattern="[a-zA-Z0-9][a-zA-Z0-9_-]*" value={system} disabled={action.busy} onChange={event => setSystem(event.target.value)} /></Field>
        <Field label="URL HTTPS de firmadigital-servicio" required={enabled} error={fieldError(action.error, 'service_url')} hint="URL base que termina en /servicio. La aplicación añade /documentos."><input name="firmaec_service_url" type="url" required={enabled} maxLength={500} value={serviceUrl} disabled={action.busy} onChange={event => setServiceUrl(event.target.value)} /></Field>
        {mode === 'descentralizada' && <Field label="URL HTTPS de firmadigital-api" required={enabled} error={fieldError(action.error, 'api_url')} hint="URL base que termina en /api; la aplicación de escritorio la utiliza para conectarse al servicio institucional."><input name="firmaec_api_url" type="url" required={enabled} maxLength={500} value={apiUrl} disabled={action.busy} onChange={event => setApiUrl(event.target.value)} /></Field>}
        <Field label="Clave API para enviar documentos" required={enabled && !current.data?.api_key_configured} error={fieldError(action.error, 'api_key')} hint={current.data?.api_key_configured ? 'Ya existe una clave guardada. Deja vacío para conservarla.' : 'Solicítala a TI; no es la contraseña de ningún certificado.'}><input name="firmaec_api_key" type="password" autoComplete="new-password" required={enabled && !current.data?.api_key_configured} minLength={16} maxLength={512} value={apiKey} disabled={action.busy} onChange={event => setApiKey(event.target.value)} /></Field>
        <Field label="Clave API de retorno (apikeyrest)" required={enabled && !current.data?.callback_key_configured} error={fieldError(action.error, 'callback_key')} hint={current.data?.callback_key_configured ? 'Ya existe una clave guardada. Deja vacío para conservarla.' : 'Debe coincidir con apikeyrest registrado en FirmaEC. Usa una clave distinta de la de envío.'}><input name="firmaec_callback_key" type="password" autoComplete="new-password" required={enabled && !current.data?.callback_key_configured} minLength={16} maxLength={512} value={callbackKey} disabled={action.busy} onChange={event => setCallbackKey(event.target.value)} /></Field>
        <Field label="Contraseña del Administrador para configurar FirmaEC" required><input name="firmaec_admin_password" type="password" autoComplete="current-password" required value={password} disabled={action.busy} onChange={event => setPassword(event.target.value)} /></Field>
        <label><input type="checkbox" checked={confirmed} required disabled={action.busy} onChange={event => setConfirmed(event.target.checked)} /> Confirmo la configuración del servicio institucional. Cambiarla invalida los intentos de firma pendientes.</label>
        <div className="form-actions"><button className="btn btn-primary" disabled={action.busy || !confirmed}>{action.busy ? 'Guardando FirmaEC…' : 'Guardar configuración FirmaEC'}</button></div>
      </form>
    </>}
  </Panel>
}

````

## frontend-homologacion-ueb-main/lib/api.ts

SHA-256 del archivo original: `838a6ae9ea2051f986d09f7d114a7cd5ed5aa61b6c0b53148e0d1408fc733084`

````typescript
import { RequestCache } from './request-cache'

/**
 * Cliente de la API de homologación (Laravel + Sanctum, tokens Bearer).
 * Contrato: backend/docs/api.md y backend/docs/frontend-integration.md
 */

const API_URL = (process.env.NEXT_PUBLIC_API_URL || 'http://127.0.0.1:8000/api/v1').replace(/\/$/, '')
const reads = new RequestCache()
export function invalidateApiCache() { reads.clear() }

const TOKEN_KEY = 'ueb_token'
const PENDING_USER_KEY = 'ueb_pending_password_user'

// ---------------------------------------------------------------------------
// Tipos del contrato
// ---------------------------------------------------------------------------

export type UserRole = 'administrador' | 'coordinador' | 'estudiante' | 'secretaria' | 'decano'

export type ApiUser = {
  tipo_identificacion?: string;
  must_change_password?: boolean;
  password_temporal?: boolean;
  password_changed_at?: string | null;
  id: number
  nombres_completos: string
  nombres?: string | null
  apellidos?: string | null
  cedula: string | null
  email: string
  numero_celular: string | null
  puede_eliminar?: boolean
  cuenta_activa: boolean
  roles: UserRole[]
  facultades?: {id:number;nombre:string}[]
  carreras_coordinadas?: { id: number; nombre: string }[]
}

export type Paginated<T> = {
  success: boolean
  data: T[]
  links: { first: string | null; last: string | null; prev: string | null; next: string | null }
  meta: { current_page: number; last_page: number; per_page: number; total: number }
}

export type EstadoConteo = { estado: string; total: number }

/** Solicitud tal como la devuelven /admin y /coordinator (estado_actual es objeto). */
export type SolicitudResumen = {
  id: number
  procedencia_estudios: string | null
  carrera?: { id: number; nombre: string } | null
  estudiante?: { id: number; nombres_completos: string; cedula: string | null; email: string }
  coordinador?: { id: number; nombres_completos: string; email: string } | null
  estado_actual?: { id: number; nombre: string } | null
  created_at: string
}

/** Solicitud tal como la devuelve /student (estado_actual es texto). */
export type SolicitudEstudiante = {
  id: number
  procedencia_estudios: string | null
  carrera?: { id: number; nombre: string } | null
  coordinador?: { id: number; nombres_completos: string } | null
  tramite?: { id: number; tipo_tramite: string; tipo_proceso: string }
  estado_actual: string | null
  puede_editar: boolean
  puede_enviar: boolean
  created_at: string
}

export type ReporteSolicitudes = {
  success: boolean
  data: {
    filtros_aplicados: Record<string, unknown>
    total: number
    por_estado: EstadoConteo[]
    registros: SolicitudResumen[]
    paginacion: { current_page: number; last_page: number; per_page: number; total: number }
  }
}

export type AdminDashboard = {
  success: boolean
  data: {
    usuarios: { total: number; por_rol: { rol: string; total: number }[]; activos: number; inactivos: number }
    solicitudes: { total: number; por_estado: EstadoConteo[] }
    estudiantes: { total: number }
    carreras: { activas: number }
    importaciones: { total: number; recientes: ImportSummary[] }
    usuarios_recientes: (Pick<ApiUser, 'id' | 'nombres_completos' | 'email' | 'roles'> & { created_at: string })[]
  }
}

export type ImportSummary = {
  id: number
  confirmado_at: string
  resultado: { creados: number; existentes: number; errores: number } | null
}

// ---------------------------------------------------------------------------
// Token
// ---------------------------------------------------------------------------

function storage(): Storage[] {
  if (typeof window === 'undefined') return []
  return [window.sessionStorage, window.localStorage]
}

export function getToken(): string | null {
  for (const s of storage()) {
    const value = s.getItem(TOKEN_KEY)
    if (value) return value
  }
  return null
}

/** remember=true lo conserva al cerrar el navegador (localStorage); si no, solo en la pestaña. */
export function setToken(token: string, remember: boolean) {
  clearToken()
  if (typeof window === 'undefined') return
  ;(remember ? window.localStorage : window.sessionStorage).setItem(TOKEN_KEY, token)
}

export function clearToken() {
  invalidateApiCache()
  for (const s of storage()) {
    s.removeItem(TOKEN_KEY)
    s.removeItem(PENDING_USER_KEY)
  }
}

/** Conserva la preferencia de sesión y sustituye el token revocado tras el cambio. */
export function replaceToken(token: string) {
  const remember = typeof window !== 'undefined' && !!window.localStorage.getItem(TOKEN_KEY)
  setToken(token, remember)
}

// Permite a la app reaccionar a un 401 en cualquier petición (volver al login).
let unauthorizedHandler: (() => void) | null = null
export function onUnauthorized(handler: (() => void) | null) {
  unauthorizedHandler = handler
}

// ---------------------------------------------------------------------------
// Errores
// ---------------------------------------------------------------------------

export class ApiError extends Error {
  status: number
  errors: Record<string, string[]>
  code?: string
  constructor(message: string, status: number, errors: Record<string, string[]> = {}, code?: string) {
    super(message)
    this.name = 'ApiError'
    this.status = status
    this.errors = errors
    this.code = code
  }
}

const fallbackMessages: Record<number, string> = {
  401: 'Tu sesión no es válida. Inicia sesión nuevamente.',
  403: 'No tienes permiso para esta acción o tu cuenta está inactiva.',
  404: 'El recurso solicitado no está disponible.',
  409: 'La solicitud cambió de estado. Actualiza e inténtalo de nuevo.',
  422: 'Revisa los datos ingresados.',
  429: 'Demasiadas peticiones. Espera un momento antes de reintentar.',
  500: 'Error interno del servidor. Informa al equipo de Backend.',
}

async function parseError(response: Response): Promise<ApiError> {
  const data = await response.json().catch(() => ({}))
  const message = data.message || fallbackMessages[response.status] || 'La operación falló.'
  return new ApiError(message, response.status, data.errors ?? {}, data.code)
}

// ---------------------------------------------------------------------------
// Petición base
// ---------------------------------------------------------------------------

type Query = Record<string, string | number | boolean | undefined | null>

type RequestOptions = {
  method?: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE'
  body?: unknown
  query?: Query
  /** No redirigir al login ante un 401 (p. ej. credenciales incorrectas en /login). */
  skipAuthRedirect?: boolean
  fresh?: boolean
}

function buildUrl(path: string, query?: Query) {
  const url = new URL(`${API_URL}${path.startsWith('/') ? path : `/${path}`}`)
  if (query) {
    for (const [key, value] of Object.entries(query)) {
      if (value !== undefined && value !== null && value !== '') url.searchParams.set(key, String(value))
    }
  }
  url.searchParams.sort()
  return url.toString()
}

function authHeaders(): Record<string, string> {
  const headers: Record<string, string> = { Accept: 'application/json' }
  const token = getToken()
  if (token) headers.Authorization = `Bearer ${token}`
  return headers
}

async function handleFailure(response: Response, skipAuthRedirect?: boolean, requestToken = getToken()): Promise<never> {
  const error = await parseError(response)
  if (response.status === 401 && !skipAuthRedirect && requestToken === getToken()) {
    clearToken()
    unauthorizedHandler?.()
  }
  throw error
}

export async function api<T = unknown>(path: string, options: RequestOptions = {}): Promise<T> {
  const { method = 'GET', body, query, skipAuthRedirect, fresh } = options
  const token = getToken()
  const url = buildUrl(path, query)
  const headers = authHeaders()
  if (body !== undefined) headers['Content-Type'] = 'application/json'
  const request = async (): Promise<T> => {
    let response: Response
    try {
      response = await fetch(url, { method, headers, cache: 'no-store', body: body === undefined ? undefined : JSON.stringify(body) })
    } catch {
      throw new ApiError('No se pudo conectar con la API. Verifica que el backend est? encendido.', 0)
    }
    if (!response.ok) return handleFailure(response, skipAuthRedirect, token)
    if (method !== 'GET') invalidateApiCache()
    return response.status === 204 ? undefined as T : await response.json() as T
  }
  // Verificar autenticaci?n con el servidor; conservar lecturas solo en esta pesta?a.
  const cacheable = method === 'GET' && !!token && !skipAuthRedirect && !/^\/(?:me|auth|login|logout)(?:[/?]|$)/.test(path)
  if (!cacheable) return request()
  const key = token + ':' + url
  return fresh ? reads.refresh(key, request) : reads.read(key, request)
}

// ---------------------------------------------------------------------------
// Archivos
// ---------------------------------------------------------------------------

/** Sube archivos mediante multipart. El navegador establece Content-Type y boundary. */
export async function upload<T = unknown>(path: string, fields: Record<string, string | Blob>): Promise<T> {
  const token = getToken()
  const form = new FormData()
  for (const [key, value] of Object.entries(fields)) form.append(key, value)
  let response: Response
  try {
    response = await fetch(buildUrl(path), { method: 'POST', headers: authHeaders(), body: form })
  } catch {
    throw new ApiError('No se pudo subir el archivo. Comprueba la conexión con el servidor e intenta nuevamente.', 0)
  }
  if (!response.ok) return handleFailure(response, false, token)
  let result: T
  try {
    result = await response.json() as T
  } catch {
    throw new ApiError('El servidor devolvió una respuesta inválida al cargar el archivo. Intenta nuevamente o contacta al administrador.', 502)
  }
  invalidateApiCache()
  return result
}

/**
 * Descarga un archivo protegido. Acepta un download_url relativo del backend
 * ("/api/v1/...") o una ruta relativa a la API ("/student/...").
 */
export async function pdfPreview(path: string): Promise<Blob> {
  const token=getToken()
  let response:Response
  try { response=await fetch(buildUrl(path),{headers:authHeaders(),cache:'no-store'}) }
  catch { throw new ApiError('No se pudo cargar la vista previa del PDF.',0) }
  if(!response.ok)return handleFailure(response,false,token)
  if(!response.headers.get('content-type')?.includes('application/pdf'))throw new ApiError('El servidor no devolvió un documento PDF.',502)
  return response.blob()
}

export async function download(pathOrUrl: string, filename = 'documento.pdf') {
  const origin = new URL(API_URL).origin
  const url = pathOrUrl.startsWith('/api/') ? new URL(pathOrUrl, origin).toString() : buildUrl(pathOrUrl)
  if (new URL(url).origin !== origin) throw new ApiError('Destino de descarga no permitido.', 0)

  const response = await fetch(url, { headers: authHeaders() })
  if (!response.ok) return handleFailure(response)

  const blob = await response.blob()
  const objectUrl = URL.createObjectURL(blob)
  const link = document.createElement('a')
  link.href = objectUrl
  link.download = filename
  document.body.appendChild(link)
  link.click()
  link.remove()
  URL.revokeObjectURL(objectUrl)
}

// ---------------------------------------------------------------------------
// Autenticación
// ---------------------------------------------------------------------------

export async function loginRequest(email: string, password: string, remember = false) {
  const data = await api<{ success: boolean; user: ApiUser; token: string; token_type: string }>('/login', {
    method: 'POST',
    body: { email, password },
    skipAuthRedirect: true,
  })
  setToken(data.token, remember)
  // Este dato solo restaura el formulario obligatorio; los permisos se validan en el backend.
  if (typeof window !== 'undefined' && (data.user.must_change_password || data.user.password_temporal)) {
    ;(remember ? window.localStorage : window.sessionStorage).setItem(PENDING_USER_KEY, JSON.stringify(data.user))
  }
  return data.user
}

export async function getCurrentUser() {
  try {
    const data = await api<{ success: boolean; user: ApiUser }>('/me')
    for (const s of storage()) s.removeItem(PENDING_USER_KEY)
    return data.user
  } catch (error) {
    // /me también está bloqueado hasta cambiar la contraseña; nunca se abre el panel desde la caché.
    if (error instanceof ApiError && error.code === 'PASSWORD_CHANGE_REQUIRED') {
      for (const s of storage()) {
        const cached = s.getItem(PENDING_USER_KEY)
        if (cached) {
          try {
            const pending = JSON.parse(cached) as ApiUser
            return { ...pending, must_change_password: true, password_temporal: true }
          } catch { s.removeItem(PENDING_USER_KEY) }
        }
      }
    }
    throw error
  }
}

export async function logoutRequest() {
  try {
    if (getToken()) await api('/logout', { method: 'POST', skipAuthRedirect: true })
  } finally {
    clearToken()
  }
}

export function primaryRole(user: ApiUser): UserRole {
  if (user.roles.includes('administrador')) return 'administrador'
  if (user.roles.includes('coordinador')) return 'coordinador'
  if (user.roles.includes('decano')) return 'decano'
  if (user.roles.includes('secretaria')) return 'secretaria'
  return 'estudiante'
}

export function getApiUrl() {
  return API_URL
}

// ---------------------------------------------------------------------------
// Endpoints usados por el panel
// ---------------------------------------------------------------------------

export const adminApi = {
  dashboard: () => api<AdminDashboard>('/admin/dashboard'),
  reporteSolicitudes: (query: Query = {}) => api<ReporteSolicitudes>('/admin/reports/solicitudes', { query }),
}

export const coordinatorApi = {
  reporteSolicitudes: (query: Query = {}) => api<ReporteSolicitudes>('/coordinator/reports/solicitudes', { query }),
}

export const studentApi = {
  solicitudes: (query: Query = {}) => api<Paginated<SolicitudEstudiante>>('/student/solicitudes', { query }),
  notificaciones: (query: Query = {}) =>
    api<Paginated<{ id: string; read_at: string | null }> & { sin_leer: number }>('/student/notificaciones', { query }),
}

````

## frontend-homologacion-ueb-main/lib/pdfjs-assets.mjs

SHA-256 del archivo original: `52c233a450607b0707ad9637ab7b896f289ff3ddb18a543b3c321331e4cb4bcd`

````javascript
import { cp, mkdir } from 'node:fs/promises'
import { fileURLToPath } from 'node:url'

const source = new URL('../node_modules/pdfjs-dist/', import.meta.url)
const destination = new URL('../public/pdfjs/', import.meta.url)
await mkdir(destination, { recursive: true })
for (const entry of ['build/pdf.worker.min.mjs', 'standard_fonts', 'cmaps', 'wasm']) {
  const target = entry.startsWith('build/') ? 'pdf.worker.min.mjs' : entry
  await cp(fileURLToPath(new URL(entry, source)), fileURLToPath(new URL(target, destination)), { recursive: true })
}

````

## backend-homologacion-main/tests/Signing/test_pdf_signing.py

SHA-256 del archivo original: `a76fdcb4a135622da9d80b52083fe316cab0c443128ee514a02448ad456b75d9`

````python
import base64
import hashlib
import importlib.util
import io
import json
import tempfile
import sys
import unittest
from datetime import datetime, timedelta, timezone
from pathlib import Path

from cryptography import x509
from cryptography.hazmat.primitives import hashes, serialization
from cryptography.hazmat.primitives.asymmetric import rsa
from cryptography.hazmat.primitives.serialization import pkcs12
from cryptography.x509.oid import NameOID
from pyhanko.pdf_utils import generic
from pyhanko.pdf_utils.writer import PdfFileWriter, PageObject

sys.path.insert(0, str(Path(__file__).parents[2] / "resources/signing"))
SPEC = importlib.util.spec_from_file_location("pdf_signing", Path(__file__).parents[2] / "resources/signing/pdf_signing.py")
worker = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(worker)


class PdfSigningTest(unittest.TestCase):
    def test_two_visible_signatures_cover_the_same_report(self):
        pdf = PdfFileWriter()
        for _ in range(2):
            contents = pdf.add_object(generic.StreamObject(stream_data=b''))
            pdf.insert_page(PageObject(contents=contents, media_box=(0, 0, 595, 842)))
        with (self.path / 'original.pdf').open('wb') as original:
            pdf.write(original)
        request = self.request()
        request.update({'position': {'pagina': 1, 'x1': 40, 'y1': 50, 'x2': 300, 'y2': 110}, 'second_position': {'pagina': 2, 'x1': 40, 'y1': 200, 'x2': 300, 'y2': 260}, 'verification_url': 'https://example.test/verify'})
        evidence = worker.sign_registered(request)
        self.assertEqual(2, evidence['signature_count'])
        self.assertTrue(evidence['cryptographic_valid'])
        from pyhanko.pdf_utils.reader import PdfFileReader
        with (self.path / 'signed.pdf').open('rb') as source:
            signatures = PdfFileReader(source).embedded_regular_signatures
            self.assertEqual(2, len(signatures))
            self.assertTrue(all('/AP' in s.sig_field for s in signatures))
            self.assertNotEqual(signatures[0].sig_field.raw_get('/P').reference, signatures[1].sig_field.raw_get('/P').reference)
        signed = self.path / 'signed.pdf'
        signed.write_bytes(signed.read_bytes() + b'\ncorrupt')
        with self.assertRaises(Exception):
            worker.verify_registered({**request, 'signed': str(signed)})

    def setUp(self):
        self.directory = tempfile.TemporaryDirectory(prefix="ueb-signing-test-")
        self.addCleanup(self.directory.cleanup)
        self.path = Path(self.directory.name)
        self.now = datetime.now(timezone.utc)
        self.root_key = rsa.generate_private_key(public_exponent=65537, key_size=2048)
        self.root_name = x509.Name([x509.NameAttribute(NameOID.COMMON_NAME, "UEB TEST ROOT ONLY")])
        self.root = (
            x509.CertificateBuilder().subject_name(self.root_name).issuer_name(self.root_name)
            .public_key(self.root_key.public_key()).serial_number(1)
            .not_valid_before(self.now - timedelta(days=1)).not_valid_after(self.now + timedelta(days=30))
            .add_extension(x509.BasicConstraints(ca=True, path_length=None), critical=True)
            .add_extension(x509.KeyUsage(True, False, False, False, False, True, True, False, False), critical=True)
            .add_extension(x509.SubjectKeyIdentifier.from_public_key(self.root_key.public_key()), False)
            .sign(self.root_key, hashes.SHA256())
        )
        (self.path / "root.pem").write_bytes(self.root.public_bytes(serialization.Encoding.PEM))
        self.leaf_key = rsa.generate_private_key(public_exponent=65537, key_size=2048)
        self.leaf = self.certificate()
        self.crl()
        pdf = PdfFileWriter()
        contents = pdf.add_object(generic.StreamObject(stream_data=b""))
        pdf.insert_page(PageObject(contents=contents, media_box=(0, 0, 595, 842)))
        with (self.path / "original.pdf").open("wb") as output:
            pdf.write(output)

    def certificate(self, expired=False, identity="PASSPORT001", securitydata_identity=None, securitydata_location='extension', alternative_securitydata_identity=None, identity_oid='1.3.6.1.4.1.37746.3.1'):
        subject = [x509.NameAttribute(NameOID.COMMON_NAME, "TEST SIGNER")]
        if identity is not None:
            subject.append(x509.NameAttribute(NameOID.SERIAL_NUMBER, identity))
        oid = x509.ObjectIdentifier(identity_oid)
        if securitydata_identity is not None and securitydata_location == 'subject':
            subject.append(x509.NameAttribute(oid, securitydata_identity))
        builder = (
            x509.CertificateBuilder()
            .subject_name(x509.Name(subject))
            .issuer_name(self.root_name).public_key(self.leaf_key.public_key()).serial_number(2)
            .not_valid_before(self.now - timedelta(days=3))
            .not_valid_after(self.now + timedelta(days=-1 if expired else 10))
            .add_extension(x509.BasicConstraints(ca=False, path_length=None), True)
            .add_extension(x509.KeyUsage(True, True, False, False, False, False, False, False, False), True)
            .add_extension(x509.AuthorityKeyIdentifier.from_issuer_public_key(self.root_key.public_key()), False)
        )
        if securitydata_identity is not None:
            from asn1crypto import core
            if securitydata_location == 'extension':
                builder = builder.add_extension(x509.UnrecognizedExtension(oid, core.UTF8String(securitydata_identity).dump()), False)
            elif securitydata_location == 'other_name':
                builder = builder.add_extension(x509.SubjectAlternativeName([x509.OtherName(oid, core.UTF8String(securitydata_identity).dump())]), False)
            elif securitydata_location == 'directory_name':
                builder = builder.add_extension(x509.SubjectAlternativeName([x509.DirectoryName(x509.Name([x509.NameAttribute(oid, securitydata_identity)]))]), False)
        if alternative_securitydata_identity is not None:
            from asn1crypto import core
            builder = builder.add_extension(x509.SubjectAlternativeName([x509.OtherName(oid, core.UTF8String(alternative_securitydata_identity).dump())]), False)
        return builder.sign(self.root_key, hashes.SHA256())

    def crl(self, revoked=False, expired=False):
        builder = x509.CertificateRevocationListBuilder().issuer_name(self.root_name)
        builder = builder.last_update(self.now - timedelta(days=2)).next_update(self.now + timedelta(days=-1 if expired else 7))
        builder = builder.add_extension(x509.AuthorityKeyIdentifier.from_issuer_public_key(self.root_key.public_key()), False)
        if revoked:
            builder = builder.add_revoked_certificate(x509.RevokedCertificateBuilder().serial_number(2).revocation_date(self.now - timedelta(days=1)).build())
        (self.path / "revocations.crl").write_bytes(builder.sign(self.root_key, hashes.SHA256()).public_bytes(serialization.Encoding.DER))

    def request(self):
        p12 = pkcs12.serialize_key_and_certificates(b"test-only", self.leaf_key, self.leaf, [self.root], serialization.BestAvailableEncryption(b"TestPassword!"))
        return {"action": "sign", "original": str(self.path / "original.pdf"), "output": str(self.path / "signed.pdf"), "identity": "PASSPORT001", "roots": str(self.path / "root.pem"), "crls": str(self.path / "revocations.crl"), "certificate": base64.b64encode(p12).decode(), "password": "TestPassword!"}

    def verify(self, expected="PASSPORT001"):
        return worker.verify(str(self.path / "signed.pdf"), str(self.path / "original.pdf"), expected, str(self.path / "root.pem"), str(self.path / "revocations.crl"))

    def test_real_pades_signature_validates_integrity_identity_and_revocation(self):
        evidence = worker.sign(self.request())
        self.assertEqual(hashlib.sha256((self.path / "signed.pdf").read_bytes()).hexdigest(), evidence["verified_hash"])
        self.assertEqual("validated-with-administrator-managed-crls", evidence["revocation"])
        self.assertEqual(evidence["certificate_fingerprint"], self.verify()["certificate_fingerprint"])

    def test_external_inspection_checks_pdf_and_identity_without_claiming_ca_trust(self):
        evidence = worker.sign(self.request())
        inspected = worker.inspect_external_signature(str(self.path / 'signed.pdf'), str(self.path / 'original.pdf'), 'PASSPORT001')
        self.assertEqual(evidence['certificate_fingerprint'], inspected['certificate_fingerprint'])
        self.assertEqual('2', inspected['certificate_serial'])
        self.assertFalse(inspected['trust_validated'])
        with self.assertRaises(ValueError):
            worker.inspect_external_signature(str(self.path / 'signed.pdf'), str(self.path / 'original.pdf'), 'OTHERPERSON')

    def test_external_inspection_rejects_content_changed_before_a_valid_signature(self):
        from pyhanko.pdf_utils.incremental_writer import IncrementalPdfFileWriter
        with (self.path / 'original.pdf').open('rb') as source:
            writer = IncrementalPdfFileWriter(source)
            page_ref = writer.root['/Pages']['/Kids'].raw_get(0)
            page = page_ref.get_object()
            page['/MediaBox'] = generic.ArrayObject([generic.NumberObject(n) for n in [0, 0, 594, 842]])
            writer.mark_update(page_ref)
            with (self.path / 'changed.pdf').open('wb') as output:
                writer.write(output)
        request = self.request()
        request['original'] = str(self.path / 'changed.pdf')
        worker.sign(request)
        with self.assertRaises(ValueError):
            worker.inspect_external_signature(str(self.path / 'signed.pdf'), str(self.path / 'original.pdf'), 'PASSPORT001')

    def test_external_inspection_accepts_an_approval_signature_with_a_visible_stamp(self):
        from pyhanko.pdf_utils.incremental_writer import IncrementalPdfFileWriter
        from pyhanko.sign import signers
        from pyhanko.sign.fields import SigFieldSpec, SigSeedSubFilter
        request = self.request()
        signer = signers.SimpleSigner.load_pkcs12_data(base64.b64decode(request['certificate']), other_certs=[], passphrase=b'TestPassword!')
        metadata = signers.PdfSignatureMetadata(field_name='Signature1', subfilter=SigSeedSubFilter.PADES)
        with (self.path / 'original.pdf').open('rb') as source, (self.path / 'signed.pdf').open('wb') as output:
            signers.sign_pdf(IncrementalPdfFileWriter(source), metadata, signer=signer, new_field_spec=SigFieldSpec('Signature1', box=(20, 20, 240, 80)), output=output)
        inspected = worker.inspect_external_signature(str(self.path / 'signed.pdf'), str(self.path / 'original.pdf'), 'PASSPORT001')
        self.assertEqual('2', inspected['certificate_serial'])
        self.assertFalse(inspected['trust_validated'])

    def test_another_person_cannot_use_the_signature(self):
        worker.sign(self.request())
        with self.assertRaises(ValueError):
            self.verify("OTHERPERSON")

    def test_modifying_signed_bytes_invalidates_signature(self):
        worker.sign(self.request())
        data = (self.path / "signed.pdf").read_bytes().replace(b"/MediaBox [ 0 0 595 842 ]", b"/MediaBox [ 0 0 594 842 ]")
        if data == (self.path / "signed.pdf").read_bytes():
            data = data.replace(b"/Type /Page", b"/Type /Pags", 1)
        (self.path / "signed.pdf").write_bytes(data)
        with self.assertRaises(Exception):
            self.verify()

    def test_securitydata_holder_identity_is_read_from_its_official_oid(self):
        self.leaf = self.certificate(identity='DEVICE0001', securitydata_identity='PASSPORT001')
        worker.sign(self.request())
        self.assertEqual(self.verify()['original_hash'], hashlib.sha256((self.path / 'original.pdf').read_bytes()).hexdigest())

    def test_securitydata_holder_oid_cannot_be_replaced_by_another_persons_serial(self):
        self.leaf = self.certificate(identity='PASSPORT001', securitydata_identity='OTHERPERSON')
        with self.assertRaises(ValueError):
            worker.sign(self.request())

    def test_securitydata_holder_oid_is_supported_in_subject_and_alternative_names(self):
        for location in ['subject', 'other_name', 'directory_name']:
            with self.subTest(location=location):
                self.leaf = self.certificate(identity='DEVICE0001', securitydata_identity='PASSPORT001', securitydata_location=location)
                worker.sign(self.request())
                self.assertEqual(self.verify()['original_hash'], hashlib.sha256((self.path / 'original.pdf').read_bytes()).hexdigest())

    def test_lazzate_holder_oid_signs_and_verifies_in_its_documented_locations(self):
        for location in ['extension', 'subject', 'other_name', 'directory_name']:
            with self.subTest(location=location):
                self.leaf = self.certificate(identity=None, securitydata_identity='PASSPORT001', securitydata_location=location, identity_oid='1.3.6.1.4.1.59382.3.1')
                worker.sign(self.request())
                self.assertEqual(self.verify()['original_hash'], hashlib.sha256((self.path / 'original.pdf').read_bytes()).hexdigest())

    def test_lazzate_repeated_matching_extension_and_alternative_name_are_supported(self):
        self.leaf = self.certificate(identity=None, securitydata_identity='PASSPORT001', alternative_securitydata_identity='PASSPORT001', identity_oid='1.3.6.1.4.1.59382.3.1')
        worker.sign(self.request())
        self.assertEqual(self.verify()['original_hash'], hashlib.sha256((self.path / 'original.pdf').read_bytes()).hexdigest())

    def test_lazzate_holder_cannot_be_replaced_with_another_persons_serial_number(self):
        self.leaf = self.certificate(identity='PASSPORT001', securitydata_identity='OTHERPERSON', identity_oid='1.3.6.1.4.1.59382.3.1')
        with self.assertRaises(worker.SignatureFailure) as caught:
            worker.sign(self.request())
        self.assertEqual(caught.exception.code, 'SIGN_IDENTITY_MISMATCH')

    def test_an_unknown_oid_with_the_same_suffix_is_not_used_as_holder_identification(self):
        self.leaf = self.certificate(identity=None, securitydata_identity='PASSPORT001', identity_oid='1.3.6.1.4.1.99999.3.1')
        with self.assertRaises(worker.SignatureFailure) as caught:
            worker.sign(self.request())
        self.assertEqual(caught.exception.code, 'SIGN_IDENTITY_UNREADABLE')

    def test_alternative_holder_id_overrides_matching_serial_of_another_person(self):
        for location in ['subject', 'other_name', 'directory_name']:
            with self.subTest(location=location):
                self.leaf = self.certificate(identity='PASSPORT001', securitydata_identity='OTHERPERSON', securitydata_location=location)
                with self.assertRaises(worker.SignatureFailure) as caught:
                    worker.sign(self.request())
                self.assertEqual(caught.exception.code, 'SIGN_IDENTITY_MISMATCH')

    def test_identity_mismatch_diagnostic_only_exposes_masked_identifications(self):
        import contextlib
        from unittest.mock import patch
        self.leaf = self.certificate(identity='DEVICE0001', securitydata_identity='OTHERPERSON')
        output = io.StringIO()
        with patch.object(worker.sys, 'stdin', io.StringIO(json.dumps(self.request()))), contextlib.redirect_stdout(output):
            self.assertEqual(worker.main(), 1)
        diagnostic = json.loads(output.getvalue())
        self.assertEqual(diagnostic['identity_comparison'], {'account': '****T001', 'certificate': '****RSON', 'source': 'securitydata'})
        self.assertNotIn('OTHERPERSON', output.getvalue())
        self.assertNotIn('PASSPORT001', output.getvalue())

    def test_conflicting_securitydata_holder_fields_cannot_be_used_to_choose_an_identity(self):
        self.leaf = self.certificate(securitydata_identity='PASSPORT001', alternative_securitydata_identity='OTHERPERSON')
        with self.assertRaises(worker.SignatureFailure) as caught:
            worker.sign(self.request())
        self.assertEqual(caught.exception.code, 'SIGN_IDENTITY_UNREADABLE')

    def test_unreadable_identity_diagnostic_contains_field_identifiers_without_personal_values(self):
        import contextlib
        from unittest.mock import patch
        self.leaf = self.certificate(securitydata_identity='PASSPORT001', alternative_securitydata_identity='OTHERPERSON')
        output = io.StringIO()
        with patch.object(worker.sys, 'stdin', io.StringIO(json.dumps(self.request()))), contextlib.redirect_stdout(output):
            self.assertEqual(worker.main(), 1)
        diagnostic = json.loads(output.getvalue())
        self.assertEqual(diagnostic['identity_structure']['reason'], 'conflicting')
        self.assertEqual(diagnostic['identity_structure']['alternative_oids'], ['1.3.6.1.4.1.37746.3.1'])
        for secret in ['PASSPORT001', 'OTHERPERSON', 'TEST SIGNER', 'TestPassword!']:
            self.assertNotIn(secret, output.getvalue())

    def test_certificate_without_identification_reports_missing_fields_and_cannot_sign(self):
        self.leaf = self.certificate(identity=None)
        with self.assertRaises(worker.SignatureFailure) as caught:
            worker.sign(self.request())
        self.assertEqual(caught.exception.code, 'SIGN_IDENTITY_UNREADABLE')
        self.assertEqual(caught.exception.identity_structure['reason'], 'missing')

    def test_administrative_ca_and_revocation_bundles_are_cryptographically_inspected(self):
        evidence = worker.inspect_trust(str(self.path / 'root.pem'), str(self.path / 'revocations.crl'))
        self.assertEqual(evidence['certificates'][0]['sha256'], self.root.fingerprint(hashes.SHA256()).hex())
        self.assertGreater(evidence['valid_until'], self.now.isoformat())

    def test_administrative_bundle_rejects_expired_revocation_data(self):
        self.crl(expired=True)
        with self.assertRaises(ValueError):
            worker.inspect_trust(str(self.path / 'root.pem'), str(self.path / 'revocations.crl'))

    def test_signing_uses_intermediate_ca_without_treating_it_as_a_trust_anchor(self):
        issuer_key = rsa.generate_private_key(public_exponent=65537, key_size=2048)
        issuer_name = x509.Name([x509.NameAttribute(NameOID.COMMON_NAME, 'TEST INTERMEDIATE')])
        issuer = (x509.CertificateBuilder().subject_name(issuer_name).issuer_name(self.root_name)
                  .public_key(issuer_key.public_key()).serial_number(3)
                  .not_valid_before(self.now - timedelta(days=1)).not_valid_after(self.now + timedelta(days=20))
                  .add_extension(x509.BasicConstraints(ca=True, path_length=0), True)
                  .add_extension(x509.KeyUsage(True, False, False, False, False, True, True, False, False), True)
                  .add_extension(x509.SubjectKeyIdentifier.from_public_key(issuer_key.public_key()), False)
                  .add_extension(x509.AuthorityKeyIdentifier.from_issuer_public_key(self.root_key.public_key()), False)
                  .sign(self.root_key, hashes.SHA256()))
        self.leaf = (x509.CertificateBuilder().subject_name(self.leaf.subject).issuer_name(issuer_name)
                     .public_key(self.leaf_key.public_key()).serial_number(10)
                     .not_valid_before(self.now - timedelta(days=1)).not_valid_after(self.now + timedelta(days=10))
                     .add_extension(x509.BasicConstraints(ca=False, path_length=None), True)
                     .add_extension(x509.KeyUsage(True, True, False, False, False, False, False, False, False), True)
                     .add_extension(x509.AuthorityKeyIdentifier.from_issuer_public_key(issuer_key.public_key()), False)
                     .sign(issuer_key, hashes.SHA256()))
        revocations = (x509.CertificateRevocationListBuilder().issuer_name(issuer_name)
                       .last_update(self.now - timedelta(hours=1)).next_update(self.now + timedelta(days=1))
                       .add_extension(x509.AuthorityKeyIdentifier.from_issuer_public_key(issuer_key.public_key()), False)
                       .sign(issuer_key, hashes.SHA256()))
        (self.path / 'root.pem').write_bytes(self.root.public_bytes(serialization.Encoding.PEM) + issuer.public_bytes(serialization.Encoding.PEM))
        original_crl = x509.load_der_x509_crl((self.path / 'revocations.crl').read_bytes())
        (self.path / 'revocations.crl').write_bytes(original_crl.public_bytes(serialization.Encoding.PEM) + revocations.public_bytes(serialization.Encoding.PEM))
        worker.inspect_trust(str(self.path / 'root.pem'), str(self.path / 'revocations.crl'))
        worker.sign(self.request())
        self.assertEqual(self.verify()['verified_hash'], hashlib.sha256((self.path / 'signed.pdf').read_bytes()).hexdigest())

        (self.path / 'revocations.crl').write_bytes(revocations.public_bytes(serialization.Encoding.PEM))
        with self.assertRaises(worker.TrustFailure) as caught:
            worker.inspect_trust(str(self.path / 'root.pem'), str(self.path / 'revocations.crl'))
        self.assertEqual(worker.failure_code(caught.exception), 'TRUST_INTERMEDIATE_REVOCATION_MISSING')

    def test_ldap_decoder_rejects_unbounded_and_truncated_values(self):
        from securitydata_trust import _parse
        for data in [b'\x30\x80', b'\x30\x84\x02\x00\x00\x00', b'\x30\x02a']:
            with self.subTest(data=data), self.assertRaises(ValueError):
                _parse(data)

    def test_appending_bytes_is_not_accepted_as_an_intact_document(self):
        worker.sign(self.request())
        with (self.path / "signed.pdf").open("ab") as output:
            output.write(b"\nUNSIGNED CONTENT\n")
        with self.assertRaises(ValueError):
            self.verify()

    def test_expired_certificate_cannot_sign(self):
        self.leaf = self.certificate(expired=True)
        with self.assertRaises(Exception):
            worker.sign(self.request())

    def test_revoked_certificate_cannot_sign(self):
        self.crl(revoked=True)
        with self.assertRaises(Exception):
            worker.sign(self.request())

    def test_outdated_revocation_data_cannot_sign(self):
        self.crl(expired=True)
        with self.assertRaises(Exception):
            worker.sign(self.request())

    def test_wrong_certificate_password_does_not_sign(self):
        request = self.request()
        request["password"] = "incorrect"
        with self.assertRaises(worker.SignatureFailure) as caught:
            worker.sign(request)
        self.assertEqual(worker.failure_code(caught.exception), 'SIGN_CERTIFICATE_OPEN_FAILED')

    def test_nested_securitydata_identity_encoding_is_supported(self):
        from asn1crypto import core
        self.assertEqual(worker.identity_text(core.OctetString(core.UTF8String('PASSPORT001').dump()).dump()), 'PASSPORT001')

    def test_diagnostic_output_excludes_exception_messages_and_passwords(self):
        import contextlib
        from unittest.mock import patch
        output = io.StringIO()
        with patch.object(worker.sys, 'stdin', io.StringIO('{"action":"sign","password":"SECRET-DO-NOT-LOG"}')), patch.object(worker, 'sign', side_effect=RuntimeError('SECRET-DO-NOT-LOG')), contextlib.redirect_stdout(output):
            self.assertEqual(worker.main(), 1)
        self.assertNotIn('SECRET-DO-NOT-LOG', output.getvalue())
        self.assertIn('RuntimeError', output.getvalue())

    def test_certificate_from_an_untrusted_authority_cannot_be_used(self):
        request = self.request()
        different_root = PdfSigningTest()
        different_root.setUp()
        try:
            request["roots"] = str(different_root.path / "root.pem")
            request["crls"] = str(different_root.path / "revocations.crl")
            with self.assertRaises(Exception):
                worker.sign(request)
        finally:
            different_root.doCleanups()

    def test_signature_cannot_be_associated_with_an_unrelated_original(self):
        worker.sign(self.request())
        (self.path / "original.pdf").write_bytes(b"%PDF-1.4 unrelated file")
        with self.assertRaises(ValueError):
            self.verify()


if __name__ == "__main__":
    unittest.main()

````

## backend-homologacion-main/tests/Signing/create_fixture.py

SHA-256 del archivo original: `2d3347a5d361045deb045a2f2727c76dd7d8d2832bd36812487b7482303f66c2`

````python
"""Creates encrypted test credentials in the PHPUnit test's private directory."""
import sys
from pathlib import Path
from cryptography.hazmat.primitives import serialization
from cryptography.hazmat.primitives.serialization import pkcs12
from test_pdf_signing import PdfSigningTest

case = PdfSigningTest()
case.setUp()
try:
    if len(sys.argv) > 2:
        case.leaf = case.certificate(identity=sys.argv[2])
    if '--lazzate' in sys.argv:
        case.leaf = case.certificate(identity=None, securitydata_identity=sys.argv[2], alternative_securitydata_identity=sys.argv[2], identity_oid='1.3.6.1.4.1.59382.3.1')
    if '--no-identity' in sys.argv:
        case.leaf = case.certificate(identity=None)
    if '--multipage' in sys.argv:
        from pyhanko.pdf_utils.writer import PdfFileWriter, PageObject
        from pyhanko.pdf_utils import generic
        writer = PdfFileWriter()
        contents = writer.add_object(generic.StreamObject(stream_data=b''))
        for rotation in (0, 90):
            page = PageObject(contents=contents, media_box=(0, 0, 595, 842))
            page[generic.pdf_name('/Rotate')] = generic.NumberObject(rotation)
            writer.insert_page(page)
        with (case.path / 'original.pdf').open('wb') as output:
            writer.write(output)
    destination = Path(sys.argv[1])
    destination.mkdir(parents=True, exist_ok=True)
    for name in ["root.pem", "revocations.crl", "original.pdf"]:
        (destination / name).write_bytes((case.path / name).read_bytes())
    (destination / "test.p12").write_bytes(pkcs12.serialize_key_and_certificates(
        b"UEB-TEST-ONLY", case.leaf_key, case.leaf, [case.root], serialization.BestAvailableEncryption(b" TestPassword! " if "--spaces" in sys.argv else b"TestPassword!")
    ))
finally:
    case.doCleanups()

````

## backend-homologacion-main/tests/Feature/RegisteredCertificateTest.php

SHA-256 del archivo original: `972ddc2681b762612202aaf8a2012f2bd62dd307017d5123c8c0eda079642398`

````php
<?php

namespace Tests\Feature;

use App\Models\DocumentSignatureRecord;
use App\Models\Facultad;
use App\Models\TramiteProceso;
use App\Models\User;
use App\Models\UserSigningCertificate;
use App\Services\DecanatoWorkflowService;
use App\Services\DemonstrationSignatureService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Coordinator\CoordinatorWorkflowTestCase;

class RegisteredCertificateTest extends CoordinatorWorkflowTestCase
{
    private function fixture(array $flags = []): array
    {
        $c = $this->scenario('informe_pendiente_firma');
        Cache::flush();
        config(['signatures.demo_enabled' => false, 'signatures.trust_roots' => '', 'signatures.crls' => '']);
        $c['coordinator']->update(['password_temporal' => false]);
        $c['solicitud']->update(['tramite_proceso_id' => TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'reconocimiento'))->firstOrFail()->id, 'documentacion_versionada' => true]);
        $directory = storage_path('framework/cache/registered-signature-'.Str::uuid());
        try {
            $process = Process::env(config('signatures.process_environment', []))->timeout(30)->run([config('signatures.python'), base_path('tests/Signing/create_fixture.py'), $directory, $c['coordinator']->cedula, ...$flags]);
            $this->assertTrue($process->successful(), $process->errorOutput());
            $p12 = file_get_contents($directory.'/test.p12');
            $pdf = file_get_contents($directory.'/original.pdf');
            $root = file_get_contents($directory.'/root.pem');
            $crl = file_get_contents($directory.'/revocations.crl');
        } finally {
            File::deleteDirectory($directory);
        }
        $path = 'informes-tecnicos/solicitud-'.$c['solicitud']->id.'-original.pdf';
        Storage::disk('local')->put($path, $pdf);
        $c['solicitud']->resultado()->create(['coordinador_id' => $c['coordinator']->id, 'conclusion_general' => 'total', 'total_creditos_reconocidos' => 4, 'ruta_informe_tecnico' => $path]);
        $doc = $c['solicitud']->documentosGenerados()->create(['tipo' => 'informe', 'version' => 1, 'autor_id' => $c['coordinator']->id, 'ruta_pdf' => $path, 'sha256' => hash('sha256', $pdf), 'contenido' => ['plantilla_provisional' => true]]);

        return [...$c, ...compact('p12', 'pdf', 'root', 'crl', 'doc')];
    }

    private function body(array $c): array
    {
        return ['certificado' => UploadedFile::fake()->createWithContent('firma.p12', $c['p12']), 'certificado_password' => 'TestPassword!', 'version' => (string) $c['doc']->version, 'sha256' => $c['doc']->sha256, 'confirmar' => '1', 'posicion' => ['pagina' => '1', 'x1' => '40', 'y1' => '50', 'x2' => '300', 'y2' => '100'], 'segunda_posicion' => ['pagina' => '1', 'x1' => '40', 'y1' => '200', 'x2' => '300', 'y2' => '250']];
    }

    public function test_each_signature_requires_file_and_only_certificate_password_and_never_stores_credentials(): void
    {
        $c = $this->fixture();
        $url = '/api/v1/document-signatures/'.$c['doc']->id.'/uploaded-certificate';
        $this->getJson($url)->assertOk()->assertJsonPath('data.version', 1);
        $this->get('/api/v1/document-signatures/'.$c['doc']->id.'/signature-source')->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->postJson($url, [...$this->body($c), 'certificado' => null])->assertUnprocessable()->assertJsonValidationErrors('certificado');
        $this->postJson($url, $this->body($c))->assertOk()->assertJsonPath('data.revocacion_verificada', false);
        $signed = $c['doc']->fresh();
        $record = DocumentSignatureRecord::sole();
        $this->assertNotNull($signed->firma_verificada_at);
        $this->assertNull($signed->demostracion_autorizada_at);
        $this->assertSame($c['pdf'], Storage::disk('local')->get($signed->ruta_pdf));
        $this->assertStringStartsWith($c['pdf'], Storage::disk('local')->get($signed->ruta_firmado));
        $this->assertTrue($record->reporte['visible_stamp']);
        $this->assertSame('sha512', $record->reporte['digest_algorithm']);
        $this->assertEquals([40, 50, 300, 100], $record->reporte['stamp_rectangle']);
        $this->assertDatabaseCount('user_signing_certificates', 0);
        $this->assertSame([], Storage::disk('local')->files('firmas'));
        $this->assertSame([], Storage::disk('local')->files('firmas-entrada'));
        $this->assertStringNotContainsString('TestPassword!', json_encode($record->toArray()));
        $this->getJson('/api/v1/signature-verifications/'.$record->verification_id)->assertOk()->assertJsonPath('data.archivo_integro', true);
        $this->get('/api/v1/signature-verifications/'.$record->verification_id)->assertOk()->assertSee('Verificación de firma electrónica')->assertDontSee($signed->ruta_firmado);
        $this->postJson($url, $this->body($c))->assertStatus(409);
        Storage::disk('local')->put($signed->ruta_firmado, '%PDF-alterado');
        $this->getJson('/api/v1/signature-verifications/'.$record->verification_id)->assertStatus(409)->assertJsonPath('data.estado', 'alterado');
    }

    public function test_different_identification_is_allowed_and_actual_certificate_holder_is_preserved(): void
    {
        $c = $this->fixture();
        $c['coordinator']->update(['cedula' => 'DIFFERENT123']);
        $this->postJson('/api/v1/document-signatures/'.$c['doc']->id.'/uploaded-certificate', $this->body($c))->assertOk();
        $record = DocumentSignatureRecord::sole();
        $this->assertSame($c['coordinator']->id, $record->user_id);
        $this->assertSame($record->reporte['certificate_details']['titular'], $record->titular);
        $this->assertNotEmpty($record->huella_sha256);
        $this->assertDatabaseCount('user_signing_certificates', 0);
    }

    public function test_bad_password_stale_version_and_invalid_position_preserve_original(): void
    {
        $c = $this->fixture();
        $url = '/api/v1/document-signatures/'.$c['doc']->id.'/uploaded-certificate';
        $this->postJson($url, [...$this->body($c), 'certificado_password' => 'incorrecta'])->assertUnprocessable()->assertJsonPath('code', 'SIGN_CERTIFICATE_OPEN_FAILED');
        $this->postJson($url, [...$this->body($c), 'version' => 2])->assertStatus(409);
        $this->postJson($url, [...$this->body($c), 'posicion' => ['pagina' => 1, 'x1' => 0, 'y1' => 0, 'x2' => 1000, 'y2' => 80]])->assertUnprocessable()->assertJsonPath('code', 'SIGN_POSITION_INVALID');
        $this->postJson($url, [...$this->body($c), 'posicion' => ['pagina' => 100, 'x1' => 40, 'y1' => 50, 'x2' => 300, 'y2' => 100]])->assertUnprocessable()->assertJsonPath('code', 'SIGN_POSITION_INVALID');
        $this->assertNull($c['doc']->fresh()->firma_verificada_at);
        $this->assertSame($c['pdf'], Storage::disk('local')->get($c['doc']->ruta_pdf));
        $this->assertDatabaseCount('document_signature_records', 0);
        $this->assertSame([], Storage::disk('local')->files('firmas-entrada'));
    }

    public function test_certificate_without_identification_can_sign_on_selected_rotated_second_page(): void
    {
        $c = $this->fixture(['--multipage', '--no-identity']);
        $position = ['pagina' => 2, 'x1' => 30, 'y1' => 120, 'x2' => 90, 'y2' => 380];
        $this->postJson('/api/v1/document-signatures/'.$c['doc']->id.'/uploaded-certificate', [...$this->body($c), 'posicion' => $position])->assertOk();
        $record = DocumentSignatureRecord::sole();
        $this->assertSame(2, $record->reporte['stamp_page']);
        $this->assertEquals([30, 120, 90, 380], $record->reporte['stamp_rectangle']);
        $this->assertTrue($record->reporte['cryptographic_valid']);
    }

    public function test_previous_saved_certificates_are_removed_without_deleting_signed_history(): void
    {
        $c = $this->fixture();
        $this->postJson('/api/v1/document-signatures/'.$c['doc']->id.'/uploaded-certificate', $this->body($c))->assertOk();
        $path = 'firmas/'.$c['coordinator']->id.'-'.str_repeat('a', 32).'.p12.enc';
        Storage::disk('local')->put($path, 'certificado cifrado anterior');
        UserSigningCertificate::create(['user_id' => $c['coordinator']->id, 'ruta_archivo' => $path, 'titular' => 'Titular anterior', 'emisor' => 'Emisor anterior', 'serial' => '1', 'huella_sha256' => str_repeat('a', 64), 'valido_desde' => now()->subDay(), 'valido_hasta' => now()->addDay(), 'registrado_at' => now()]);
        $migration = require base_path('database/migrations/2026_10_28_001900_purge_previously_stored_signing_certificates.php');
        $migration->up();
        Storage::disk('local')->assertMissing($path);
        $this->assertDatabaseCount('user_signing_certificates', 0);
        $this->getJson('/api/v1/signature-verifications/'.DocumentSignatureRecord::sole()->verification_id)->assertOk()->assertJsonPath('data.archivo_integro', true);
    }

    public function test_other_roles_and_other_coordinators_cannot_access_or_sign_document(): void
    {
        $c = $this->fixture();
        $this->asUser($c['otherCoordinator']);
        $url = '/api/v1/document-signatures/'.$c['doc']->id.'/uploaded-certificate';
        $this->getJson($url)->assertNotFound();
        $this->get('/api/v1/document-signatures/'.$c['doc']->id.'/signature-source')->assertNotFound();
        $this->postJson($url, $this->body($c))->assertNotFound();
        $this->asUser($c['student']);
        $this->postJson($url, $this->body($c))->assertForbidden();
        $this->assertNull($c['doc']->fresh()->firma_verificada_at);
    }

    public function test_known_ca_is_reported_without_claiming_revocation_was_checked(): void
    {
        $c = $this->fixture();
        Storage::disk('local')->put('trust/root.pem', $c['root']);
        config(['signatures.trust_roots' => Storage::disk('local')->path('trust/root.pem')]);
        $this->postJson('/api/v1/document-signatures/'.$c['doc']->id.'/uploaded-certificate', $this->body($c))->assertOk()->assertJsonPath('data.firma_estado', 'valida')->assertJsonPath('data.revocacion_verificada', false);
        $this->assertTrue(DocumentSignatureRecord::sole()->reporte['trust_validated']);
    }

    public function test_five_incorrect_certificate_passwords_limit_further_attempts(): void
    {
        $c = $this->fixture();
        $url = '/api/v1/document-signatures/'.$c['doc']->id.'/uploaded-certificate';
        for ($i = 0; $i < 5; $i++) {
            $this->postJson($url, [...$this->body($c), 'certificado_password' => 'incorrecta'])->assertUnprocessable();
        }
        $this->travel(61)->seconds();
        $this->postJson($url, $this->body($c))->assertStatus(429);
        $this->assertNull($c['doc']->fresh()->firma_verificada_at);
    }

    public function test_certificate_registration_endpoint_is_no_longer_available(): void
    {
        $c = $this->fixture();
        $this->postJson('/api/v1/signing-certificate', $this->body($c))->assertNotFound();
        $this->assertDatabaseCount('user_signing_certificates', 0);
    }

    private function receivedDemoFixture(): array
    {
        $c = $this->fixture();
        $faculty = Facultad::create(['nombre' => 'Facultad con informe de demostración', 'activa' => true]);
        $c['career']->update(['facultad_id' => $faculty->id]);
        $secretary = User::factory()->create(['password_temporal' => false]);
        $secretary->assignRole('secretaria');
        $secretary->carrerasSecretaria()->attach($c['career']);
        $c['solicitud']->update(['tramite_proceso_id' => TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'homologacion'))->firstOrFail()->id, 'secretaria_id' => $secretary->id, 'circuito_electronico' => true]);
        $workflow = app(DecanatoWorkflowService::class);
        $expediente = $workflow->begin($c['coordinator'], $c['solicitud']);
        config(['signatures.demo_enabled' => true, 'signatures.demo_users' => [$c['coordinator']->id]]);
        app(DemonstrationSignatureService::class)->authorize($c['coordinator'], $c['doc']->id, $c['doc']->sha256, 1);
        $workflow->sendReport($c['coordinator'], $c['solicitud']->id);
        $workflow->receiveReport($secretary, $c['solicitud']->id);
        config(['signatures.demo_enabled' => false]);

        return [...$c, ...compact('expediente', 'secretary')];
    }

    public function test_received_demo_report_exposes_real_signature_actions_and_can_be_replaced_without_losing_history(): void
    {
        $c = $this->receivedDemoFixture();
        $base = '/api/v1/coordinator/solicitudes/'.$c['solicitud']->id.'/academic-documents';
        $this->getJson($base)->assertOk()->assertJsonPath('data.0.puede_preparar_firma_real', true);
        $this->getJson('/api/v1/decanato/solicitudes/'.$c['solicitud']->id)->assertOk()->assertJsonPath('documentos.0.puede_preparar_firma_real', true);
        $url = $base.'/'.$c['doc']->id.'/prepare-real-signature';
        $newId = $this->postJson($url, ['confirmar' => true])->assertCreated()->assertJsonPath('data.version', 2)->json('data.id');
        $next = $c['solicitud']->documentosGenerados()->findOrFail($newId);
        $this->assertNull($next->firma_verificada_at);
        $this->assertNull($next->demostracion_autorizada_at);
        $this->assertNotNull($c['doc']->fresh()->demostracion_autorizada_at);
        $this->assertNotNull($c['doc']->fresh()->remitido_at);
        $this->assertSame($c['pdf'], Storage::disk('local')->get($next->ruta_pdf));
        $this->assertSame($c['pdf'], Storage::disk('local')->get($c['doc']->ruta_pdf));
        $this->assertSame('informe_pendiente_firma', $c['expediente']->fresh()->estado);
        $this->assertNull($c['expediente']->fresh()->informe_recibido_at);
        $this->assertFalse($c['expediente']->fresh()->es_demostracion);
        $this->postJson($url, ['confirmar' => true])->assertStatus(409);
        $this->assertSame(2, $c['solicitud']->documentosGenerados()->count());
        $c['doc'] = $next;
        $this->postJson('/api/v1/document-signatures/'.$next->id.'/uploaded-certificate', [...$this->body($c), 'enviar' => '1'])->assertOk()->assertJsonPath('data.enviado', true);
        $this->assertSame('informe_enviado', $c['expediente']->fresh()->estado);
        $this->assertFalse($c['expediente']->fresh()->es_demostracion);
    }

    public function test_demo_preparation_is_scoped_to_owner_and_does_not_reopen_reports_with_resolutions(): void
    {
        $c = $this->receivedDemoFixture();
        $url = '/api/v1/coordinator/solicitudes/'.$c['solicitud']->id.'/academic-documents/'.$c['doc']->id.'/prepare-real-signature';
        $this->asUser($c['otherCoordinator']);
        $this->postJson($url, ['confirmar' => true])->assertNotFound();
        $this->asUser($c['coordinator']);
        $c['solicitud']->documentosGenerados()->create(['expediente_id' => $c['expediente']->id, 'tipo' => 'resolucion', 'version' => 1, 'autor_id' => $c['secretary']->id, 'ruta_pdf' => $c['doc']->ruta_pdf, 'sha256' => $c['doc']->sha256]);
        $this->postJson($url, ['confirmar' => true])->assertStatus(409);
        $this->assertSame('informe_recibido', $c['expediente']->fresh()->estado);
        $this->assertNotNull($c['doc']->fresh()->demostracion_autorizada_at);
        $this->assertSame(1, $c['solicitud']->documentosGenerados()->where('tipo', 'informe')->count());
    }

    public function test_editing_creates_a_new_unsigned_report_that_can_be_signed_and_preserves_original(): void
    {
        $c = $this->fixture();
        $url = '/api/v1/coordinator/solicitudes/'.$c['solicitud']->id.'/academic-documents/'.$c['doc']->id.'/edit';
        $editor = $this->getJson($url)->assertOk()->assertJsonPath('data.version', 1)->json('data');
        $texts = [...$editor['textos'], 'numero' => 'UEB-EDIT-123', 'antecedentes' => 'Antecedente corregido.', 'analisis' => 'Analisis corregido.', 'conclusiones' => 'CONCLUSION EDITADA 123', 'recomendaciones' => 'Recomendacion corregida.'];
        $newId = $this->postJson($url, ['version' => 1, 'sha256' => $c['doc']->sha256, 'textos' => $texts, 'confirmar' => true])->assertCreated()->assertJsonPath('data.version', 2)->json('data.id');
        $new = $c['solicitud']->documentosGenerados()->findOrFail($newId);
        $this->assertNull($new->firma_verificada_at);
        $this->assertSame($c['pdf'], Storage::disk('local')->get($c['doc']->ruta_pdf));
        $this->assertSame($new->ruta_pdf, $c['solicitud']->resultado->fresh()->ruta_informe_tecnico);
        $bytes = Storage::disk('local')->get($new->ruta_pdf);
        $this->assertStringContainsString('CONCLUSION EDITADA 123', $bytes);
        $this->assertStringContainsString('Antecedente corregido.', $bytes);
        $this->assertSame(hash('sha256', $bytes), $new->sha256);
        $this->postJson($url, ['version' => 1, 'sha256' => $c['doc']->sha256, 'textos' => $texts, 'confirmar' => true])->assertStatus(409);
        $c['doc'] = $new;
        $this->postJson('/api/v1/document-signatures/'.$new->id.'/uploaded-certificate', $this->body($c))->assertOk();
        $this->assertSame(2, $c['solicitud']->documentosGenerados()->count());
    }

    public function test_editing_rejects_other_coordinators_signed_reports_and_stale_hashes(): void
    {
        $c = $this->fixture();
        $url = '/api/v1/coordinator/solicitudes/'.$c['solicitud']->id.'/academic-documents/'.$c['doc']->id.'/edit';
        $data = ['version' => 1, 'sha256' => str_repeat('0', 64), 'textos' => ['conclusiones' => 'Cambio no autorizado'], 'confirmar' => true];
        $this->postJson($url, $data)->assertStatus(409);
        $this->asUser($c['otherCoordinator']);
        $this->getJson($url)->assertNotFound();
        $this->postJson($url, $data)->assertNotFound();
        $this->asUser($c['coordinator']);
        $c['doc']->update(['firma_verificada_at' => now()]);
        $this->getJson($url)->assertStatus(409);
        $this->postJson($url, $data)->assertStatus(409);
        $this->assertSame($c['pdf'], Storage::disk('local')->get($c['doc']->ruta_pdf));
    }

    public function test_send_failure_rolls_back_signature_and_does_not_leave_signed_files(): void
    {
        $c = $this->fixture();
        $faculty = Facultad::create(['nombre' => 'Facultad del circuito de firma', 'activa' => true]);
        $c['career']->update(['facultad_id' => $faculty->id]);
        $secretary = User::factory()->create(['password_temporal' => false]);
        $secretary->assignRole('secretaria');
        $secretary->carrerasSecretaria()->attach($c['career']);
        $c['solicitud']->update(['tramite_proceso_id' => TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'homologacion'))->firstOrFail()->id, 'secretaria_id' => $secretary->id, 'circuito_electronico' => true]);
        $expediente = app(DecanatoWorkflowService::class)->begin($c['coordinator'], $c['solicitud']);
        $secretary->update(['cuenta_activa' => false]);
        $this->postJson('/api/v1/document-signatures/'.$c['doc']->id.'/uploaded-certificate', [...$this->body($c), 'enviar' => '1'])->assertStatus(409);
        $this->assertNull($c['doc']->fresh()->firma_verificada_at);
        $this->assertNull($c['doc']->fresh()->ruta_firmado);
        $this->assertSame('informe_pendiente_firma', $expediente->fresh()->estado);
        $this->assertDatabaseCount('document_signature_records', 0);
        $this->assertSame([], Storage::disk('local')->files('expedientes-firmados'));
        $this->assertSame([], Storage::disk('local')->files('firmas-entrada'));
    }

    public function test_uploaded_certificates_complete_homologation_without_demo_or_manual_templates(): void
    {
        $c = $this->fixture();
        $faculty = Facultad::create(['nombre' => 'Ciencias Administrativas', 'activa' => true]);
        $c['career']->update(['facultad_id' => $faculty->id]);
        $secretary = User::factory()->create(['password_temporal' => false]);
        $secretary->assignRole('secretaria');
        $secretary->carrerasSecretaria()->attach($c['career']);
        $dean = User::factory()->create(['password_temporal' => false]);
        $dean->assignRole('decano');
        $dean->facultadesDecano()->attach($faculty);
        $c['solicitud']->update(['tramite_proceso_id' => TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'homologacion'))->firstOrFail()->id, 'secretaria_id' => $secretary->id, 'circuito_electronico' => true]);
        $workflow = app(DecanatoWorkflowService::class);
        $expediente = $workflow->begin($c['coordinator'], $c['solicitud']);
        $incomplete = $this->body($c);
        unset($incomplete['segunda_posicion']);
        $this->postJson('/api/v1/document-signatures/'.$c['doc']->id.'/uploaded-certificate', [...$incomplete, 'enviar' => '1'])->assertUnprocessable()->assertJsonValidationErrors('segunda_posicion');
        $overlap = $this->body($c);
        $overlap['segunda_posicion'] = $overlap['posicion'];
        $this->postJson('/api/v1/document-signatures/'.$c['doc']->id.'/uploaded-certificate', [...$overlap, 'enviar' => '1'])->assertUnprocessable()->assertJsonPath('code', 'SIGN_POSITION_INVALID');
        $this->assertNull($c['doc']->fresh()->firma_verificada_at);
        $this->postJson('/api/v1/document-signatures/'.$c['doc']->id.'/uploaded-certificate', [...$this->body($c), 'enviar' => '1'])->assertOk()->assertJsonPath('data.enviado', true);
        $this->assertSame('informe_enviado', $expediente->fresh()->estado);
        $signed = $c['doc']->fresh();
        $this->assertSame(2, $signed->firma_evidencia['signature_count']);
        $this->asUser($secretary);
        $received = $this->get('/api/v1/secretary/solicitudes/'.$c['solicitud']->id.'/files/informe')->assertOk()->streamedContent();
        $this->assertSame(Storage::disk('local')->get($signed->ruta_firmado), $received);
        $this->assertNotSame($c['pdf'], $received);
        $this->asUser($c['coordinator']);
        $workflow->receiveReport($secretary, $c['solicitud']->id);
        $resolution = $workflow->generateResolution($secretary, $c['solicitud']->id);
        $workflow->sendResolution($secretary, $c['solicitud']->id);
        $directory = storage_path('framework/cache/dean-certificate-'.Str::uuid());
        try {
            $process = Process::env(config('signatures.process_environment', []))->timeout(30)->run([config('signatures.python'), base_path('tests/Signing/create_fixture.py'), $directory, $dean->cedula]);
            $this->assertTrue($process->successful(), $process->errorOutput());
            $deanP12 = file_get_contents($directory.'/test.p12');
        } finally {
            File::deleteDirectory($directory);
        }
        $this->asUser($dean);
        $this->postJson('/api/v1/document-signatures/'.$resolution->id.'/uploaded-certificate', ['certificado_password' => 'TestPassword!', 'version' => $resolution->version, 'sha256' => $resolution->sha256, 'confirmar' => true, 'certificado' => UploadedFile::fake()->createWithContent('decano.p12', $deanP12), 'posicion' => ['pagina' => 1, 'x1' => 40, 'y1' => 50, 'x2' => 300, 'y2' => 100]])->assertOk();
        $workflow->remitFinal($secretary, $c['solicitud']->id);
        $this->assertNull($c['solicitud']->fresh()->cerrado_at);
        $workflow->receiveFinal($c['coordinator'], $c['solicitud']->id);
        $this->assertSame('terminado', $c['solicitud']->fresh()->ultimoHistorialEstado->estadoSolicitud->nombre);
        $this->assertFalse($expediente->fresh()->es_demostracion);
        $this->assertSame(2, DocumentSignatureRecord::count());
        $this->assertSame(0, $c['solicitud']->documentosGenerados()->whereNotNull('demostracion_autorizada_at')->count());
        $this->asUser($c['student']);
        $this->get('/api/v1/student/solicitudes/'.$c['solicitud']->id.'/resolucion/download')->assertOk();
        $this->get('/api/v1/student/solicitudes/'.$c['solicitud']->id.'/informe/download')->assertOk();
    }
}

````

## backend-homologacion-main/tests/Feature/DocumentSignatureTest.php

SHA-256 del archivo original: `6249430a250879f7e3f0f9feb91ebcc536c8bdd6ee709efbc6cc7afdfbc10f87`

````php
<?php

namespace Tests\Feature;

use App\Models\ExpedienteDocumento;
use App\Models\Facultad;
use App\Models\InstitutionalTemplate;
use App\Models\TramiteProceso;
use App\Models\User;
use App\Notifications\SolicitudActivityNotification;
use App\Services\InstitutionalTemplateService;
use App\Services\PyHankoSignedPdfVerifier;
use App\Services\SignatureTrustService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\CreatesInstitutionalTemplates;
use Tests\Feature\Coordinator\CoordinatorWorkflowTestCase;

class DocumentSignatureTest extends CoordinatorWorkflowTestCase
{
    use CreatesInstitutionalTemplates;

    private function template(array $c, string $type, string $procedure): InstitutionalTemplate
    {
        $t = app(InstitutionalTemplateService::class)->upload($this->docxTemplate($type), ['nombre' => 'Formato de prueba de firma', 'carrera_id' => $c['career']->id, 'tipo' => $type, 'tramite' => $procedure], $c['coordinator']->id);
        $t->update(['validado_at' => now(), 'validado_por' => $c['coordinator']->id]);

        return $t;
    }

    private function signDocument(User $user, int $documentId, bool $spaces = false, bool $lazzate = false): void
    {
        $python = config('signatures.python');
        $this->assertFileExists($python, 'Instale requirements-signing.txt antes de ejecutar esta prueba de integración.');
        $directory = storage_path('framework/cache/signature-test-'.Str::uuid());
        try {
            $result = Process::timeout(30)->run([$python, base_path('tests/Signing/create_fixture.py'), $directory, $user->cedula, ...($spaces ? ['--spaces'] : []), ...($lazzate ? ['--lazzate'] : [])]);
            $this->assertTrue($result->successful(), $result->errorOutput());
            config(['signatures.enabled' => true, 'signatures.trust_roots' => $directory.'/root.pem', 'signatures.crls' => $directory.'/revocations.crl']);
            $this->asUser($user);
            $challenge = $this->postJson('/api/v1/document-signatures/'.$documentId.'/challenge')->assertOk()->assertJsonPath('firmante.email', $user->email)->json('challenge');
            $body = ['challenge' => $challenge, 'current_password' => $spaces ? ' Account2026! ' : 'Account2026!', 'certificado_password' => $spaces ? ' TestPassword! ' : 'TestPassword!', 'confirmar' => true, 'certificado' => UploadedFile::fake()->createWithContent('test.p12', file_get_contents($directory.'/test.p12'))];
            $this->postJson('/api/v1/document-signatures/'.$documentId, [...$body, 'current_password' => 'wrong'])->assertUnprocessable()->assertJsonValidationErrors('current_password');
            $this->postJson('/api/v1/document-signatures/'.$documentId, $body)->assertOk();
            $this->postJson('/api/v1/document-signatures/'.$documentId.'/challenge')->assertStatus(409);
            $doc = ExpedienteDocumento::findOrFail($documentId);
            $this->assertNotNull($doc->firma_verificada_at);
            $this->assertSame($user->id, $doc->firmante_id);
            $this->assertStringContainsString('pyHanko', $doc->firma_evidencia['provider']);
            $this->assertSame($doc->firma_sha256, hash('sha256', Storage::disk('local')->get($doc->ruta_firmado)));
            $this->travel(61)->seconds();
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function test_recognition_is_signed_through_http_and_student_gets_only_verified_file(): void
    {
        $c = $this->scenario('revisado');
        Notification::fake();
        $c['coordinator']->update(['cedula' => 'PASSPORT001', 'tipo_identificacion' => 'pasaporte', 'password' => 'Account2026!']);
        $c['solicitud']->resultado()->create(['coordinador_id' => $c['coordinator']->id, 'conclusion_general' => 'parcial', 'total_creditos_reconocidos' => 4]);
        $template = $this->template($c, 'informe', 'reconocimiento');
        $url = '/api/v1/coordinator/solicitudes/'.$c['solicitud']->id.'/academic-documents';
        $id = $this->postJson($url, ['tipo' => 'informe', 'plantilla_id' => $template->id, 'textos' => ['conclusiones' => 'Conclusión de prueba'], 'confirmar' => true])->assertCreated()->json('data.id');
        $this->asUser($c['student']);
        $this->getJson('/api/v1/student/solicitudes/'.$c['solicitud']->id.'/informe/download')->assertStatus(409);
        $this->signDocument($c['coordinator']->refresh(), $id);
        $this->assertSame('terminado', $c['solicitud']->fresh()->ultimoHistorialEstado->estadoSolicitud->nombre);
        $this->asUser($c['student']);
        $bytes = $this->get('/api/v1/student/solicitudes/'.$c['solicitud']->id.'/informe/download')->assertOk()->streamedContent();
        $this->assertSame(ExpedienteDocumento::findOrFail($id)->firma_sha256, hash('sha256', $bytes));
        $this->asUser($c['coordinator']);
        $this->postJson($url, ['tipo' => 'informe', 'plantilla_id' => $template->id, 'textos' => ['conclusiones' => 'Corrección en una nueva versión'], 'confirmar' => true])->assertCreated()->assertJsonPath('data.version', 2)->assertJsonPath('data.firma_verificada_at', null);
        $this->assertSame(hash('sha256', $bytes), ExpedienteDocumento::findOrFail($id)->firma_sha256);
        $this->asUser($c['student']);
        $this->getJson('/api/v1/student/solicitudes/'.$c['solicitud']->id.'/informe/download')->assertStatus(409);
    }

    public function test_homologation_runs_both_real_signatures_and_final_remission(): void
    {
        $c = $this->scenario('revisado');
        Notification::fake();
        $c['coordinator']->update(['cedula' => 'PASSPORT001', 'tipo_identificacion' => 'pasaporte', 'password' => 'Account2026!']);
        $faculty = Facultad::create(['nombre' => 'Facultad firma integrada', 'activa' => true]);
        $c['career']->update(['facultad_id' => $faculty->id]);
        $secretary = User::factory()->create();
        $secretary->assignRole('secretaria');
        $secretary->carrerasSecretaria()->attach($c['career']);
        $dean = User::factory()->create(['cedula' => 'DEANPASS001', 'tipo_identificacion' => 'pasaporte', 'password' => 'Account2026!']);
        $dean->assignRole('decano');
        $dean->facultadesDecano()->attach($faculty);
        $process = TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'homologacion'))->firstOrFail();
        $s = $c['solicitud'];
        $s->update(['tramite_proceso_id' => $process->id, 'secretaria_id' => $secretary->id, 'circuito_electronico' => true]);
        $s->resultado()->create(['coordinador_id' => $c['coordinator']->id, 'conclusion_general' => 'parcial', 'total_creditos_reconocidos' => 4]);
        $template = $this->template($c, 'informe', 'homologacion');
        $report = $this->postJson('/api/v1/coordinator/solicitudes/'.$s->id.'/academic-documents', ['tipo' => 'informe', 'plantilla_id' => $template->id, 'textos' => ['conclusiones' => 'Conclusión para Consejo'], 'confirmar' => true])->assertCreated()->json('data.id');
        $this->signDocument($c['coordinator']->refresh(), $report);
        $base = '/api/v1/decanato/solicitudes/'.$s->id;
        $this->postJson($base.'/remitir-informe')->assertOk();
        $this->asUser($secretary);
        $this->postJson($base.'/recibir-informe')->assertOk();
        $this->postJson($base.'/consejo', ['resultado' => 'aprobado', 'fecha' => now()->toDateString(), 'referencia' => 'Consejo de prueba 001'])->assertOk();
        $resolutionTemplate = $this->template($c, 'resolucion', 'homologacion');
        $this->postJson($base.'/borrador', ['plantilla_id' => $resolutionTemplate->id, 'numero' => 'RES-TEST-001', 'antecedentes' => 'Antecedentes de prueba', 'fundamentos' => 'Fundamentos de prueba', 'disposiciones' => 'Disposición de prueba'])->assertOk();
        $doc = $s->decanatoExpediente()->firstOrFail()->documentos()->where('tipo', 'resolucion')->firstOrFail();
        $this->postJson($base.'/remitir-decano', ['decano_id' => $dean->id])->assertOk();
        $this->signDocument($dean, $doc->id);
        $this->asUser($secretary);
        $oldHash = $doc->fresh()->firma_sha256;
        $this->postJson($base.'/rectificar', ['motivo' => 'Corregir un apartado antes de remitir'])->assertOk();
        $this->postJson($base.'/borrador', ['plantilla_id' => $resolutionTemplate->id, 'numero' => 'RES-TEST-001', 'antecedentes' => 'Antecedentes corregidos', 'fundamentos' => 'Fundamentos de prueba', 'disposiciones' => 'Disposición de prueba'])->assertOk();
        $new = $s->decanatoExpediente()->firstOrFail()->documentos()->where('tipo', 'resolucion')->orderByDesc('version')->firstOrFail();
        $this->assertSame(2, $new->version);
        $this->assertNull($new->firma_verificada_at);
        $this->assertSame($oldHash, $doc->fresh()->firma_sha256);
        $this->postJson($base.'/remitir-final')->assertStatus(409);
        $this->postJson($base.'/remitir-decano', ['decano_id' => $dean->id])->assertOk();
        $this->signDocument($dean, $new->id);
        $this->asUser($secretary);
        $this->postJson($base.'/remitir-final')->assertOk();
        $this->asUser($c['coordinator']);
        $this->postJson($base.'/recibir-final')->assertOk();
        $this->asUser($c['student']);
        $this->get('/api/v1/student/solicitudes/'.$s->id.'/resolucion/download')->assertOk();
        Notification::assertSentTo($c['student'], SolicitudActivityNotification::class, fn ($notification) => $notification->event === 'resultado_oficial');
    }

    public function test_foreign_document_and_wrong_role_cannot_obtain_signing_challenge(): void
    {
        $c = $this->scenario('revisado');
        $doc = $c['otherSolicitud']->documentosGenerados()->create(['tipo' => 'informe', 'version' => 1, 'autor_id' => $c['otherCoordinator']->id]);
        $this->postJson('/api/v1/document-signatures/'.$doc->id.'/challenge')->assertNotFound();
        $this->getJson('/api/v1/document-signatures/'.$doc->id.'/test')->assertNotFound();
        $this->postJson('/api/v1/document-signatures/'.$doc->id.'/test')->assertNotFound();
        $this->asUser($c['student']);
        $this->postJson('/api/v1/document-signatures/'.$doc->id.'/challenge')->assertForbidden();
    }

    public function test_signing_preserves_spaces_in_both_passwords_and_accepts_the_login_password(): void
    {
        $c = $this->scenario('revisado');
        Notification::fake();
        $user = $c['coordinator'];
        $user->update(['cedula' => 'PASSPORT001', 'tipo_identificacion' => 'pasaporte', 'password' => ' Account2026! ']);
        $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => ' Account2026! '])->assertOk();
        $c['solicitud']->resultado()->create(['coordinador_id' => $user->id, 'conclusion_general' => 'parcial', 'total_creditos_reconocidos' => 4]);
        $template = $this->template($c, 'informe', 'reconocimiento');
        $id = $this->postJson('/api/v1/coordinator/solicitudes/'.$c['solicitud']->id.'/academic-documents', ['tipo' => 'informe', 'plantilla_id' => $template->id, 'textos' => ['conclusiones' => 'Prueba de contraseñas con espacios'], 'confirmar' => true])->assertCreated()->json('data.id');
        $this->signDocument($user->refresh(), $id, true);
        $this->assertNotNull(ExpedienteDocumento::findOrFail($id)->firma_verificada_at);
    }

    public function test_lazzate_holder_fields_are_accepted_through_http_with_a_valid_trust_chain(): void
    {
        $c = $this->scenario('revisado');
        Notification::fake();
        $user = $c['coordinator'];
        $user->update(['cedula' => 'PASSPORT001', 'tipo_identificacion' => 'pasaporte', 'password' => 'Account2026!']);
        $c['solicitud']->resultado()->create(['coordinador_id' => $user->id, 'conclusion_general' => 'parcial', 'total_creditos_reconocidos' => 4]);
        $template = $this->template($c, 'informe', 'reconocimiento');
        $id = $this->postJson('/api/v1/coordinator/solicitudes/'.$c['solicitud']->id.'/academic-documents', ['tipo' => 'informe', 'plantilla_id' => $template->id, 'textos' => ['conclusiones' => 'Prueba de identidad en campos Lazzate'], 'confirmar' => true])->assertCreated()->json('data.id');
        $this->signDocument($user->refresh(), $id, lazzate: true);
        $this->assertNotNull(ExpedienteDocumento::findOrFail($id)->firma_verificada_at);
    }

    public function test_worker_failure_returns_a_specific_safe_diagnostic_and_keeps_document_unsigned(): void
    {
        $c = $this->scenario('revisado');
        Notification::fake();
        $c['coordinator']->update(['password' => 'Account2026!']);
        $c['solicitud']->resultado()->create(['coordinador_id' => $c['coordinator']->id, 'conclusion_general' => 'parcial', 'total_creditos_reconocidos' => 4]);
        $template = $this->template($c, 'informe', 'reconocimiento');
        $id = $this->postJson('/api/v1/coordinator/solicitudes/'.$c['solicitud']->id.'/academic-documents', ['tipo' => 'informe', 'plantilla_id' => $template->id, 'textos' => ['conclusiones' => 'Prueba de diagnóstico'], 'confirmar' => true])->assertCreated()->json('data.id');
        Storage::disk('local')->put('diagnostic-root.pem', 'test-only');
        Storage::disk('local')->put('diagnostic.crl', 'test-only');
        config(['signatures.enabled' => true, 'signatures.trust_roots' => Storage::disk('local')->path('diagnostic-root.pem'), 'signatures.crls' => Storage::disk('local')->path('diagnostic.crl')]);
        $challenge = $this->postJson('/api/v1/document-signatures/'.$id.'/challenge')->assertOk()->json('challenge');
        Process::fake([Process::result(output: json_encode(['ok' => false, 'error_code' => 'SIGN_CHAIN_UNTRUSTED', 'exception_type' => 'PathBuildingError', 'stage' => 'chain', 'error' => 'SECRET-DO-NOT-LOG']), exitCode: 1)]);
        $response = $this->postJson('/api/v1/document-signatures/'.$id, ['challenge' => $challenge, 'current_password' => 'Account2026!', 'certificado_password' => 'SECRET-DO-NOT-LOG', 'certificado' => UploadedFile::fake()->createWithContent('test.p12', 'test-only'), 'confirmar' => true])->assertUnprocessable()->assertJsonPath('code', 'SIGN_CHAIN_UNTRUSTED');
        $this->assertStringNotContainsString('SECRET-DO-NOT-LOG', $response->getContent());
        $this->assertNull(ExpedienteDocumento::findOrFail($id)->firma_verificada_at);
    }

    public function test_wrong_certificate_holder_returns_a_masked_comparison_and_leaves_the_report_unsigned(): void
    {
        $c = $this->scenario('revisado');
        Notification::fake();
        $user = $c['coordinator'];
        $user->update(['cedula' => 'PASSPORT001', 'tipo_identificacion' => 'pasaporte', 'password' => 'Account2026!']);
        $c['solicitud']->resultado()->create(['coordinador_id' => $user->id, 'conclusion_general' => 'parcial', 'total_creditos_reconocidos' => 4]);
        $template = $this->template($c, 'informe', 'reconocimiento');
        $id = $this->postJson('/api/v1/coordinator/solicitudes/'.$c['solicitud']->id.'/academic-documents', ['tipo' => 'informe', 'plantilla_id' => $template->id, 'textos' => ['conclusiones' => 'Prueba de comparación de titular'], 'confirmar' => true])->assertCreated()->json('data.id');
        $directory = storage_path('framework/cache/signature-test-'.Str::uuid());
        try {
            $fixture = Process::timeout(30)->run([config('signatures.python'), base_path('tests/Signing/create_fixture.py'), $directory, 'TESTCERTOTHER']);
            $this->assertTrue($fixture->successful(), $fixture->errorOutput());
            config(['signatures.enabled' => true, 'signatures.trust_roots' => $directory.'/root.pem', 'signatures.crls' => $directory.'/revocations.crl']);
            $challenge = $this->postJson('/api/v1/document-signatures/'.$id.'/challenge')->assertOk()->json('challenge');
            $response = $this->postJson('/api/v1/document-signatures/'.$id, ['challenge' => $challenge, 'current_password' => 'Account2026!', 'certificado_password' => 'TestPassword!', 'certificado' => UploadedFile::fake()->createWithContent('test.p12', file_get_contents($directory.'/test.p12')), 'confirmar' => true])->assertUnprocessable()->assertJsonPath('code', 'SIGN_IDENTITY_MISMATCH');
            $this->assertStringContainsString('Cuenta: ****T001.', $response->json('message'));
            $this->assertStringContainsString('Identificador leído del archivo: ****THER', $response->json('message'));
            foreach (['PASSPORT001', 'TESTCERTOTHER', 'TestPassword!'] as $secret) {
                $this->assertStringNotContainsString($secret, $response->getContent());
            }
            $this->assertNull(ExpedienteDocumento::findOrFail($id)->firma_verificada_at);
            $this->assertNull(ExpedienteDocumento::findOrFail($id)->ruta_firmado);
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function test_signing_and_trust_workers_work_without_an_inherited_windows_system_root(): void
    {
        $directory = storage_path('framework/cache/signature-test-'.Str::uuid());
        $environment = $_ENV;
        $server = $_SERVER;
        $systemRoot = getenv('SystemRoot');
        try {
            $fixture = Process::timeout(30)->run([config('signatures.python'), base_path('tests/Signing/create_fixture.py'), $directory]);
            $this->assertTrue($fixture->successful(), $fixture->errorOutput());
            config(['signatures.enabled' => true, 'signatures.trust_roots' => $directory.'/root.pem', 'signatures.crls' => $directory.'/revocations.crl']);
            $_ENV = array_filter($_ENV, fn ($key) => strcasecmp($key, 'SystemRoot') !== 0, ARRAY_FILTER_USE_KEY);
            $_SERVER = array_filter($_SERVER, fn ($key) => strcasecmp($key, 'SystemRoot') !== 0, ARRAY_FILTER_USE_KEY);
            putenv('SystemRoot');

            $trust = app(SignatureTrustService::class)->worker(['action' => 'inspect_trust', 'roots' => $directory.'/root.pem', 'crls' => $directory.'/revocations.crl']);
            $this->assertSame('CN=UEB TEST ROOT ONLY', $trust['certificates'][0]['subject']);
            $verifier = app(PyHankoSignedPdfVerifier::class);
            $evidence = $verifier->execute(['action' => 'sign', 'original' => $directory.'/original.pdf', 'output' => $directory.'/signed.pdf', 'identity' => 'PASSPORT001', 'certificate' => base64_encode(file_get_contents($directory.'/test.p12')), 'password' => 'TestPassword!']);
            $this->assertSame(hash_file('sha256', $directory.'/signed.pdf'), $evidence['verified_hash']);
            $verification = $verifier->execute(['action' => 'verify', 'original' => $directory.'/original.pdf', 'signed' => $directory.'/signed.pdf', 'identity' => 'PASSPORT001']);
            $this->assertSame($evidence['verified_hash'], $verification['verified_hash']);
        } finally {
            $_ENV = $environment;
            $_SERVER = $server;
            putenv($systemRoot === false ? 'SystemRoot' : 'SystemRoot='.$systemRoot);
            File::deleteDirectory($directory);
        }
    }
}

````

## backend-homologacion-main/tests/Feature/FirmaEcTest.php

SHA-256 del archivo original: `4ad2cf814deadcdc33f39b7eccd3be9f053de0a3ed236961648638d8705ad908`

````php
<?php

namespace Tests\Feature;

use App\Models\Facultad;
use App\Models\FirmaEcRequest;
use App\Models\InstitutionalTemplate;
use App\Models\TramiteProceso;
use App\Models\User;
use App\Services\FirmaEcConfiguration;
use App\Services\PyHankoSignedPdfVerifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Feature\Coordinator\CoordinatorWorkflowTestCase;

class FirmaEcTest extends CoordinatorWorkflowTestCase
{
    private function prepared(): array
    {
        $c = $this->scenario('revisado');
        Notification::fake();
        Http::preventStrayRequests();
        $c['coordinator']->update(['cedula' => 'PASSPORT001', 'password' => 'Account2026!', 'password_temporal' => false]);
        $c['solicitud']->update(['tramite_proceso_id' => TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'reconocimiento'))->firstOrFail()->id]);
        $template = InstitutionalTemplate::create(['nombre' => 'Formato validado', 'tipo' => 'informe', 'tramite' => 'reconocimiento', 'carrera_id' => $c['career']->id, 'version' => 1, 'ruta' => 'formato.docx', 'variables' => [], 'sha256' => str_repeat('a', 64), 'validado_at' => now(), 'validado_por' => $c['coordinator']->id, 'creado_por' => $c['coordinator']->id]);
        Storage::disk('local')->put('report.pdf', '%PDF-original-pendiente-de-firma');
        $doc = $c['solicitud']->documentosGenerados()->create(['tipo' => 'informe', 'version' => 1, 'autor_id' => $c['coordinator']->id, 'plantilla_id' => $template->id, 'contenido' => ['plantilla_provisional' => false], 'ruta_pdf' => 'report.pdf', 'sha256' => hash('sha256', '%PDF-original-pendiente-de-firma')]);
        config(['app.url' => 'https://homologacion.example.test', 'signatures.firmaec' => ['enabled' => true, 'mode' => 'descentralizada', 'environment' => 'pruebas', 'service_url' => 'https://firmaec.example.test/servicio', 'api_url' => 'https://firmaec.example.test/api', 'system' => 'homologacion_ueb', 'api_key' => 'outbound-secret-for-ueba-test', 'callback_key' => 'callback-secret-for-ueba-test']]);

        return [...$c, 'doc' => $doc, 'url' => '/api/v1/document-signatures/'.$doc->id.'/firmaec'];
    }

    private function start(array $c): FirmaEcRequest
    {
        $claims = ['sistema' => 'homologacion_ueb', 'cedula' => 'PASSPORT001', 'exp' => now()->addMinutes(5)->timestamp, 'ids' => '1'];
        $payload = rtrim(strtr(base64_encode(json_encode($claims)), '+/', '-_'), '=');
        Http::fake(['https://firmaec.example.test/servicio/documentos' => Http::response('eyJhbGciOiJIUzUxMiJ9.'.$payload.'.test-signature', 201, ['Content-Type' => 'text/plain'])]);
        $response = $this->postJson($c['url'], ['current_password' => 'Account2026!', 'confirmar' => true])->assertCreated()->assertJsonPath('data.documento', $c['doc']->id);

        return FirmaEcRequest::findOrFail($response->json('data.id'));
    }

    private function receipt(FirmaEcRequest $attempt, string $bytes): array
    {
        return ['cedula' => 'PASSPORT001', 'nombreDocumento' => $attempt->remote_name, 'archivo' => base64_encode($bytes), 'firmasValidas' => true, 'integridadDocumento' => true, 'error' => 'null', 'certificado' => [['cedula' => 'PASSPORT001', 'serial' => '2', 'certificadoVigente' => true, 'integridadFirma' => true, 'certificadoDigitalValido' => true, 'fechaRevocado' => '']]];
    }

    private function postReceipt(array $receipt): TestResponse
    {
        return $this->postJson('/api/v1/firmaec/grabar_archivos_firmados', $receipt, ['X-API-KEY' => 'callback-secret-for-ueba-test']);
    }

    public function test_prepares_exact_version_and_protocol_without_exposing_api_credentials(): void
    {
        $c = $this->prepared();
        $attempt = $this->start($c);
        parse_str(parse_url($attempt->launch_url, PHP_URL_QUERY), $parameters);
        $this->assertSame('https://firmaec.example.test/api', $parameters['url']);
        $this->assertSame('true', $parameters['pre']);
        $this->assertStringStartsWith('firmaec://homologacion_ueb/firmar?', $attempt->launch_url);
        $this->assertStringNotContainsString('outbound-secret', $attempt->launch_url);
        Http::assertSent(fn ($request) => $request->hasHeader('X-API-KEY', 'outbound-secret-for-ueba-test') && $request['cedula'] === 'PASSPORT001' && $request['documentos'][0]['nombre'] === $attempt->remote_name && base64_decode($request['documentos'][0]['documento']) === '%PDF-original-pendiente-de-firma');
        $this->getJson($c['url'])->assertOk()->assertJsonPath('data.attempt.status', 'pending');
        $this->assertStringNotContainsString('firmaec://', DB::table('firma_ec_requests')->where('id', $attempt->id)->value('launch_url'));
        $this->assertNull($c['doc']->fresh()->firma_verificada_at);
    }

    public function test_requires_role_scope_password_and_confirmation_before_sending(): void
    {
        $c = $this->prepared();
        $this->postJson($c['url'], ['current_password' => 'wrong', 'confirmar' => true])->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->postJson($c['url'], ['current_password' => 'Account2026!'])->assertUnprocessable()->assertJsonValidationErrors('confirmar');
        $this->asUser($c['otherCoordinator']);
        $this->postJson($c['url'], ['current_password' => 'password', 'confirmar' => true])->assertNotFound();
        $this->asUser($c['student']);
        $this->getJson($c['url'])->assertForbidden();
        $this->postJson($c['url'], ['current_password' => 'password', 'confirmar' => true])->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_disabled_service_and_rejected_remote_credentials_do_not_create_attempts(): void
    {
        $c = $this->prepared();
        config(['signatures.firmaec.enabled' => false]);
        $this->postJson($c['url'], ['current_password' => 'Account2026!', 'confirmar' => true])->assertStatus(503);
        Http::assertNothingSent();
        config(['signatures.firmaec.enabled' => true]);
        Http::fake(['https://firmaec.example.test/servicio/documentos' => Http::response('sensitive remote response', 403)]);
        $response = $this->postJson($c['url'], ['current_password' => 'Account2026!', 'confirmar' => true])->assertStatus(502)->assertJsonPath('code', 'FIRMAEC_ACCESS_DENIED');
        $this->assertStringNotContainsString('sensitive remote response', $response->getContent());
        $this->assertDatabaseCount('firma_ec_requests', 0);
        Http::assertSentCount(1);
    }

    public function test_callback_rejects_forged_authentication_without_changing_attempt(): void
    {
        $c = $this->prepared();
        $attempt = $this->start($c);
        $this->postJson('/api/v1/firmaec/grabar_archivos_firmados', $this->receipt($attempt, '%PDF-forged'), ['X-API-KEY' => 'wrong'])->assertUnauthorized();
        $this->assertSame('pending', $attempt->fresh()->status);
        $this->assertNull($c['doc']->fresh()->firma_verificada_at);
        Http::assertSentCount(1);
    }

    public function test_restarting_invalidates_the_previous_attempt_and_returns_the_new_pending_one(): void
    {
        $c = $this->prepared();
        $this->freezeTime();
        $old = $this->start($c);
        $new = $this->start($c);
        $this->assertSame('cancelled', $old->fresh()->status);
        $this->getJson($c['url'])->assertOk()->assertJsonPath('data.attempt.id', $new->id)->assertJsonPath('data.attempt.status', 'pending');
        $this->postReceipt($this->receipt($old, '%PDF-old-attempt'))->assertConflict();
        $this->assertSame('pending', $new->fresh()->status);
        $this->assertNull($c['doc']->fresh()->firma_verificada_at);
        Http::assertSentCount(1);
    }

    public function test_changing_the_service_configuration_invalidates_pending_return(): void
    {
        $c = $this->prepared();
        $attempt = $this->start($c);
        config(['signatures.firmaec.api_url' => 'https://changed.example.test/api']);
        $this->postReceipt($this->receipt($attempt, '%PDF-old-configuration'))->assertConflict();
        $this->assertNull($c['doc']->fresh()->firma_verificada_at);
        $this->assertSame('failed', $attempt->fresh()->status);
        Http::assertSentCount(1);
    }

    public function test_cancelled_and_expired_attempts_never_advance_workflow(): void
    {
        $c = $this->prepared();
        $attempt = $this->start($c);
        $this->deleteJson($c['url'].'/'.$attempt->id)->assertOk();
        $this->postReceipt($this->receipt($attempt, '%PDF-cancelled'))->assertConflict();
        $this->assertSame('cancelled', $attempt->fresh()->status);
        $this->travel(61)->seconds();
        $attempt = $this->start($c);
        $this->travel(301)->seconds();
        $this->getJson($c['url'])->assertOk()->assertJsonPath('data.attempt.status', 'expired')->assertJsonPath('data.attempt.launch_url', null);
        $this->postReceipt($this->receipt($attempt, '%PDF-expired'))->assertConflict();
        $this->assertNull($c['doc']->fresh()->firma_verificada_at);
        $this->assertDatabaseCount('firma_ec_requests', 2);
        Http::assertSentCount(1);
    }

    #[TestWith(['version'])]
    #[TestWith(['identity'])]
    #[TestWith(['assignment'])]
    public function test_changed_version_identity_or_assignment_invalidates_return(string $change): void
    {
        $c = $this->prepared();
        $attempt = $this->start($c);
        if ($change === 'version') {
            $c['doc']->replicate()->fill(['version' => 2])->save();
        } elseif ($change === 'identity') {
            $c['coordinator']->update(['cedula' => 'OTHERPERSON']);
        } else {
            $c['solicitud']->update(['coordinador_id' => $c['otherCoordinator']->id]);
        }
        $response = $this->postReceipt($this->receipt($attempt, '%PDF-replaced'));
        $this->assertContains($response->status(), [404, 409]);
        $this->assertNull($c['doc']->fresh()->firma_verificada_at);
        $this->assertSame('failed', $attempt->fresh()->status);
        Http::assertSentCount(1);
    }

    #[TestWith(['success'])]
    #[TestWith(['wrong_serial'])]
    #[TestWith(['invalid_certificate'])]
    #[TestWith(['dean'])]
    public function test_real_cryptography_and_authenticated_receipt_complete_recognition_once(string $case): void
    {
        $c = $this->prepared();
        if ($case === 'dean') {
            $faculty = Facultad::create(['nombre' => 'Facultad de prueba FirmaEC', 'activa' => true]);
            $c['career']->update(['facultad_id' => $faculty->id]);
            $c['coordinator']->update(['cedula' => 'OTHERPERSON']);
            $dean = User::factory()->create(['cedula' => 'PASSPORT001', 'password' => 'Account2026!', 'password_temporal' => false]);
            $dean->assignRole('decano');
            $dean->facultadesDecano()->attach($faculty);
            $secretary = User::factory()->create();
            $secretary->assignRole('secretaria');
            $c['solicitud']->update(['tramite_proceso_id' => TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', 'homologacion'))->firstOrFail()->id, 'secretaria_id' => $secretary->id, 'circuito_electronico' => true]);
            $expediente = $c['solicitud']->decanatoExpediente()->create(['facultad_id' => $faculty->id, 'secretaria_id' => $secretary->id, 'decano_id' => $dean->id, 'estado' => 'resolucion_enviada']);
            $c['doc']->plantilla->update(['tipo' => 'resolucion', 'tramite' => 'homologacion']);
            $c['doc']->update(['tipo' => 'resolucion', 'expediente_id' => $expediente->id]);
            $c['coordinator'] = $dean;
            $this->asUser($dean);
        }
        $directory = storage_path('framework/cache/firmaec-test-'.Str::uuid());
        try {
            $result = Process::timeout(30)->run([config('signatures.python'), base_path('tests/Signing/create_fixture.py'), $directory, 'PASSPORT001', '--lazzate']);
            $this->assertTrue($result->successful(), $result->errorOutput());
            Storage::disk('local')->put('report.pdf', file_get_contents($directory.'/original.pdf'));
            $c['doc']->update(['sha256' => hash_file('sha256', $directory.'/original.pdf')]);
            config(['signatures.enabled' => true, 'signatures.trust_roots' => $directory.'/root.pem', 'signatures.crls' => $directory.'/revocations.crl']);
            app(PyHankoSignedPdfVerifier::class)->execute(['action' => 'sign', 'original' => $directory.'/original.pdf', 'output' => $directory.'/signed.pdf', 'identity' => 'PASSPORT001', 'certificate' => base64_encode(file_get_contents($directory.'/test.p12')), 'password' => 'TestPassword!']);
            config(['signatures.enabled' => false, 'signatures.trust_roots' => '', 'signatures.crls' => '']);
            $attempt = $this->start($c);
            $receipt = $this->receipt($attempt, file_get_contents($directory.'/signed.pdf'));
            if (! in_array($case, ['success', 'dean'], true)) {
                if ($case === 'wrong_serial') {
                    $receipt['certificado'][0]['serial'] = '3';
                } else {
                    $receipt['certificado'][0]['certificadoVigente'] = false;
                }
                $this->postReceipt($receipt)->assertUnprocessable();
                $this->assertNull($c['doc']->fresh()->firma_verificada_at);
                $this->assertSame('failed', $attempt->fresh()->status);
                $this->assertSame([], Storage::disk('local')->files('firmas-entrada'));
                Http::assertSentCount(1);

                return;
            }
            $this->postReceipt($receipt)->assertOk()->assertContent('OK');
            $doc = $c['doc']->fresh();
            $this->assertNotNull($doc->firma_verificada_at);
            $this->assertSame($c['coordinator']->id, $doc->firmante_id);
            $this->assertSame('FirmaEC-institutional-service+pyHanko', $doc->firma_evidencia['provider']);
            $this->assertTrue($doc->firma_evidencia['trust_validated']);
            if ($case === 'dean') {
                $this->assertSame('resolucion_firmada', $c['solicitud']->decanatoExpediente()->firstOrFail()->estado);
            } else {
                $this->assertSame('terminado', $c['solicitud']->fresh()->ultimoHistorialEstado->estadoSolicitud->nombre);
            }
            $this->assertSame(hash_file('sha256', $directory.'/signed.pdf'), $doc->firma_sha256);
            $this->postReceipt($receipt)->assertOk()->assertContent('OK');
            $this->assertSame(1, DB::table('movimientos_expediente')->where('solicitud_id', $c['solicitud']->id)->count());
            $this->assertSame('completed', $attempt->fresh()->status);
            $this->getJson($c['url'])->assertOk()->assertJsonPath('data.attempt.launch_url', null);
            if ($case === 'success') {
                $this->asUser($c['student']);
                $bytes = $this->get('/api/v1/student/solicitudes/'.$c['solicitud']->id.'/informe/download')->assertOk()->streamedContent();
                $this->assertSame($doc->firma_sha256, hash('sha256', $bytes));
            }
            Http::assertSentCount(1);
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function test_unsigned_pdf_is_rejected_even_when_callback_claims_success(): void
    {
        $c = $this->prepared();
        $attempt = $this->start($c);
        $this->postReceipt($this->receipt($attempt, '%PDF-forged'))->assertUnprocessable();
        $this->assertNull($c['doc']->fresh()->firma_verificada_at);
        $this->assertSame('failed', $attempt->fresh()->status);
        $this->assertSame('SIGN_PDF_INTEGRITY', $attempt->fresh()->error_code);
        $this->assertSame([], Storage::disk('local')->files('firmas-entrada'));
        Http::assertSentCount(1);
    }

    public function test_admin_settings_are_encrypted_and_blank_keys_preserve_existing_credentials(): void
    {
        $this->prepared();
        $admin = User::factory()->create(['password' => 'AdminAccount2026!']);
        $admin->assignRole('administrador');
        $this->getJson('/api/v1/admin/firmaec-configuration')->assertForbidden();
        $this->asUser($admin);
        $settings = [...config('signatures.firmaec'), 'confirmar' => true, 'current_password' => 'AdminAccount2026!', 'api_key' => 'saved-outbound-key-never-exposed', 'callback_key' => 'saved-callback-key-never-exposed'];
        $response = $this->postJson('/api/v1/admin/firmaec-configuration', $settings)->assertOk()->assertJsonPath('data.available', true);
        $this->assertStringNotContainsString('saved-outbound-key', $response->getContent());
        $this->assertStringNotContainsString('saved-callback-key', Storage::disk('local')->get('signatures/firmaec/configuration.enc'));
        $this->postJson('/api/v1/admin/firmaec-configuration', [...$settings, 'api_key' => null, 'callback_key' => null])->assertOk();
        $this->assertSame('saved-outbound-key-never-exposed', app(FirmaEcConfiguration::class)->read()['api_key']);
        $this->assertSame('saved-callback-key-never-exposed', app(FirmaEcConfiguration::class)->read()['callback_key']);
        $this->getJson('/api/v1/admin/firmaec-configuration')->assertOk()->assertJsonPath('data.api_key_configured', true);
        Http::assertNothingSent();
    }

    public function test_unsafe_settings_and_missing_public_callback_cannot_enable_signing(): void
    {
        $this->prepared();
        $admin = User::factory()->create(['password' => 'AdminAccount2026!']);
        $admin->assignRole('administrador');
        $this->asUser($admin);
        $settings = [...config('signatures.firmaec'), 'confirmar' => true, 'current_password' => 'AdminAccount2026!'];
        $this->postJson('/api/v1/admin/firmaec-configuration', [...$settings, 'service_url' => 'http://insecure.example.test/servicio'])->assertUnprocessable()->assertJsonValidationErrors('service_url');
        $this->postJson('/api/v1/admin/firmaec-configuration', [...$settings, 'callback_key' => $settings['api_key']])->assertUnprocessable()->assertJsonValidationErrors('callback_key');
        config(['app.url' => 'http://127.0.0.1:8000']);
        $this->getJson('/api/v1/admin/firmaec-configuration')->assertOk()->assertJsonPath('data.available', false)->assertJsonPath('data.callback_https', false);
        Http::assertNothingSent();
    }
}

````

## backend-homologacion-main/tests/Feature/SignatureConfigurationTest.php

SHA-256 del archivo original: `dc0fd78dbb3d0420401f5dcf20dd12c5b69ca1f2ba8205ca01160b2e9d88d8d4`

````php
<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\SignatureTrustService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SignatureConfigurationTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function admin(): User
    {
        Storage::fake('local');
        config(['signatures.enabled' => true, 'signatures.trust_roots' => '', 'signatures.crls' => '']);
        $this->seed(RoleSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('administrador');
        $this->withToken($admin->createToken('test')->plainTextToken);

        return $admin;
    }

    private function files(): array
    {
        Storage::disk('local')->makeDirectory('fixture');
        $directory = Storage::disk('local')->path('fixture');
        $result = Process::timeout(30)->run([config('signatures.python'), base_path('tests/Signing/create_fixture.py'), $directory]);
        $this->assertTrue($result->successful(), $result->errorOutput());

        return ['autoridades' => UploadedFile::fake()->createWithContent('root.pem', file_get_contents($directory.'/root.pem')), 'revocaciones' => UploadedFile::fake()->createWithContent('revocations.crl', file_get_contents($directory.'/revocations.crl'))];
    }

    public function test_admin_can_install_a_validated_public_trust_bundle_without_saving_passwords(): void
    {
        $admin = $this->admin();
        $this->getJson('/api/v1/admin/signature-configuration')->assertOk()->assertJsonPath('data.available', false);
        $this->postJson('/api/v1/admin/signature-configuration', [...$this->files(), 'current_password' => 'password', 'confirmar' => true, 'referencia' => 'Cadena publica de prueba'])
            ->assertOk()->assertJsonPath('data.available', true)->assertJsonPath('data.configuration.updated_by', $admin->id)->assertJsonMissingPath('data.current_password');
        $manifest = Storage::disk('local')->get('signatures/trust/active.json');
        $this->assertStringNotContainsString('current_password', $manifest);
        $this->assertStringNotContainsString('PRIVATE KEY', $manifest);
        $this->assertNotNull(app(SignatureTrustService::class)->paths());
        Process::fake();
        $this->travelTo(now()->addDays(6)->addHours(23)->addMinutes(30));
        app(SignatureTrustService::class)->ensureCurrent();
        Process::assertNothingRan();
        $this->assertSame($manifest, Storage::disk('local')->get('signatures/trust/active.json'));
        $this->travelBack();
    }

    public function test_failed_configuration_preserves_the_previous_working_version(): void
    {
        $this->admin();
        $this->postJson('/api/v1/admin/signature-configuration', [...$this->files(), 'current_password' => 'password', 'confirmar' => true])->assertOk();
        $before = Storage::disk('local')->get('signatures/trust/active.json');
        $this->postJson('/api/v1/admin/signature-configuration', ['autoridades' => UploadedFile::fake()->createWithContent('bad.pem', 'not a CA'), 'revocaciones' => UploadedFile::fake()->createWithContent('bad.crl', 'not a CRL'), 'current_password' => 'password', 'confirmar' => true])->assertUnprocessable();
        $this->assertSame($before, Storage::disk('local')->get('signatures/trust/active.json'));
        $this->getJson('/api/v1/admin/signature-configuration')->assertOk()->assertJsonPath('data.available', true);
    }

    public function test_missing_intermediate_revocation_returns_an_actionable_error_and_preserves_trust(): void
    {
        $this->admin();
        $files = $this->files();
        $this->postJson('/api/v1/admin/signature-configuration', [...$files, 'current_password' => 'password', 'confirmar' => true])->assertOk();
        $before = Storage::disk('local')->get('signatures/trust/active.json');
        Process::fake([Process::result(output: json_encode(['ok' => false, 'error_code' => 'TRUST_INTERMEDIATE_REVOCATION_MISSING']), exitCode: 1)]);
        $response = $this->postJson('/api/v1/admin/signature-configuration', [...$files, 'current_password' => 'password', 'confirmar' => true])->assertUnprocessable()->assertJsonPath('code', 'TRUST_INTERMEDIATE_REVOCATION_MISSING');
        $this->assertStringContainsString('CRL o ARL vigente emitida por la CA raíz', $response->json('message'));
        $this->assertSame($before, Storage::disk('local')->get('signatures/trust/active.json'));
        $this->getJson('/api/v1/admin/signature-configuration')->assertOk()->assertJsonPath('data.available', true);
        Process::assertRanTimes([config('signatures.python'), resource_path('signing/pdf_signing.py')], 1);
    }

    public function test_configuration_requires_admin_role_and_account_reauthentication(): void
    {
        $admin = $this->admin();
        $this->postJson('/api/v1/admin/signature-configuration', ['current_password' => 'wrong', 'confirmar' => true])->assertUnprocessable();
        $this->assertNull(app(SignatureTrustService::class)->manifest());
        $admin->syncRoles(['coordinador']);
        $this->getJson('/api/v1/admin/signature-configuration')->assertForbidden();
        $this->postJson('/api/v1/admin/signature-configuration', ['current_password' => 'password', 'confirmar' => true])->assertForbidden();
    }

    public function test_changed_trust_files_and_expired_metadata_disable_signing(): void
    {
        $this->admin();
        $this->postJson('/api/v1/admin/signature-configuration', [...$this->files(), 'current_password' => 'password', 'confirmar' => true])->assertOk();
        $manifest = app(SignatureTrustService::class)->manifest();
        $this->travel(8)->days();
        $this->getJson('/api/v1/admin/signature-configuration')->assertOk()->assertJsonPath('data.available', false);
        $this->travelBack();
        Storage::disk('local')->put('signatures/trust/'.$manifest['version'].'/roots.pem', 'modified');
        $this->getJson('/api/v1/admin/signature-configuration')->assertOk()->assertJsonPath('data.available', false);
    }
}

````

## backend-homologacion-main/tests/Feature/DemonstrationSignatureTest.php

SHA-256 del archivo original: `5c100314b19cd2055690781e8141f73da3dd58b2fd5f05256c516b99b0ce74f4`

````php
<?php

namespace Tests\Feature;

use App\Models\ExpedienteDocumento;
use App\Models\Facultad;
use App\Models\TramiteProceso;
use App\Models\User;
use App\Notifications\SolicitudActivityNotification;
use App\Services\DecanatoWorkflowService;
use App\Services\DemonstrationSignatureService;
use App\Services\InstitutionalTemplateService;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\CreatesInstitutionalTemplates;
use Tests\Feature\Coordinator\CoordinatorWorkflowTestCase;

class DemonstrationSignatureTest extends CoordinatorWorkflowTestCase
{
    use CreatesInstitutionalTemplates;

    private function setupDemo(bool $hom = false): array
    {
        $c = $this->scenario('informe_pendiente_firma');
        Notification::fake();
        $c['coordinator']->update(['password' => 'DemoPassword2026!', 'password_temporal' => false]);
        $faculty = Facultad::create(['nombre' => 'Facultad de prueba', 'activa' => true]);
        $c['career']->update(['facultad_id' => $faculty->id]);
        $secretary = User::factory()->create();
        $secretary->assignRole('secretaria');
        $secretary->carrerasSecretaria()->attach($c['career']);
        $dean = User::factory()->create(['password' => 'DemoPassword2026!', 'password_temporal' => false]);
        $dean->assignRole('decano');
        $dean->facultadesDecano()->attach($faculty);
        $procedure = $hom ? 'homologacion' : 'reconocimiento';
        $process = TramiteProceso::whereHas('tipoTramite', fn ($q) => $q->where('nombre', $procedure))->firstOrFail();
        $c['solicitud']->update(['tramite_proceso_id' => $process->id, 'secretaria_id' => $hom ? $secretary->id : null, 'circuito_electronico' => $hom]);
        $template = app(InstitutionalTemplateService::class)->upload($this->docxTemplate('informe'), ['nombre' => 'Formato prueba', 'carrera_id' => $c['career']->id, 'tipo' => 'informe', 'tramite' => $procedure], $c['coordinator']->id);
        $template->update(['validado_at' => now(), 'validado_por' => $c['coordinator']->id]);
        $path = 'demo/original.pdf';
        Storage::disk('local')->put($path, "%PDF-1.4\noriginal sin firma");
        $doc = $c['solicitud']->documentosGenerados()->create(['tipo' => 'informe', 'version' => 1, 'autor_id' => $c['coordinator']->id, 'plantilla_id' => $template->id, 'contenido' => ['plantilla_provisional' => false], 'ruta_pdf' => $path, 'sha256' => hash('sha256', Storage::disk('local')->get($path))]);
        $c['solicitud']->resultado()->create(['coordinador_id' => $c['coordinator']->id, 'conclusion_general' => 'total', 'total_creditos_reconocidos' => 4, 'ruta_informe_tecnico' => $path]);
        $e = $hom ? app(DecanatoWorkflowService::class)->begin($c['coordinator'], $c['solicitud']) : null;

        Notification::fake();

        return [...$c, 'doc' => $doc->fresh(), 'dean' => $dean, 'secretary' => $secretary, 'e' => $e];
    }

    private function enable(array $c): void
    {
        config(['signatures.demo_enabled' => true, 'signatures.demo_users' => []]);
    }

    private function body(ExpedienteDocumento $doc): array
    {
        return ['current_password' => 'DemoPassword2026!', 'sha256' => $doc->sha256, 'version' => $doc->version, 'confirmar' => true];
    }

    private function url(ExpedienteDocumento $doc): string
    {
        return '/api/v1/document-signatures/'.$doc->id.'/demonstration';
    }

    public function test_disabled_by_default_and_requires_allowlisted_account(): void
    {
        $c = $this->setupDemo();
        $url = $this->url($c['doc']);
        $this->getJson($url)->assertOk()->assertJsonPath('available', false);
        $this->postJson($url, $this->body($c['doc']))->assertForbidden();
        config(['signatures.demo_enabled' => true, 'signatures.demo_users' => [$c['dean']->id]]);
        $this->postJson($url, $this->body($c['doc']))->assertForbidden();
        $this->assertNull($c['doc']->fresh()->demostracion_autorizada_at);
    }

    public function test_empty_allowlist_enables_signing_roles_but_preserves_case_permissions(): void
    {
        $c = $this->setupDemo();
        $this->enable($c);
        $service = app(DemonstrationSignatureService::class);
        $this->assertTrue($service->enabledFor($c['coordinator']->id));
        $this->assertTrue($service->enabledFor($c['dean']->id));
        $this->assertFalse($service->enabledFor($c['secretary']->id));
        $this->assertFalse($service->enabledFor($c['student']->id));
        config(['signatures.demo_users' => [$c['secretary']->id]]);
        $this->assertFalse($service->enabledFor($c['secretary']->id));
        config(['signatures.demo_users' => []]);
        $this->getJson($this->url($c['doc']))->assertOk()->assertJsonPath('available', true);
        $this->asUser($c['otherCoordinator']);
        $c['otherCoordinator']->update(['password' => 'DemoPassword2026!']);
        $this->postJson($this->url($c['doc']), $this->body($c['doc']))->assertNotFound();
        $this->assertNull($c['doc']->fresh()->demostracion_autorizada_at);
    }

    public function test_requires_password_confirmation_version_integrity_and_ownership(): void
    {
        $c = $this->setupDemo();
        $this->enable($c);
        $url = $this->url($c['doc']);
        $body = $this->body($c['doc']);
        $this->postJson($url, [...$body, 'current_password' => 'wrong'])->assertStatus(422);
        $this->postJson($url, [...$body, 'confirmar' => false])->assertStatus(422);
        $this->postJson($url, [...$body, 'sha256' => str_repeat('0', 64)])->assertStatus(409);
        $this->postJson($url, [...$body, 'version' => 2])->assertStatus(409);
        config(['signatures.demo_users' => [$c['otherCoordinator']->id]]);
        $c['otherCoordinator']->update(['password' => 'DemoPassword2026!']);
        $this->asUser($c['otherCoordinator']);
        $this->postJson($url, $body)->assertNotFound();
        $this->asUser($c['coordinator']);
        $this->enable($c);
        Storage::disk('local')->put($c['doc']->ruta_pdf, '%PDF-modificado');
        $this->postJson($url, $body)->assertStatus(409);
        $this->assertNull($c['doc']->fresh()->demostracion_autorizada_at);
    }

    public function test_recognition_completes_without_forging_signature_and_notifications_stay_suppressed(): void
    {
        $c = $this->setupDemo();
        $this->enable($c);
        $this->postJson($this->url($c['doc']), $this->body($c['doc']))->assertOk()->assertJsonPath('firma_verificada', false);
        $doc = $c['doc']->fresh();
        $this->assertTrue($doc->paso_firma_completado);
        $this->assertNotNull($doc->demostracion_autorizada_at);
        foreach (['firma_verificada_at', 'firmante_id', 'ruta_firmado', 'firma_sha256', 'firma_evidencia'] as $field) {
            $this->assertNull($doc->$field);
        }
        $this->assertSame('terminado', $c['solicitud']->fresh()->ultimoHistorialEstado->estadoSolicitud->nombre);
        $this->postJson('/api/v1/document-signatures/'.$doc->id.'/challenge')->assertStatus(409);
        $notification = new SolicitudActivityNotification($c['solicitud']->id, 'resultado_oficial', 'Prueba', null, true);
        $this->assertSame([], $notification->via($c['student']));
        $this->assertFalse($notification->shouldSend($c['student'], 'mail'));
        Notification::assertNothingSent();
        $this->asUser($c['student']);
        $this->get('/api/v1/student/solicitudes/'.$c['solicitud']->id.'/informe/download')->assertOk();
        config(['signatures.demo_enabled' => false]);
        $this->assertFalse($notification->shouldSend($c['student'], 'mail'));
        $this->get('/api/v1/student/solicitudes/'.$c['solicitud']->id.'/informe/download')->assertStatus(409);
    }

    public function test_homologation_reaches_final_receipt_with_auditable_demo_steps(): void
    {
        $c = $this->setupDemo(true);
        $this->enable($c);
        $workflow = app(DecanatoWorkflowService::class);
        $this->postJson($this->url($c['doc']), $this->body($c['doc']))->assertOk();
        $workflow->sendReport($c['coordinator'], $c['solicitud']->id);
        $workflow->receiveReport($c['secretary'], $c['solicitud']->id);
        $workflow->council($c['secretary'], $c['solicitud']->id, ['resultado' => 'aprobado', 'fecha' => now()->toDateString(), 'referencia' => 'ACTA-PRUEBA']);
        $template = app(InstitutionalTemplateService::class)->upload($this->docxTemplate('resolucion'), ['nombre' => 'Resolución prueba', 'carrera_id' => $c['career']->id, 'tipo' => 'resolucion', 'tramite' => 'homologacion'], $c['secretary']->id);
        $template->update(['validado_at' => now(), 'validado_por' => $c['secretary']->id]);
        $resolution = $workflow->saveResolution($c['secretary'], $c['solicitud']->id, ['plantilla_id' => $template->id, 'numero' => 'PRUEBA-1', 'antecedentes' => 'Antecedentes de prueba', 'fundamentos' => 'Fundamentos de prueba', 'disposiciones' => 'Disposición de prueba']);
        $workflow->sendResolution($c['secretary'], $c['solicitud']->id, $c['dean']->id);
        $this->asUser($c['dean']);
        $this->postJson($this->url($resolution), $this->body($resolution))->assertOk();
        $workflow->remitFinal($c['secretary'], $c['solicitud']->id);
        $workflow->receiveFinal($c['coordinator'], $c['solicitud']->id);
        $this->assertNotNull($c['e']->fresh()->coordinador_recibido_at);
        $this->assertSame('terminado', $c['solicitud']->fresh()->ultimoHistorialEstado->estadoSolicitud->nombre);
        $this->assertSame(0, $c['solicitud']->documentosGenerados()->whereNotNull('firma_verificada_at')->count());
        Notification::assertNothingSent();
        $this->assertDatabaseHas('movimientos_expediente', ['solicitud_id' => $c['solicitud']->id, 'tipo' => 'firma_demo']);
    }

    public function test_generated_report_can_complete_demo_and_be_sent_without_selecting_a_template(): void
    {
        $c = $this->setupDemo(true);
        $this->enable($c);
        $c['doc']->update(['plantilla_id' => null, 'contenido' => ['plantilla_provisional' => true]]);
        $this->postJson('/api/v1/document-signatures/'.$c['doc']->id.'/challenge')->assertStatus(409);
        $this->postJson($this->url($c['doc']), $this->body($c['doc']))->assertOk()->assertJsonPath('firma_verificada', false);
        app(DecanatoWorkflowService::class)->sendReport($c['coordinator'], $c['solicitud']->id);
        $this->assertSame('informe_enviado', $c['e']->fresh()->estado);
        $this->assertNull($c['doc']->fresh()->firma_verificada_at);
        $this->assertNotNull($c['doc']->fresh()->demostracion_autorizada_at);
        Notification::assertNothingSent();
    }

    public function test_generated_recognition_report_completes_only_with_demo_enabled(): void
    {
        $c = $this->setupDemo();
        $c['doc']->update(['plantilla_id' => null, 'contenido' => ['plantilla_provisional' => true]]);
        $this->postJson($this->url($c['doc']), $this->body($c['doc']))->assertForbidden();
        $this->enable($c);
        $this->postJson($this->url($c['doc']), $this->body($c['doc']))->assertOk();
        $this->assertSame('terminado', $c['solicitud']->fresh()->ultimoHistorialEstado->estadoSolicitud->nombre);
        $this->assertNull($c['doc']->fresh()->firma_verificada_at);
    }

    public function test_demo_rejects_a_template_free_report_not_linked_to_the_analysis(): void
    {
        $c = $this->setupDemo();
        $this->enable($c);
        $c['doc']->update(['plantilla_id' => null, 'contenido' => ['plantilla_provisional' => true]]);
        $c['solicitud']->resultado->update(['ruta_informe_tecnico' => 'otro-informe.pdf']);
        $this->postJson($this->url($c['doc']), $this->body($c['doc']))->assertStatus(409);
        $this->assertNull($c['doc']->fresh()->demostracion_autorizada_at);
    }

    public function test_automatic_resolution_goes_to_faculty_dean_and_finishes_only_after_coordinator_receipt(): void
    {
        $c = $this->setupDemo(true);
        $this->enable($c);
        $workflow = app(DecanatoWorkflowService::class);
        $this->postJson($this->url($c['doc']), $this->body($c['doc']))->assertOk();
        $workflow->sendReport($c['coordinator'], $c['solicitud']->id);
        $workflow->receiveReport($c['secretary'], $c['solicitud']->id);
        $url = '/api/v1/decanato/solicitudes/'.$c['solicitud']->id;
        $this->asUser($c['coordinator']);
        $this->postJson($url.'/generar-resolucion')->assertStatus(409);
        $this->asUser($c['secretary']);
        $this->postJson($url.'/generar-resolucion')->assertOk();
        $resolution = $c['e']->documentos()->where('tipo', 'resolucion')->sole();
        $this->assertTrue($resolution->contenido['generada_automaticamente']);
        $this->assertSame($c['doc']->id, $resolution->contenido['informe_id']);
        $this->assertNull($c['e']->fresh()->consejo_resultado);
        $this->postJson($url.'/generar-resolucion')->assertOk();
        $this->assertSame(1, $c['e']->documentos()->where('tipo', 'resolucion')->count());
        $this->postJson($url.'/remitir-decano')->assertOk();
        $this->assertSame($c['dean']->id, $c['e']->fresh()->decano_id);
        $this->asUser($c['dean']);
        $this->postJson('/api/v1/document-signatures/'.$resolution->id.'/challenge')->assertStatus(409);
        $this->postJson($this->url($resolution), $this->body($resolution))->assertOk();
        $this->asUser($c['secretary']);
        $this->postJson($url.'/remitir-final')->assertOk();
        $this->assertNull($c['solicitud']->fresh()->cerrado_at);
        $this->asUser($c['student']);
        $studentUrl = '/api/v1/student/solicitudes/'.$c['solicitud']->id;
        $this->getJson($studentUrl)->assertOk()->assertJsonPath('data.estado_actual', 'decanato_documentos_remitidos')->assertJsonPath('data.resolucion', null);
        $this->get($studentUrl.'/resolucion/download')->assertStatus(409);
        $this->asUser($c['coordinator']);
        $this->postJson($url.'/recibir-final')->assertOk();
        $this->postJson($url.'/recibir-final')->assertOk();
        $this->assertNotNull($c['solicitud']->fresh()->cerrado_at);
        $this->asUser($c['student']);
        $this->getJson($studentUrl)->assertOk()->assertJsonPath('data.estado_actual', 'terminado')->assertJsonPath('data.resolucion.numero_resolucion', $resolution->contenido['numero']);
        $this->get($studentUrl.'/resolucion/download')->assertOk();
        $this->get($studentUrl.'/informe/download')->assertOk();
        Notification::assertNothingSent();
    }

    public function test_automatic_resolution_requires_received_report_and_a_dean_from_the_faculty(): void
    {
        $c = $this->setupDemo(true);
        $this->enable($c);
        $url = '/api/v1/decanato/solicitudes/'.$c['solicitud']->id;
        $this->asUser($c['secretary']);
        $this->postJson($url.'/generar-resolucion')->assertNotFound();
        $this->asUser($c['coordinator']);
        $this->postJson($this->url($c['doc']), $this->body($c['doc']))->assertOk();
        $workflow = app(DecanatoWorkflowService::class);
        $workflow->sendReport($c['coordinator'], $c['solicitud']->id);
        $workflow->receiveReport($c['secretary'], $c['solicitud']->id);
        $this->asUser($c['secretary']);
        $this->postJson($url.'/generar-resolucion')->assertOk();
        $c['dean']->facultadesDecano()->detach();
        $this->postJson($url.'/remitir-decano')->assertUnprocessable();
        $c['dean']->facultadesDecano()->attach($c['career']->facultad_id);
        $c['solicitud']->resultado->update(['conclusion_general' => 'rechazada']);
        $this->postJson($url.'/remitir-decano')->assertStatus(409);
        $this->assertSame('resolucion_borrador', $c['e']->fresh()->estado);
    }
}

````

## frontend-homologacion-ueb-main/lib/registered-certificate.browser.mjs

SHA-256 del archivo original: `f4ffcbcc61748be05b100f839dfb0d6206f20d88098ffd135a0025026bc37f66`

````javascript
import { test } from 'node:test'
import assert from 'node:assert/strict'
import { writeFile } from 'node:fs/promises'
import { join, resolve } from 'node:path'
import { withBrowser } from './browser-harness.mjs'
import { signaturePdfMock, openSignature, placeSignature, signWithUploadedCertificate } from './signature-browser-helpers.mjs'

const mock = signaturePdfMock + `
window.__signed=false;window.__sent=false;window.__legacyDemo=false;window.__prepared=0;window.__signature=null;window.__storageCalls=0;window.__version=2;window.__documentId=52;window.__edited=null;
const original=window.fetch.bind(window);window.fetch=async(url,options={})=>{const path=new URL(typeof url==='string'?url:url.url,location.origin).pathname.split('/api/v1')[1];if(!path)return original(url,options);
if(path==='/me')return Response.json({user:{id:4,nombres_completos:'Coordinador de prueba',roles:['coordinador'],cuenta_activa:true}});
if(path==='/signing-certificate'){window.__storageCalls++;return Response.json({}, {status:404})}
if(path==='/coordinator/solicitudes/40')return Response.json({data:{id:40,estudiante:{id:5,nombres_completos:'Ana de prueba'},carrera:{id:1,nombre:'Software'},tramite:{tipo_tramite:{nombre:'reconocimiento'},tipo_proceso:{nombre:'malla_a_malla'}},estado_actual:{nombre:window.__signed?'terminado':'informe_pendiente_firma'},resultado:{conclusion_general:'total',total_creditos_reconocidos:4,informe_tecnico_disponible:true}}});
if(path==='/coordinator/solicitudes/40/academic-documents')return Response.json({data:[{id:window.__documentId,tipo:'informe',version:window.__version,plantilla_id:null,paso_firma_completado:window.__legacyDemo,puede_preparar_firma_real:window.__legacyDemo,firmado:window.__signed,firma_estado:window.__signed?'certificado_no_reconocido':null,firma_revocacion_verificada:false,firma_verificada_at:window.__signed?'2026-10-27T12:00:00Z':null}],firma_disponible:true});
if(path==='/decanato/solicitudes/40')return Response.json({data:{id:2,solicitud_id:40,estado:window.__legacyDemo?'informe_recibido':window.__sent?'informe_enviado':'informe_pendiente_firma',solicitud:{estudiante:{nombres_completos:'Ana de prueba'},carrera:{nombre:'Software'}}},documentos:[{id:window.__documentId,tipo:'informe',version:window.__version,paso_firma_completado:window.__legacyDemo,puede_preparar_firma_real:window.__legacyDemo,firmado:window.__signed,firma_estado:window.__signed?'certificado_no_reconocido':null,firma_revocacion_verificada:false,pdf_disponible:true}],eventos:[],decanos:[],firma_disponible:false});
if(path.startsWith('/document-signatures/')&&path.endsWith('/uploaded-certificate')){
 if(options.method==='POST'){const body=options.body;window.__secondSignature={page:body.get('segunda_posicion[pagina]'),y1:body.get('segunda_posicion[y1]')};window.__signature={enviar:body.get('enviar'),file:body.get('certificado').name,version:body.get('version'),accountPassword:body.has('current_password'),page:body.get('posicion[pagina]'),x1:Number(body.get('posicion[x1]')),y1:Number(body.get('posicion[y1]'))};if(body.get('certificado_password')!=='TestPassword!')return Response.json({message:'Contraseña incorrecta del certificado.',code:'SIGN_CERTIFICATE_OPEN_FAILED'},{status:422});window.__signed=true;window.__sent=body.get('enviar')==='1';return Response.json({data:{firma_estado:'certificado_no_reconocido',revocacion_verificada:false}})}
 return Response.json({data:{documento:window.__documentId,version:window.__version,sha256:'a'.repeat(64)}})
}
if(path.endsWith('/prepare-real-signature')){window.__legacyDemo=false;window.__prepared++;window.__documentId=53;window.__version=3;return Response.json({data:{id:53,version:3}},{status:201})}
if(path.endsWith('/edit')){if(options.method==='POST'){window.__edited=JSON.parse(options.body);window.__documentId=53;window.__version=3;return Response.json({data:{id:53,version:3}},{status:201})}return Response.json({data:{documento:window.__documentId,version:window.__version,sha256:'a'.repeat(64),textos:{numero:'UEB-123',antecedentes:'Antecedentes originales',analisis:'Analisis original',conclusiones:'Conclusiones originales',recomendaciones:''}}})}
if(path.endsWith('/pdf')||path.endsWith('/signature-source'))return window.signaturePDFResponse();
return Response.json({data:[],sin_leer:0});};
`

async function review(browser) {
  await browser.until("document.querySelector('.technical-report-review .panel-actions button')")
  await browser.evaluate("document.querySelector('.technical-report-review .panel-actions button').click()")
}

for (const role of ['coordinador', 'secretaria', 'decano']) test(`documentos disponibles para ${role}`, {timeout:60000}, async()=>{
 const roleMock = mock.replace("roles:['coordinador']", `roles:['${role}']`) + 'window.__signed=true;'
 await withBrowser(roleMock,'decanato/40',async({until,evaluate})=>{
  await until("document.querySelector('.signature-status')")
  assert.equal(await evaluate("document.querySelector('.signature-status').textContent"),'Disponible')
  assert.deepEqual(await evaluate("Array.from(document.querySelectorAll('.data-table thead th')).map(th=>th.textContent)"),['Documento','Disponibilidad','Última actualización','Acciones'])
  assert.equal(await evaluate("document.querySelector('.signature-status').classList.contains('verified')"),true)
 })
})

test('un documento sin archivo se muestra como no disponible', {timeout:60000}, async()=>{
 await withBrowser(mock.replace('pdf_disponible:true','pdf_disponible:false'),'decanato/40',async({until,evaluate})=>{
  await until("document.querySelector('.signature-status')")
  assert.equal(await evaluate("document.querySelector('.signature-status').textContent"),'No disponible')
  assert.equal(await evaluate("document.querySelector('.signature-status').classList.contains('pending')"),true)
  assert.equal(await evaluate("document.querySelector('.data-table tbody button').disabled"),true)
 })
})

test('muestra el documento actual y permite consultar el anterior', {timeout:60000}, async()=>{
 const historyMock = mock.replace("documentos:[{id:window.__documentId", "documentos:[{id:51,tipo:'informe',version:1,firmado:false,pdf_disponible:true},{id:window.__documentId")
 await withBrowser(historyMock,'decanato/40',async({until,evaluate})=>{
  await until("document.querySelector('.decanato-workspace details.workflow-secondary summary')")
  assert.equal(await evaluate("document.querySelectorAll('.data-table tbody tr').length"),2)
  assert.equal(await evaluate("document.querySelector('details.workflow-secondary').open"),false)
  await evaluate("document.querySelector('details.workflow-secondary summary').click()")
  assert.equal(await evaluate("document.querySelector('details.workflow-secondary').open"),true)
  assert.equal(await evaluate("document.querySelector('details.workflow-secondary tbody').textContent.includes('Documento anterior')"),true)
 })
})

test('selecciona archivo en cada firma, ubica el sello con el mouse y no pide contraseña de cuenta', {timeout:60000}, async()=>{
 await withBrowser(mock,'solicitudes/40',async browser=>{
  const {until,evaluate,fill,file,profile,send}=browser
  await until("Array.from(document.querySelectorAll('button')).some(button=>button.textContent==='Firmar informe')")
  assert.equal(await evaluate("document.querySelector('.technical-report-preview iframe')"),null)
  await openSignature(browser)
  assert.equal(await evaluate("document.querySelector('input[name=current_password]')"),null)
  assert.equal(await evaluate("document.querySelector('a[href*=mi-firma]')"),null)
  assert.equal(await evaluate('window.__storageCalls'),0)
  await placeSignature(browser)
  const first=await evaluate("document.querySelector('.signature-placement').style.left")
  await placeSignature(browser,0.7,0.35)
  assert.notEqual(await evaluate("document.querySelector('.signature-placement').style.left"),first)
  const path=join(profile,'certificado.p12');await writeFile(path,'Certificado simulado de interfaz')
  await file('input[name=signature_certificate]',path)
  await fill('input[name=signature_certificate_password]','incorrecta')
  await evaluate("document.querySelector('.uploaded-certificate-form').requestSubmit()")
  await until("document.body.textContent.includes('Contraseña incorrecta del certificado.')")
  assert.equal(await evaluate("document.querySelector('input[name=signature_certificate_password]').value"),'')
  assert.equal(await evaluate("document.querySelector('input[name=signature_certificate]').files.length"),0)
  assert.equal(await evaluate('window.__signed'),false)
  await file('input[name=signature_certificate]',path)
  await fill('input[name=signature_certificate_password]','TestPassword!')
  await evaluate("document.querySelector('.uploaded-certificate-form').requestSubmit()")
  await until("document.querySelector('.technical-report-review').textContent.includes('Firmado')")
  assert.equal(await evaluate("document.querySelector('.technical-report-review').textContent.includes('emisor sin verificar')"),false)
  assert.equal(await evaluate('window.__signature.accountPassword'),false)
  assert.equal(await evaluate('window.__signature.file'),'certificado.p12')
  assert.equal(await evaluate('window.__signature.page'),'2')
  assert.equal(await evaluate('window.__signature.version'),'2')
  assert.equal(await evaluate('window.__signature.x1>200'),true)
  await send('Emulation.setDeviceMetricsOverride',{width:390,height:1000,deviceScaleFactor:1,mobile:true})
  assert.equal(await evaluate('document.documentElement.scrollWidth<=innerWidth'),true)
 })
})

test('Informes y resoluciones permite firmar directamente un informe pendiente del coordinador', {timeout:60000}, async()=>{
 await withBrowser(mock,'decanato/40',async browser=>{
  const {until,evaluate}=browser
  await until("Array.from(document.querySelectorAll('button')).some(button=>button.textContent==='Firmar informe')")
  assert.equal(await evaluate("document.querySelector('iframe')"),null)
  await openSignature(browser)
  await placeSignature(browser)
  assert.equal(await evaluate("document.querySelector('input[name=signature_certificate]')!==null"),true)
  assert.equal(await evaluate("document.querySelector('input[name=current_password]')"),null)
 })
})

test('la vista previa flota sobre el panel y muestra los tres botones sin pedir certificado antes de firmar', {timeout:60000}, async()=>{
 await withBrowser(mock,'solicitudes/40',async browser=>{
  const {until,evaluate,send}=browser
  await review(browser)
  await until("document.querySelector('dialog[open] iframe')")
  assert.deepEqual(await evaluate("Array.from(document.querySelectorAll('.document-dialog-footer button')).map(button=>button.textContent.trim())"),['Cancelar','Editar','Firmar y enviar'])
  assert.equal(await evaluate("document.querySelector('input[type=file]')"),null)
  assert.equal(await evaluate("document.querySelector('input[type=password]')"),null)
  assert.equal(await evaluate("window.getComputedStyle(document.querySelector('dialog')).position"),'fixed')
  const image=await send('Page.captureScreenshot',{format:'png'})
  await writeFile(resolve('../backend-homologacion-main/storage/framework/cache/document-preview-floating.png'),Buffer.from(image.data,'base64'))
  await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27})
  await send('Input.dispatchKeyEvent',{type:'keyUp',key:'Escape',code:'Escape',windowsVirtualKeyCode:27})
  await until("!document.querySelector('dialog[open]')")
  assert.equal(await evaluate("document.body.style.overflow"),'')
  assert.equal(await evaluate('window.__signed'),false)
 })
})

test('Editar guarda una nueva versión dentro de la ventana y la firma utiliza el documento actualizado', {timeout:60000}, async()=>{
 await withBrowser(mock,'solicitudes/40',async browser=>{
  const {until,evaluate,fill}=browser
  await review(browser)
  await until("document.querySelector('dialog[open] iframe')")
  await evaluate("Array.from(document.querySelectorAll('.document-dialog-footer button')).find(button=>button.textContent==='Editar').click()")
  await until("document.querySelector('textarea[name=report_conclusiones]')")
  await fill('textarea[name=report_conclusiones]','Conclusion corregida desde la ventana')
  await evaluate("document.querySelector('#document-edit-form').requestSubmit()")
  await until("window.__version===3&&document.querySelector('dialog[open] iframe')")
  assert.equal(await evaluate('window.__edited.textos.conclusiones'),'Conclusion corregida desde la ventana')
  assert.equal(await evaluate('window.__signed'),false)
  await signWithUploadedCertificate(browser)
  await until("window.__signed&&!document.querySelector('dialog[open]')")
  assert.equal(await evaluate('window.__signature.version'),'3')
 })
})

test('Firmar y enviar remite el informe a Secretaría con una única solicitud de firma', {timeout:60000}, async()=>{
 await withBrowser(mock,'decanato/40',async browser=>{
  await signWithUploadedCertificate(browser)
  await browser.until('window.__sent')
  assert.equal(await browser.evaluate('window.__signature.enviar'),'1')
  assert.notEqual(await browser.evaluate('window.__secondSignature.page'),null)
  assert.notEqual(await browser.evaluate('window.__secondSignature.page'),await browser.evaluate('window.__signature.page'))
  assert.equal(await browser.evaluate("document.querySelector('dialog[open]')"),null)
 })
})

for (const path of ['solicitudes/40','decanato/40']) test(`informe recibido con firma de demostración muestra Editar y Firmar y enviar en ${path}`, {timeout:60000}, async()=>{
 await withBrowser(mock+'window.__legacyDemo=true;',path,async browser=>{
  const {until,evaluate}=browser
  if(path.startsWith('solicitudes')) await review(browser)
  else {
    await until("document.querySelector('.data-table tbody button')")
    await evaluate("document.querySelector('.data-table tbody button').click()")
  }
  await until("document.querySelector('dialog[open] iframe')")
  assert.deepEqual(await evaluate("Array.from(document.querySelectorAll('.document-dialog-footer button')).map(button=>button.textContent.trim())"),['Cancelar','Editar','Firmar y enviar'])
  assert.equal(await evaluate('window.__prepared'),0)
  await signWithUploadedCertificate(browser)
  await until('window.__signed')
  assert.equal(await evaluate('window.__prepared'),1)
  assert.equal(await evaluate('window.__signature.version'),'3')
 })
})

test('cambiar página reinicia la posición y cancelar elimina archivo y contraseña', {timeout:60000}, async()=>{
 await withBrowser(mock,'solicitudes/40',async browser=>{
  const {until,evaluate,fill,file,profile}=browser
  await review(browser);await openSignature(browser);await placeSignature(browser)
  await fill('select[aria-label="Página para colocar la firma"]','1')
  await until("!document.querySelector('.signature-placement')&&!document.querySelector('.signature-positioner [role=status]')")
  await placeSignature(browser)
  const path=join(profile,'certificado.pfx');await writeFile(path,'Certificado simulado de interfaz')
  await file('input[name=signature_certificate]',path);await fill('input[name=signature_certificate_password]','TestPassword!')
  await evaluate("Array.from(document.querySelectorAll('button')).find(button=>button.textContent==='Cancelar').click()")
  await until("!document.querySelector('.uploaded-certificate-form')")
  await openSignature(browser)
  assert.equal(await evaluate("document.querySelector('input[name=signature_certificate_password]').value"),'')
  assert.equal(await evaluate("document.querySelector('input[name=signature_certificate]').files.length"),0)
  assert.equal(await evaluate("document.querySelector('.signature-placement')"),null)
 })
})

test('arrastra el sello, lo ajusta con el teclado y mantiene la vista utilizable en móvil', {timeout:60000}, async()=>{
 await withBrowser(mock,'solicitudes/40',async browser=>{
  const {until,evaluate,send}=browser
  await review(browser);await openSignature(browser);await placeSignature(browser)
  const before=await evaluate("document.querySelector('.signature-placement').style.left")
  const point=await evaluate("(()=>{const rect=document.querySelector('.signature-placement').getBoundingClientRect();return {x:rect.left+rect.width/2,y:rect.top+rect.height/2}})()")
  await send('Input.dispatchMouseEvent',{type:'mousePressed',x:point.x,y:point.y,button:'left',clickCount:1})
  await send('Input.dispatchMouseEvent',{type:'mouseMoved',x:point.x+50,y:point.y+25,buttons:1})
  await send('Input.dispatchMouseEvent',{type:'mouseReleased',x:point.x+50,y:point.y+25,button:'left',clickCount:1})
  assert.notEqual(await evaluate("document.querySelector('.signature-placement').style.left"),before)
  const dragged=await evaluate("document.querySelector('.signature-placement').style.left")
  await evaluate("document.querySelector('.signature-placement').focus()")
  await send('Input.dispatchKeyEvent',{type:'keyDown',key:'ArrowRight',code:'ArrowRight',windowsVirtualKeyCode:39})
  await send('Input.dispatchKeyEvent',{type:'keyUp',key:'ArrowRight',code:'ArrowRight',windowsVirtualKeyCode:39})
  assert.notEqual(await evaluate("document.querySelector('.signature-placement').style.left"),dragged)
  const image=await send('Page.captureScreenshot',{format:'png'})
  await writeFile(resolve('../backend-homologacion-main/storage/framework/cache/signature-placement-desktop.png'),Buffer.from(image.data,'base64'))
  await send('Emulation.setDeviceMetricsOverride',{width:390,height:1000,deviceScaleFactor:1,mobile:true})
  await until("!document.querySelector('.signature-placement')&&!document.querySelector('.signature-positioner [role=status]')")
  assert.equal(await evaluate('document.documentElement.scrollWidth<=innerWidth'),true)
  await placeSignature(browser)
  assert.equal(await evaluate("document.querySelector('.signature-placement')!==null"),true)
 })
})

````

## frontend-homologacion-ueb-main/lib/signature-browser-helpers.mjs

SHA-256 del archivo original: `9a6860f871b23eecbebedf43142a4323c674ee11726d4322491bc81465051a27`

````javascript
import assert from 'node:assert/strict'
import { writeFile } from 'node:fs/promises'
import { join } from 'node:path'

function fixturePdf() {
  const objects = ['<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [3 0 R 4 0 R] /Count 2 >>', '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 5 0 R >> >> /Contents 6 0 R >>', '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 5 0 R >> >> /Contents 7 0 R >>', '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>']
  for (const text of ['Documento de prueba - pagina 1', 'Documento de prueba - pagina 2']) {
    const content = `BT /F1 18 Tf 50 780 Td (${text}) Tj ET`
    objects.push(`<< /Length ${content.length} >>\nstream\n${content}\nendstream`)
  }
  let pdf = '%PDF-1.4\n', offsets = [0]
  for (let index = 0; index < objects.length; index++) { offsets.push(Buffer.byteLength(pdf)); pdf += `${index + 1} 0 obj\n${objects[index]}\nendobj\n` }
  const xref = Buffer.byteLength(pdf)
  pdf += `xref\n0 ${objects.length + 1}\n0000000000 65535 f \n${offsets.slice(1).map(offset => `${String(offset).padStart(10, '0')} 00000 n \n`).join('')}trailer\n<< /Size ${objects.length + 1} /Root 1 0 R >>\nstartxref\n${xref}\n%%EOF`
  return Buffer.from(pdf).toString('base64')
}

export const signaturePdfMock = `window.signaturePDFResponse=()=>new Response(Uint8Array.from(atob('${fixturePdf()}'),char=>char.charCodeAt(0)),{headers:{'Content-Type':'application/pdf'}});`

export async function openSignature(browser) {
  const { until, evaluate } = browser
  if (!await evaluate("document.querySelector('dialog[open]')!==null")) {
    await until("Array.from(document.querySelectorAll('button')).some(button=>['Firmar informe','Colocar firma y firmar PDF'].includes(button.textContent))")
    await evaluate("Array.from(document.querySelectorAll('button')).find(button=>['Firmar informe','Colocar firma y firmar PDF'].includes(button.textContent)).click()")
  }
  await until("Array.from(document.querySelectorAll('dialog[open] .document-dialog-footer button')).some(button=>button.textContent==='Firmar y enviar'&&!button.disabled)")
  await evaluate("Array.from(document.querySelectorAll('dialog[open] .document-dialog-footer button')).find(button=>button.textContent==='Firmar y enviar').click()")
  await until("document.querySelector('.signature-page canvas')?.width>0&&!document.querySelector('.signature-positioner [role=status]')")
}

export async function placeSignature(browser, x = 0.5, y = 0.25, index = 0) {
  const { evaluate, send, until } = browser
  const point = await evaluate(`(()=>{const canvas=document.querySelectorAll('.signature-page canvas')[${index}];canvas.scrollIntoView({block:'start'});const rect=canvas.getBoundingClientRect();return {x:rect.left+rect.width*${x},y:rect.top+rect.height*${y}}})()`)
  await send('Input.dispatchMouseEvent', { type: 'mousePressed', x: point.x, y: point.y, button: 'left', clickCount: 1 })
  await send('Input.dispatchMouseEvent', { type: 'mouseReleased', x: point.x, y: point.y, button: 'left', clickCount: 1 })
  await until(`document.querySelectorAll('.signature-positioner')[${index}]?.querySelector('.signature-placement')`)
}

export async function signWithUploadedCertificate(browser, password = 'TestPassword!') {
  const { file, fill, evaluate, profile } = browser
  await openSignature(browser)
  await placeSignature(browser)
  if (await evaluate("document.querySelectorAll('.signature-positioner').length === 2")) {
    await browser.until("document.querySelectorAll('.signature-page canvas')[1]?.width>0&&!document.querySelectorAll('.signature-positioner')[1].querySelector('[role=status]')")
    await placeSignature(browser, 0.5, 0.25, 1)
  }
  const path = join(profile, 'certificado.p12')
  await writeFile(path, 'Certificado ficticio exclusivo de la prueba de interfaz')
  await file('input[name=signature_certificate]', path)
  await fill('input[name=signature_certificate_password]', password)
  assert.equal(await evaluate("document.querySelector('input[name=current_password]')"), null)
  await evaluate("document.querySelector('.uploaded-certificate-form').requestSubmit()")
}

````
