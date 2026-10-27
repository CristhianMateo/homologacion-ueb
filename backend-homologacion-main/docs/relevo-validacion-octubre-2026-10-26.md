# Relevo actualizado — rama feat/validacion-octubre

Fecha: 26 de octubre de 2026. Repositorio: `CristhianMateo/homologacion-ueb`.

Este documento resume el estado conjunto de los cambios posteriores a `d40f794`. Para la revisión más reciente prevalece [correcciones-revision-2026-10-26.md](correcciones-revision-2026-10-26.md), que detalla los 14 puntos, archivos y pruebas manuales. [cumplimiento-observaciones-2026-10-26.md](cumplimiento-observaciones-2026-10-26.md) y [implementacion-y-relevo-2026-10-25.md](implementacion-y-relevo-2026-10-25.md) conservan el contexto anterior; sus pendientes y decisiones deben leerse junto con este relevo.

Los cambios se entregan en `feat/validacion-octubre`. No se integraron a `main` ni se realizó un despliegue como parte de esta entrega. Las comprobaciones locales no acreditan todavía la conexión institucional de FirmaEC, recepción de correo real ni operación en servidor.

## Ya implementado

- Homologación y Reconocimiento separados por pantallas, permisos, requisitos y flujo. Homologación la inicia Secretaría. Reconocimiento lo inicia Coordinación, únicamente con estudios internos de la UEB y carreras asignadas al Coordinador; los nuevos reconocimientos no generan checklist documental.
- Padrón de estudiantes con carga masiva CSV y registro manual, vista previa, confirmación, identificación validada, carrera obligatoria, celular opcional, control de duplicados y ámbito por Coordinador. Facultad primero y carreras dependientes en los formularios de asignación y registro.
- `ciclo_academico` opcional como octava columna CSV, manteniendo archivos anteriores de siete columnas. Ciclos numéricos y cantidad configurable por carrera. Consulta por ciclo, búsqueda, asignación confirmada de ciclos desde la interfaz y continuación del reconocimiento activo sin duplicarlo. La reimportación no sobrescribe el ciclo de un estudiante existente.
- Documentos requeridos administrados desde ADM para Homologación. Coordinación revisa el checklist del expediente, con aprobación y observaciones guardadas conjuntamente. Los cambios de catálogo no reescriben las copias históricas de cada expediente.
- Secretaría agrupada en Homologación: Registrar solicitud; Recepción y seguimiento; Consejo, resoluciones y entrega. Se mantienen las rutas anteriores.
- Análisis con malla de origen a la izquierda y destino UEB a la derecha; selección de materias y tabla de correspondencia Origen / Destino. Se eliminó el selector de proporciones. El backend determina el grupo, admite hasta dos orígenes por destino, suma sus créditos e impide reutilizar materias. Homologación mantiene coincidencia mínima de 80 % y Reconocimiento mayor a 75 %, máximo 100 %.
- Cambio justificado y confirmado de procedimiento, con archivo de documentos anteriores y conservación del historial. Se bloquean cambios incompatibles con el origen o con actuaciones académicas definitivas.
- Rol Decano con ámbito por facultad, bandejas, borradores, devoluciones, resoluciones versionadas, remisiones, consultas e historial.
- Carga de plantillas DOCX institucionales por carrera, procedimiento y documento: informe, comparativa/Formato V y resolución. Incluye marcadores, previsualización PDF, validación administrativa, versiones y edición de apartados permitidos. Los formatos oficiales todavía deben ser proporcionados y aprobados por la institución.
- Firma electrónica integrada en código por dos vías: FirmaEC y firma directa de PDF con archivo `.p12/.pfx`. Hay reautenticación, autorización temporal vinculada a versión y documento, validación de identidad, evidencia e integridad. Una versión firmada no se edita directamente.
- FirmaEC: configuración protegida desde ADM, solicitud de firma, enlace al firmador y retorno autenticado en `POST /api/v1/firmaec/grabar_archivos_firmados`. Se cotejan el documento, la identidad y la firma criptográfica antes de aceptar el resultado. Las claves de servicio no se exponen en las respuestas administrativas.
- Invitaciones con enlace temporal y de uso único para establecer contraseña, recuperación y reenvío sin duplicar cuentas. Las cuentas nuevas no utilizan la cédula como contraseña inicial. Notificaciones internas y correo por cola, con registro del estado de entrega en `notification_delivery_logs`.
- Preparación de Docker/Compose para dependencias DOCX/PDF y motor Python. Esta preparación no equivale a una imagen construida o comprobada en el servidor.

