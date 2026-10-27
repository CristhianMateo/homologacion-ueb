# Cumplimiento de observaciones OBS-01 a OBS-33

Fecha: 26 de octubre de 2026. Rama: `feat/validacion-octubre`. Base descargada: `d40f794`.

Actualización posterior: el usuario solicitó limpiar los datos locales para pruebas, conservando un Administrador. Esa limpieza y el estado actual de la base se documentan en [resumen-flujo-y-limpieza-2026-10-26.md](resumen-flujo-y-limpieza-2026-10-26.md). Las referencias siguientes a conservación de expedientes describen la implementación y las migraciones previas a dicha limpieza autorizada.

La solicitud de este trabajo prevalece sobre el relevo anterior: los nuevos Reconocimientos no crean checklist, aunque existan requisitos configurados anteriormente. Homologación conserva su revisión documental y el circuito de Secretaría y Decanato. Los expedientes históricos y sus archivos se conservan.

El usuario solicitó habilitar la carga de plantillas, en lugar de proporcionar los formatos institucionales. Se implementó su carga DOCX, previsualización, validación y versionado por carrera, procedimiento y documento. No se han cargado ni aprobado formatos oficiales en la base local como parte de esta entrega.

## 1. Estado por observación

“Completada” indica criterios funcionales comprobados localmente. “Parcial” identifica integración implementada cuya aceptación depende de formatos autorizados, certificados institucionales o correo real todavía no disponibles. Las pruebas de navegador usan API simulada; las pruebas HTTP de firma ejecutan criptografía real con certificados creados exclusivamente para pruebas.

