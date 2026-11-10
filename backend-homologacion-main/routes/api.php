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
use App\Http\Controllers\Api\Coordinator\AcademicGradesController;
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
            Route::get('/students/cycle-summary', [$controller, 'cycleSummary']);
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
            Route::get('/academic-grades/curricula', [AcademicGradesController::class, 'curricula']);
            Route::get('/academic-grades', [AcademicGradesController::class, 'index']);
            Route::get('/academic-grades/{student}', [AcademicGradesController::class, 'show'])->whereNumber('student');
            Route::put('/academic-grades/{student}', [AcademicGradesController::class, 'store'])->whereNumber('student');
            Route::get('/solicitudes/{solicitud}/academic-grades', [AcademicGradesController::class, 'recognition'])->whereNumber('solicitud');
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
            Route::post('/solicitudes/{solicitud}/comparisons/cycle', [CoordinatorComparisonController::class, 'storeCycle'])->whereNumber('solicitud')->middleware('throttle:10,1');
            Route::post('/solicitudes/{solicitud}/comparisons', [CoordinatorComparisonController::class, 'store'])->whereNumber('solicitud')->name('solicitudes.comparisons.store');
            Route::put('/comparisons/{comparacion}', [CoordinatorComparisonController::class, 'update'])->whereNumber('comparacion')->name('comparisons.update');
            Route::delete('/comparisons/{comparacion}', [CoordinatorComparisonController::class, 'destroy'])->whereNumber('comparacion')->name('comparisons.destroy');
            Route::get('/solicitudes/{solicitud}/result', [CoordinatorAnalysisResultController::class, 'show'])->whereNumber('solicitud')->name('solicitudes.result.show');
            Route::post('/solicitudes/{solicitud}/result', [CoordinatorAnalysisResultController::class, 'store'])->whereNumber('solicitud')->name('solicitudes.result.store');
            Route::post('/solicitudes/{solicitud}/technical-report', [CoordinatorTechnicalReportController::class, 'store'])->whereNumber('solicitud')->name('solicitudes.technical_report.store');
            Route::get('/solicitudes/{solicitud}/technical-report/preparation', [CoordinatorTechnicalReportController::class, 'preparation'])->whereNumber('solicitud');
            Route::put('/solicitudes/{solicitud}/technical-report/preparation', [CoordinatorTechnicalReportController::class, 'saveDraft'])->whereNumber('solicitud');
            Route::post('/solicitudes/{solicitud}/technical-report/preview', [CoordinatorTechnicalReportController::class, 'preview'])->whereNumber('solicitud');
            Route::post('/solicitudes/{solicitud}/technical-report/format', [CoordinatorTechnicalReportController::class, 'updateFormat'])->whereNumber('solicitud');
            Route::get('/solicitudes/{solicitud}/technical-report', [CoordinatorTechnicalReportController::class, 'download'])->whereNumber('solicitud')->name('solicitudes.technical_report.download');
            Route::post('/solicitudes/{solicitud}/state', [CoordinatorSolicitudStateController::class, 'store'])->whereNumber('solicitud')->name('solicitudes.state.store');
            Route::post('/solicitudes/{solicitud}/resolution', [CoordinatorResolutionController::class, 'store'])->whereNumber('solicitud')->name('solicitudes.resolucion.store');
            Route::get('/solicitudes/{solicitud}/resolution/download', [CoordinatorResolutionController::class, 'download'])->whereNumber('solicitud')->name('solicitudes.resolucion.download');
            Route::get('/reports/solicitudes', [CoordinatorReportController::class, 'solicitudes'])->name('reports.solicitudes');
        });
    });
});