## Flujo actual

**Homologación:** ADM configura oferta, asignaciones, documentos requeridos y plantillas → Secretaría selecciona facultad/carrera y estudiante del padrón, registra la solicitud y recibe documentos → remite a Coordinación → Coordinación revisa checklist y observaciones, compara mallas, genera y firma el informe → Secretaría recibe el informe, registra Consejo y prepara la resolución → remite al Decano de la facultad → el Decano firma o devuelve con motivo → Secretaría recibe y remite los documentos finales → Coordinación consulta/recibe y el estudiante accede al resultado conforme a la decisión registrada. Se conservan las etapas y el historial de entrega/cierre.

**Reconocimiento:** Coordinación carga o selecciona estudiante, confirma el ciclo y los estudios internos UEB, y elige una carrera autorizada → inicia directamente el análisis académico → compara mallas y guarda correspondencias → finaliza análisis, genera el informe con la plantilla válida y firma la versión → el estudiante consulta el resultado e informe. No pasa por recepción documental de Secretaría ni resolución del Decano.

## Pendientes para aceptación institucional

1. **Conectar y probar FirmaEC real.** Obtener del responsable de TIC de la UEB las URL del servicio y del componente API si corresponde, modalidad, nombre exacto del sistema registrado, entorno y claves autorizadas de envío/retorno. Introducir los secretos en ADM o en el entorno privado, nunca en Git. Habilitar HTTPS público para el retorno y registrar la integración en el servicio institucional. Probar firma de informe del Coordinador, firma de resolución del Decano, retorno, vencimiento, devoluciones y verificación de los PDF descargados con certificados de sus titulares. En la revisión local de esta entrega, FirmaEC sigue deshabilitado, faltan esos parámetros y la URL de retorno local no es HTTPS pública.
2. **Si se mantiene la firma directa `.p12/.pfx`, completar confianza por emisor.** Cadena de autoridades, revocaciones vigentes y compatibilidad del certificado institucional deben corresponder a su proveedor real. El soporte de campos de identificación no convierte una cadena desconocida en confiable. No se eliminó el cotejo de identidad ni se aceptan certificados ajenos. El caso de cadena Lazzate/eNext permanece sujeto a obtener sus autoridades y revocaciones públicas si se usa esta vía.
3. **Cargar y validar formatos oficiales.** Informe Técnico por carrera, comparativa/Formato V y resolución. Revisar membretes, márgenes, tablas, textos y marcadores en la vista previa. Los documentos o plantillas de práctica no deben presentarse como oficiales.
4. **Validar correo real.** El enlace de activación y las notificaciones ya están implementados; faltan pruebas de recepción institucional, spam, expiración/uso único y errores de transporte. Configurar remitente, transporte autorizado y worker de cola. La corrección local del host SMTP no se publica porque pertenece al `.env` privado.
5. **Comprobar en servidor.** Revisar respaldo, migraciones pendientes, dependencias PHP/Python, permisos de almacenamiento, persistencia de documentos/configuración de firma, HTTPS/proxy, worker y scheduler. Ejecutar ambos flujos con cada rol, controlar aislamiento por carrera/facultad y verificar descarga de documentos e historial. El despliegue continúa pendiente por decisión del usuario.
6. **Revisar ciclos y documentación técnica.** El CSV de 300 estudiantes de Contabilidad se conserva con las siete columnas compatibles y datos de prueba; no incluía ciclo. Los ciclos deben asignarse con datos correctos desde pantalla o mediante un CSV que incluya la columna opcional. Actualizar las guías/API/OpenAPI históricas para reflejar registro manual, documentos solo en ADM y comparación sin selector de proporciones.

