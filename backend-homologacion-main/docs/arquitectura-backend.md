# Arquitectura del backend

Laravel 13 expone una API REST en `/api/v1`. Next.js consume JSON mediante tokens Bearer de Sanctum. PostgreSQL conserva el dominio académico; el almacenamiento privado conserva los PDF; un worker procesa las notificaciones encoladas.

```mermaid
flowchart LR
    UI[Next.js / React] --> R[routes/api.php]
    R --> M[Autenticación, cuenta activa y rol]
    M --> V[app/Http/Requests/Api]
    V --> C[app/Http/Controllers/Api]
    C --> S[app/Services]
    S --> DB[(PostgreSQL / Eloquent)]
    S --> F[storage/app/private]
    C --> O[app/Http/Resources/Api]
    O --> UI
    S --> N[Observers y Notifications]
    N --> Q[Cola / worker / SMTP]
```

## Recorrido de una petición

1. `routes/api.php` selecciona la operación y aplica sus middleware.
2. `auth:sanctum` verifica el token; `active` exige una cuenta activa; `password.changed` exige completar el cambio inicial; `role` limita el módulo.
3. El Form Request valida el cuerpo y los permisos declarados para esa operación.
4. El controlador adapta HTTP y delega las decisiones académicas al servicio.
5. El servicio verifica propiedad, etapa e integridad y realiza las escrituras transaccionales necesarias.
6. El Resource devuelve datos autorizados. Una descarga entrega el PDF privado; no entrega su ruta física.

## Archivos para explicar cada responsabilidad

| Responsabilidad | Archivo o carpeta |
| --- | --- |
| Rutas y módulos | `routes/api.php` |
| Login y sesión | `app/Http/Controllers/Api/AuthController.php` |
| Contraseñas | `app/Http/Controllers/Api/PasswordController.php` |
| Usuarios e integridad histórica | `app/Services/UserService.php`, `app/Models/User.php` |
| Padrón e importación CSV de estudiantes | `app/Services/StudentImportService.php`, `Admin/StudentImportController.php` |
| Inicio, recepción y cierre por Secretaría | `app/Services/SecretaryService.php`, `Secretary/WorkflowController.php` |
| Importación CSV de asignaturas | `Coordinator/SubjectImportController.php` |
| Registro de estudiantes | `app/Services/CoordinatorStudentService.php` |
| Solicitud y checklist inicial | `app/Services/StudentSolicitudService.php` |
| Alcance de coordinación | `app/Services/CoordinatorAccessService.php` |
| Biblioteca y asignación de requisitos | `app/Http/Controllers/Api/Admin/RequirementTemplateController.php` |
| Validación documental | `app/Services/CoordinatorDocumentService.php` |
| Equivalencias y cálculo de créditos | `app/Services/AcademicAnalysisService.php` |
| Estados e historial | `app/Services/SolicitudWorkflowService.php` |
| Generación y conservación del informe | `app/Services/TechnicalReportService.php` |
| Formatos de memorando PDF | `app/Services/AcademicReportPdf.php` |
| Resolución institucional externa | `app/Services/ResolutionService.php` |
| Notificación del seguimiento | `app/Observers/StudentActivityObserver.php`, `app/Notifications/SolicitudActivityNotification.php` |
| Plantilla de correo | `resources/views/mail/solicitud-activity.blade.php` |
| Descarga del estudiante | `app/Http/Controllers/Api/Student/ResolutionController.php` |

## Seguridad e integridad

Los roles oficiales son `administrador`, `secretaria`, `coordinador` y `estudiante`, almacenados en `roles.nombre` y `user_has_rol`. Las tablas auxiliares de Spatie no constituyen otra fuente de autorización.

Las solicitudes del coordinador se limitan a `solicitudes.coordinador_id`; compartir una carrera no permite consultar expedientes ajenos. Secretaría consulta el padrón y los expedientes iniciados por Secretaría de sus carreras activas asignadas; no tiene permisos de validación académica. El estudiante solo consulta sus propios expedientes. Un recurso ajeno responde 404. Los requisitos y las mallas institucionales siguen el alcance de las carreras asignadas.

Las transacciones y bloqueos de filas coordinan validación documental, resultados, estados y generación de archivos. Las claves foráneas y restricciones únicas son la última protección de integridad. Una cuenta con historial o referencias académicas se desactiva; no se elimina.

Los informes emitidos conservan su archivo y fecha. Generar de nuevo devuelve el PDF existente. El correo de seguimiento se encola después de confirmar la transacción y no sustituye el registro del historial.

Continúa con el [flujo académico](flujo-academico-automatico.md) para ver cómo se relacionan estos componentes.