| OBS | Estado | Criterios comprobados y pendientes |
| --- | --- | --- |
| 01 | Parcial | Invitación automática, enlace temporal, token almacenado con hash, uso único, revocación al reenviar, establecimiento de contraseña, inicio de sesión y aviso ante error de envío. No se usa la identificación como contraseña de cuentas nuevas. Falta comprobar recepción con SMTP real. |
| 02 | Completada | Ciclos numéricos en base, API, formularios y mallas; cantidad configurable por carrera; bloqueo de ciclos fuera de rango y de reducción que afecte datos. Se conserva `nivel_ciclo_anterior`. Los períodos en años se conservan y no se convierten en ciclos. |
| 03 | Completada | Carrera obligatoria en la plantilla actual, resolución por nombre existente, asociación correcta, errores por fila y ámbito de carreras del Coordinador. Se conserva compatibilidad explícita con clientes anteriores que proporcionan `carrera_id`. |
| 04 | Completada | Celular vacío permitido y almacenado como nulo; diez dígitos si se proporciona; edición posterior desde el padrón, con confirmación y permisos. |
| 05 | Completada | Búsqueda por identificación y apellidos completos o parciales; nombres, carrera y ciclo; ámbito del Coordinador. Se puede continuar un Reconocimiento activo sin crear otro expediente. |
| 06 | Completada | Importación disponible para Administrador y Coordinador, validación, duplicados, vista previa, confirmación, resumen, errores y selección posterior desde el padrón. |
| 07 | Completada | Entradas independientes Homologación y Reconocimiento; el segundo omite checklist y funciones administrativas. |
| 08 | Completada | Cambio con selección de procedimiento, motivo, advertencia y confirmación; nueva Secretaría autorizada si corresponde; archivo de requisitos previos. Bloqueo ante actuaciones académicas, documentos definitivos o estados concluidos. |
| 09 | Parcial | Recorrido HTTP completo: informe, firmas de Coordinador y Decano, recepción, Consejo, resolución, devolución y remisión final, con permisos e historial. Falta aceptación con formatos y certificados institucionales y entorno real. |
| 10 | Completada | Selección desde padrón, búsqueda, recuperación de datos y comienzo directo del análisis de Reconocimiento, sin duplicar cuentas ni expedientes. |
| 11 | Completada | Los nuevos Reconocimientos omiten requisitos documentales, incluidos los configurados por Coordinación. Checklist oculto en las pantallas de Coordinador y Estudiante para este procedimiento. |
| 12 | Completada | Tarjetas de procedimiento con selección exclusiva, apariencia activa y campos correspondientes; se respeta qué rol puede iniciar cada procedimiento. |
| 13 | Completada | Checklist conjunto, revisión individual preparada localmente, guardado único transaccional, observaciones y confirmación. Se rechazan documentos ajenos y listas incompletas. |
| 14 | Parcial | Informe DOCX por carrera y procedimiento, datos automáticos, apartados editables, borradores y vista previa PDF. Falta que Administración cargue y valide los formatos oficiales. |
| 15 | Parcial | Firma PAdES integrada con PKCS#12, reautenticación, autorización temporal de versión, identidad, cadena de confianza, vigencia, revocación, integridad y evidencia. Probada criptográficamente y por HTTP con certificados de prueba. Falta configuración y aceptación con certificados institucionales; permanece deshabilitada mientras falte. |
| 16 | Completada | Envío electrónico del informe firmado, comprobación de integridad y firmante, registro de fecha y responsable y aparición en Secretaría. |
| 17 | Completada | Bandeja, consulta previa, confirmación electrónica idempotente, historial y avisos al Coordinador y Estudiante. Correo por cola; transporte real pendiente según OBS-01. |
| 18 | Parcial | Resolución desde Secretaría, datos del expediente y Consejo, textos autorizados, borrador versionado y PDF. Falta cargar y validar el formato institucional de resolución. |
| 19 | Completada | Edición de textos autorizados, preservación de estructura de plantilla, guardado y vista previa. Una versión firmada no admite cambios directos; la rectificación crea otra versión. |
| 20 | Completada | Remisión del informe firmado y resolución al Decano autorizado de la facultad, bandeja, fecha, usuario e historial. |
| 21 | Completada | Rol Decano, creación y asignación de facultades por Administración, autenticación, consulta, devolución y opción de firma sujeta a configuración válida. |
| 22 | Parcial | Firma de resolución integrada y comprobada con certificados de prueba, devolución con motivo, autorización de versión, integridad, evidencia e inmutabilidad. No se persisten la contraseña ni la clave privada. Falta aceptación del certificado institucional y su confianza/revocación. |
| 23 | Completada | Resolución firmada disponible automáticamente en Secretaría, estado, aviso, conservación del archivo firmado y posibilidad de remisión. |
| 24 | Completada | Remisión final de ambos documentos, bloqueo de resolución sin firma o provisional, historial, aviso al Coordinador y consulta/descarga autorizada. |
| 25 | Completada | Aviso oficial al estudiante únicamente al remitir con decisión del Consejo registrada. Mensaje de aprobación exacto cuando procede; rechazo o devolución según la decisión real. No se comunica una aprobación solo por terminar el análisis. |
| 26 | Completada | Selección de malla de origen del estudiante y destino de su carrera, asignaturas vinculadas y comprobaciones de ámbito, créditos y pertenencia. Ambos procedimientos utilizan el mismo control académico. |
| 27 | Completada | Panel de ciclos a la izquierda, estudiantes filtrados por ciclo, opción para ciclo sin confirmar, selección y continuación de expediente activo o inicio desde padrón. Después se muestran las mallas y comparación correspondientes. |
| 28 | Completada | Modalidad una por una, persistencia de origen/destino y resultado, créditos e incorporación a comparativa e informe. |
| 29 | Completada | Modalidad dos por una, relación conjunta persistida, suma de créditos de origen y destino contado una sola vez. Se impide reutilizar materias o añadir un tercer origen. |
| 30 | Parcial | Botón Ver comparativa, tabla actualizada de equivalencias 1:1 y 2:1 y PDF en vivo desde la plantilla Formato V validada. Falta cargar y validar ese formato oficial; sin él se informa el motivo y se conserva la tabla de trabajo. |
| 31 | Parcial | Carga DOCX de informe, resolución y comparativa, por carrera/procedimiento, marcadores, previsualización y validación expresa, con versiones. Falta incorporar y revisar visualmente las plantillas oficiales. |
| 32 | Completada | Borradores y versiones firmadas separados, hashes y archivos inmutables, historial y correcciones mediante nuevas versiones. El nuevo documento requiere otra firma; se bloquea entregar al estudiante la nueva versión sin verificar. |
| 33 | Completada | Navegación y permisos de los cinco roles, pasos y botones explícitos, mensajes, confirmaciones para cambios de trámite, importación, versiones, firma, recepción y remisión. Comprobación de escritorio/móvil y recorridos de navegador. |