## Base de datos y archivos

Se incluyen ocho migraciones nuevas acumuladas en este paquete, aunque la última revisión de 14 correcciones no necesitó otras migraciones:

| Migración | Efecto principal |
| --- | --- |
| `2026_10_26_144257_normalize_academic_cycles_and_preserve_legacy_values.php` | Ciclos numéricos y columnas de ciclo; conserva el valor anterior de las asignaturas. Incluye transformación de datos conocidos. |
| `2026_10_26_145034_archive_requirements_when_changing_procedure.php` | Archivo de documentos al cambiar de procedimiento. |
| `2026_10_26_145707_create_institutional_templates_table.php` | Tabla de plantillas institucionales. |
| `2026_10_26_145710_link_versioned_documents_to_requests.php` | Enlaces de documentos a solicitud y plantilla, versiones y estado pendiente de firma. |
| `2026_10_26_151547_create_notification_delivery_logs_table.php` | Registro de entrega de notificaciones. |
| `2026_10_26_151747_add_report_revision_guard_to_decanato.php` | Control de la revisión del informe en el circuito de Decanato. |
| `2026_10_26_152249_add_number_of_cycles_to_careers.php` | Cantidad de ciclos por carrera. |
| `2026_10_27_011459_create_firma_ec_requests_table.php` | Solicitudes temporales de firma FirmaEC. Se conserva el nombre original del archivo. |

GitHub contiene código, migraciones, pruebas y documentación. No transfiere la base local, cuentas actuales, archivos subidos, certificados personales ni configuración privada. Esos recursos deben mantenerse o transferirse por un procedimiento autorizado aparte. No usar `migrate:fresh` para actualizar una base con datos.

El CSV `contabilidad_300_estudiantes_coordinador.csv` tiene 300 registros de prueba y correos `.test`. `WorkflowPracticeSeeder` es una utilidad opcional limitada a local/testing; no se ejecuta como parte de descargar la rama ni sustituye los datos institucionales.

## Continuación por el compañero

En su copia del repositorio, con sus cambios locales guardados:

```sh
git fetch origin
git switch feat/validacion-octubre
git pull --ff-only origin feat/validacion-octubre
```

Si todavía no tiene la rama local, crear el seguimiento con `git switch --track origin/feat/validacion-octubre` después del fetch.

Después instalar las dependencias bloqueadas por Composer y el gestor del frontend. Para el motor de firma, crear un entorno virtual Python y usar `backend-homologacion-main/requirements-signing.txt`. Mantener su `.env` privado, revisar `php artisan migrate:status` y las ocho migraciones antes de aplicarlas a su propia base respaldada. Configurar `PDF_SIGNATURE_PYTHON` cuando el intérprete no esté en la ruta virtual predeterminada. No ejecutar seeders de demostración sobre una base institucional.

## Validación local disponible

- Suite completa del backend: **394 pruebas aprobadas y 3004 aserciones**.
- Frontend: **10 pruebas aprobadas**, comprobación TypeScript sin errores y compilación correcta.
- Navegador: **19 pruebas aprobadas**, con frontend local y API simulada.
- El motor de firma cuenta con pruebas criptográficas y certificados generados para pruebas; no acredita por sí solo la operación del servicio FirmaEC institucional.
- Formato PHP y revisión de espacios de Git completados.

Comandos de referencia: `php artisan test --compact` en backend; `npm.cmd test`, `node node_modules/typescript/bin/tsc --noEmit` y `npm.cmd run build` en frontend. Las pruebas de navegador usan Chrome/Edge y `UEB_TEST_FRONTEND_URL` apuntando al frontend local; PHPUnit utiliza la base aislada definida en `phpunit.xml`.