Resultado: **25 completadas y 8 parciales de aceptación externa**. No se declara acreditado SMTP, certificado institucional, formato oficial ni funcionamiento en servidor mediante una prueba local.

## 2. Decisiones técnicas

- Las cuentas nuevas reciben una contraseña aleatoria inaccesible como credencial inicial y un enlace del broker de contraseñas de Laravel. El token caduca en 60 minutos según la configuración actual y se consume al establecer la contraseña. Las cuentas históricas y las cuentas reservadas de desarrollo conservan su compatibilidad.
- La migración numérica conserva el valor original de las asignaturas y separa el ciclo del período académico histórico. Cada carrera configura entre 1 y 10 ciclos, sin retirar ciclos utilizados.
- Los cambios de procedimiento archivan los documentos anteriores, conservando observaciones, archivos y referencias. No convierten automáticamente expedientes con actuaciones académicas definitivas.
- Se utilizan PHPWord 1.4 y Dompdf 3.1 para procesar DOCX y generar PDF. La vista previa debe revisarse antes de validar: la conversión PDF puede diferir del diseño de Word en formatos complejos. Se rechazan macros, elementos incrustados, entidades XML, vínculos externos y archivos excesivos.
- La plantilla validada y su versión quedan asociadas al documento generado. Actualizar una plantilla no reescribe documentos históricos. Se conserva el PDF histórico antes de elaborar una nueva versión institucional.
- La firma usa pyHanko 0.36 con PKCS#12 y PAdES, sin abrir aplicaciones externas. El certificado cifrado y su contraseña se usan durante la operación; no se archivan claves privadas ni contraseñas. El proceso recibe secretos por entrada estándar, no mediante argumentos de consola.
- La identidad se comprueba contra el identificador del titular del certificado (`serialNumber`), aceptando el identificador exacto o el prefijo `IDCEC`. No se acredita identidad solo por nombre o correo. Otros esquemas de identificación de un emisor requieren adaptar expresamente esa correspondencia.
- Las autoridades y CRL las configura el administrador mediante archivos privados. La validación no consulta URLs aportadas por certificados. Una CRL ausente, vencida o con revocación impide firmar. Se deben mantener actualizadas las CRL del emisor y de las autoridades intermedias correspondientes.
- La evidencia distingue la fecha declarada por el firmante de la fecha de verificación del servidor. No se integra un sello de tiempo acreditado ni se promete validación a largo plazo con TSA. No se integra FirmaEC ni un token USB: si se exige ese mecanismo, se necesita otro adaptador.
- Los correos de actividad usan cola, tres intentos y espera progresiva. `notification_delivery_logs` distingue transporte simulado, aceptado por transporte y fallo definitivo. Aceptación SMTP no significa recepción en la bandeja del destinatario.
- Se corrigieron los avisos de seguridad detectados en `league/commonmark` y `symfony/http-foundation`, dentro de versiones compatibles.
- Se preparó la imagen Docker para GD, DOCX/PDF y el motor Python. No se construyó ni desplegó una imagen en un servidor en este trabajo. La cancelación de despliegue del usuario permanece vigente.

## 3. Uso de la carga de plantillas

1. Administración → Plantillas institucionales.
2. Elegir carrera, procedimiento y documento: informe, Formato V/comparativa o resolución.
3. Cargar un DOCX autorizado de hasta 5 MB con los marcadores indicados en la pantalla, por ejemplo `${estudiante}`, `${cedula}`, `${carrera}` y `${conclusiones}`.
4. Para comparativas, incluir `${fila}`, `${origen}`, `${destino}` y las demás columnas en una misma fila de una tabla. Esa fila se replica por equivalencia; dos orígenes se presentan juntos.
5. Previsualizar el PDF con datos de ejemplo. Revisar márgenes, encabezados, imágenes, textos y tablas.
6. Registrar la referencia de autorización y confirmar la validación institucional. Antes de esa validación, la plantilla no puede utilizarse para generar un documento oficial.
7. Coordinación selecciona la plantilla, completa textos, confirma una nueva versión, previsualiza y firma. Secretaría realiza lo equivalente para la resolución, después de registrar el Consejo.

La firma y la remisión final se bloquean si faltan condiciones reales. No existe una opción pública para marcar un documento como firmado ni convertir una plantilla provisional en oficial mediante una bandera del navegador.

## 4. Comandos y configuración

Los comandos siguientes son para otra copia local de esta rama. En esta copia ya se ejecutaron las migraciones y seeders indicados en la verificación final.

Desde `backend-homologacion-main`:

```powershell
composer install --no-interaction
uv venv .venv-signing --python 3.13
uv pip install --python .venv-signing/Scripts/python.exe -r requirements-signing.txt
php artisan config:clear --no-interaction
php artisan migrate --no-interaction
php artisan db:seed --no-interaction
php artisan test --compact
.venv-signing/Scripts/python.exe -m unittest discover -s tests/Signing -v
php vendor/bin/pint --dirty --format agent
```

La base PostgreSQL de pruebas debe ser exclusivamente `homologacion_ueb_test`, como establece `phpunit.xml`. No ejecutar pruebas con refresco de tablas sobre una base publicada.

Desde `frontend-homologacion-ueb-main`:

```powershell
npm.cmd install
node node_modules/typescript/bin/tsc --noEmit
npm.cmd test
npm.cmd run build
```

Para los recorridos de navegador, iniciar el frontend en una terminal y ejecutar las pruebas en otra:

```powershell
npm.cmd run start -- --hostname 127.0.0.1 --port 3100
$env:UEB_TEST_FRONTEND_URL='http://127.0.0.1:3100'
npm.cmd run test:browser
```

Para habilitar firmas después de disponer de confianza institucional, configurar en `.env` rutas reales privadas y aplicar `config:clear`:

```dotenv
PDF_SIGNATURE_ENABLED=true
PDF_SIGNATURE_TRUST_ROOTS=C:/RUTA_PRIVADA/autoridades.pem
PDF_SIGNATURE_CRLS=C:/RUTA_PRIVADA/revocaciones.pem
WORKFLOW_MAIL_NOTIFICATIONS=true
```

`PDF_SIGNATURE_PYTHON` es opcional en local: se resuelve al entorno `.venv-signing`. En la imagen preparada se establece `/opt/pdf-signing/bin/python`. Las rutas de confianza y CRL dentro de un contenedor deben existir allí; no son las rutas de Windows.

Para correo, conservar `APP_KEY` y completar el transporte existente: `MAIL_MAILER=smtp`, `MAIL_SCHEME`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` y `FRONTEND_URL`. Mantener secretos fuera de Git. El worker debe procesar las notificaciones; por ejemplo, en local:

```powershell
php artisan queue:work --tries=3 --timeout=60 --no-interaction
php artisan queue:failed --no-interaction
```

No se ejecutaron trabajos históricos de correo indiscriminadamente ni se enviaron mensajes a destinatarios reales como prueba. Revisar antes de reintentar trabajos fallidos. El acceso inicial informa al creador cuando falla el envío.

## 5. Verificación final

- Backend: **346 pruebas aprobadas, 2.559 aserciones**, sin fallos. Ejecución completa con PostgreSQL de pruebas separado de la base de trabajo.
- Motor de firma: **10 pruebas criptográficas aprobadas**, incluidos certificado revocado, vencido, emisor no confiable, identidad incorrecta, contraseña incorrecta, CRL vencida y manipulación del PDF.
- Frontend: **10 pruebas unitarias y 6 recorridos de navegador aprobados**. TypeScript y compilación de producción correctos. Los recorridos incluyen carga, vista previa y validación de plantillas, versiones, firma, ciclos, continuidad del expediente, checklist, importaciones y navegación en escritorio/móvil. Las respuestas de API del navegador son simuladas; la firma criptográfica se comprueba además mediante pruebas HTTP reales del backend.
- Formato PHP: Pint aprobado. `git diff --check` sin errores de espacios.
- Las **7 migraciones nuevas están aplicadas en la base local**; no quedan migraciones pendientes. Se comprobaron las 13 asignaturas existentes con ciclo numérico y su valor original conservado.
- Seeders ejecutados: roles, tipos, estados y procesos. El seeder de administrador omitió crear credenciales al no existir las variables `INITIAL_ADMIN_*`; las cuentas existentes se conservaron.
- Respaldo previo a la última tanda de migraciones: `C:\Users\Edgar\AppData\Local\Temp\homologacion-ueb-previo-obs-final-20261026-105144`. Contiene base, documentos, clave de aplicación y manifiesto; se verificaron sus hashes. Mantenerlo privado y conservar la clave junto al respaldo para una restauración.
- No se cargaron plantillas oficiales ni se habilitó la firma institucional en la configuración local. Los certificados y formatos empleados por las pruebas son sintéticos y no se incorporan como configuración institucional.
- Pendiente externo: carga y aprobación de formatos oficiales, confianza y CRL de certificados institucionales, recepción con SMTP real y aceptación en servidor. **No se realizó despliegue ni push**, conforme a la instrucción del usuario.

## 6. Inventario de archivos

El inventario siguiente corresponde a las modificaciones locales de esta implementación, posteriores al commit base, e incluye pruebas y configuración.

<!-- INVENTARIO -->

Total: **38 archivos creados y 75 modificados**.

### Archivos creados

- `backend-homologacion-main/app/Http/Controllers/Api/AcademicDocumentController.php`
- `backend-homologacion-main/app/Http/Controllers/Api/Admin/InstitutionalTemplateController.php`
- `backend-homologacion-main/app/Http/Controllers/Api/DocumentSignatureController.php`
- `backend-homologacion-main/app/Http/Controllers/Api/ProcedureChangeController.php`
- `backend-homologacion-main/app/Models/InstitutionalTemplate.php`
- `backend-homologacion-main/app/Notifications/AccountActivationNotification.php`
- `backend-homologacion-main/app/Services/AcademicDocumentService.php`
- `backend-homologacion-main/app/Services/InstitutionalTemplateService.php`
- `backend-homologacion-main/app/Services/ProcedureChangeService.php`
- `backend-homologacion-main/app/Services/PyHankoSignedPdfVerifier.php`
- `backend-homologacion-main/config/signatures.php`
- `backend-homologacion-main/database/migrations/2026_10_26_144257_normalize_academic_cycles_and_preserve_legacy_values.php`
- `backend-homologacion-main/database/migrations/2026_10_26_145034_archive_requirements_when_changing_procedure.php`
- `backend-homologacion-main/database/migrations/2026_10_26_145707_create_institutional_templates_table.php`
- `backend-homologacion-main/database/migrations/2026_10_26_145710_link_versioned_documents_to_requests.php`
- `backend-homologacion-main/database/migrations/2026_10_26_151547_create_notification_delivery_logs_table.php`
- `backend-homologacion-main/database/migrations/2026_10_26_151747_add_report_revision_guard_to_decanato.php`
- `backend-homologacion-main/database/migrations/2026_10_26_152249_add_number_of_cycles_to_careers.php`
- `backend-homologacion-main/docs/cumplimiento-observaciones-2026-10-26.md`
- `backend-homologacion-main/requirements-signing.txt`
- `backend-homologacion-main/resources/signing/pdf_signing.py`
- `backend-homologacion-main/resources/views/mail/account-activation.blade.php`
- `backend-homologacion-main/tests/CreatesInstitutionalTemplates.php`
- `backend-homologacion-main/tests/Feature/AccountActivationTest.php`
- `backend-homologacion-main/tests/Feature/DocumentSignatureTest.php`
- `backend-homologacion-main/tests/Feature/InstitutionalTemplateTest.php`
- `backend-homologacion-main/tests/Feature/NumericAcademicCyclesTest.php`
- `backend-homologacion-main/tests/Feature/ProcedureChangeTest.php`
- `backend-homologacion-main/tests/Feature/WorkflowNotificationsTest.php`
- `backend-homologacion-main/tests/Signing/create_fixture.py`
- `backend-homologacion-main/tests/Signing/test_pdf_signing.py`
- `frontend-homologacion-ueb-main/components/app/document-signature.tsx`
- `frontend-homologacion-ueb-main/lib/browser-harness.mjs`
- `frontend-homologacion-ueb-main/lib/institutional-documents.browser.mjs`
- `frontend-homologacion-ueb-main/views/admin/institutional-templates.tsx`
- `frontend-homologacion-ueb-main/views/coordinator/academic-documents.tsx`
- `frontend-homologacion-ueb-main/views/coordinator/procedure-change.tsx`
- `frontend-homologacion-ueb-main/views/coordinator/recognition-cycles.tsx`

### Archivos modificados

- `backend-homologacion-main/.dockerignore`
- `backend-homologacion-main/.env.example`
- `backend-homologacion-main/.gitignore`
- `backend-homologacion-main/Dockerfile`
- `backend-homologacion-main/app/AcademicLevel.php`
- `backend-homologacion-main/app/Http/Controllers/Api/Admin/StudentImportController.php`
- `backend-homologacion-main/app/Http/Controllers/Api/Admin/UserController.php`
- `backend-homologacion-main/app/Http/Controllers/Api/Coordinator/CatalogController.php`
- `backend-homologacion-main/app/Http/Controllers/Api/Coordinator/StudentController.php`
- `backend-homologacion-main/app/Http/Controllers/Api/Coordinator/SubjectImportController.php`
- `backend-homologacion-main/app/Http/Controllers/Api/Decanato/WorkflowController.php`
- `backend-homologacion-main/app/Http/Controllers/Api/Student/ResolutionController.php`
- `backend-homologacion-main/app/Http/Requests/Api/Admin/SaveCatalogRequest.php`
- `backend-homologacion-main/app/Http/Requests/Api/Coordinator/StoreSubjectRequest.php`
- `backend-homologacion-main/app/Http/Requests/Api/Coordinator/UpdateSubjectRequest.php`
- `backend-homologacion-main/app/Http/Requests/Api/Decanato/WorkflowActionRequest.php`
- `backend-homologacion-main/app/Http/Resources/Api/CareerResource.php`
- `backend-homologacion-main/app/Http/Resources/Api/CatalogEntryResource.php`
- `backend-homologacion-main/app/Http/Resources/Api/SolicitudResource.php`
- `backend-homologacion-main/app/Models/AntecedenteAcademico.php`
- `backend-homologacion-main/app/Models/AsignaturaCredito.php`
- `backend-homologacion-main/app/Models/Carrera.php`
- `backend-homologacion-main/app/Models/ExpedienteDocumento.php`
- `backend-homologacion-main/app/Models/Solicitud.php`
- `backend-homologacion-main/app/Models/SolicitudDocumento.php`
- `backend-homologacion-main/app/Models/StudentRegister.php`
- `backend-homologacion-main/app/Models/User.php`
- `backend-homologacion-main/app/Notifications/SolicitudActivityNotification.php`
- `backend-homologacion-main/app/Observers/StudentActivityObserver.php`
- `backend-homologacion-main/app/Providers/AppServiceProvider.php`
- `backend-homologacion-main/app/Services/DecanatoWorkflowService.php`
- `backend-homologacion-main/app/Services/StudentIntakeService.php`
- `backend-homologacion-main/app/Services/StudentSolicitudService.php`
- `backend-homologacion-main/app/Services/TechnicalReportService.php`
- `backend-homologacion-main/app/Services/UserService.php`
- `backend-homologacion-main/bootstrap/app.php`
- `backend-homologacion-main/composer.json`
- `backend-homologacion-main/composer.lock`
- `backend-homologacion-main/config/notifications.php`
- `backend-homologacion-main/routes/api.php`
- `backend-homologacion-main/tests/Feature/Admin/CoordinatorCareerTest.php`
- `backend-homologacion-main/tests/Feature/Admin/UserManagementTest.php`
- `backend-homologacion-main/tests/Feature/AutomaticAcademicWorkflowTest.php`
- `backend-homologacion-main/tests/Feature/Coordinator/TechnicalReportTest.php`
- `backend-homologacion-main/tests/Feature/CoordinatorRequirementsTest.php`
- `backend-homologacion-main/tests/Feature/CoordinatorStudentOriginTest.php`
- `backend-homologacion-main/tests/Feature/EmailCredentialsTest.php`
- `backend-homologacion-main/tests/Feature/EndToEndHomologacionTest.php`
- `backend-homologacion-main/tests/Feature/ForcedPasswordFlowTest.php`
- `backend-homologacion-main/tests/Feature/HomologacionDomainTest.php`
- `backend-homologacion-main/tests/Feature/PresentialManagementTest.php`
- `backend-homologacion-main/tests/Feature/ProcessSeparationTest.php`
- `backend-homologacion-main/tests/Feature/RequirementCompletionTest.php`
- `backend-homologacion-main/tests/Feature/Student/SolicitudWorkflowTest.php`
- `backend-homologacion-main/tests/Feature/Student/StudentWorkflowTestCase.php`
- `backend-homologacion-main/tests/Feature/StudentImportTest.php`
- `compose.production.yml`
- `frontend-homologacion-ueb-main/app/globals.css`
- `frontend-homologacion-ueb-main/app/page.tsx`
- `frontend-homologacion-ueb-main/components/app/shell.tsx`
- `frontend-homologacion-ueb-main/lib/format.ts`
- `frontend-homologacion-ueb-main/lib/secretary.browser.mjs`
- `frontend-homologacion-ueb-main/lib/workflow-navigation.browser.mjs`
- `frontend-homologacion-ueb-main/package.json`
- `frontend-homologacion-ueb-main/views/admin/catalogos.tsx`
- `frontend-homologacion-ueb-main/views/admin/importar-estudiantes.tsx`
- `frontend-homologacion-ueb-main/views/admin/usuarios.tsx`
- `frontend-homologacion-ueb-main/views/coordinator/catalogo.ts`
- `frontend-homologacion-ueb-main/views/coordinator/mallas.tsx`
- `frontend-homologacion-ueb-main/views/coordinator/solicitud-detalle.tsx`
- `frontend-homologacion-ueb-main/views/decanato.tsx`
- `frontend-homologacion-ueb-main/views/secretary/workflow.tsx`
- `frontend-homologacion-ueb-main/views/shared.tsx`
- `frontend-homologacion-ueb-main/views/student/notificaciones.tsx`
- `frontend-homologacion-ueb-main/views/student/solicitud-detalle.tsx`
