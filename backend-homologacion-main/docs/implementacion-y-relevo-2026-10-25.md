# Implementación y relevo entre los dos desarrolladores

Fecha de referencia: 25 de octubre de 2026. Rama de trabajo: `feat/validacion-octubre`.

Este documento distingue cambios implementados de trabajo pendiente. No certifica que las 33 observaciones estén terminadas ni que los cambios estén desplegados. La documentación anterior describe el flujo publicado antes de esta revisión; para el nuevo alcance prevalecen los acuerdos siguientes.

## 1. Acuerdos confirmados

- Base del trabajo: las 33 observaciones de `CAMBIOS Y MEJORAS PROYECTO.docx`, junto con el correo del coordinador y sus aclaraciones posteriores.
- El rol existente de Secretaría pasa funcionalmente a Secretaría del Decanato. No se necesita una segunda secretaría independiente.
- Secretaría del Decanato inicia Homologación seleccionando un estudiante previamente importado.
- Reconocimiento lo inicia y gestiona el Coordinador, sin Secretaría ni Decano. Por aclaración posterior del usuario, el Coordinador define sus requisitos; no se aplicarán automáticamente los requisitos precargados de Homologación. Esto actualiza la indicación inicial de que Reconocimiento no tendría requisitos.
- Administrador y Coordinador importan estudiantes. Carrera debe figurar en el CSV; celular es opcional. El Coordinador solo puede trabajar con sus carreras asignadas.
- Homologación utiliza coincidencia mínima **inclusiva del 80 %**. El porcentaje específico de Reconocimiento todavía necesita ratificación.
- Las equivalencias admiten una asignatura de origen por una de destino, o dos asignaturas de origen por una de destino. No duplicar créditos ni reutilizar materias.
- Los dos DOCX recibidos son referencias iniciales para informes técnicos. Sus variantes por carrera se incorporarán cuando se entreguen.
- La resolución tendrá inicialmente una plantilla provisional, expresamente identificada y pendiente de validación institucional.
- Secretaría registrará la decisión oficial del Consejo Directivo, fecha y referencia documental. Registrar la decisión no equivale a decidir académicamente. El Decano revisará y firmará la resolución.
- No comunicar aprobaciones sin decisión oficial registrada. La generación de un informe no equivale a aprobación del Consejo.
- Completar textos autorizados, previsualizar, tramitar envíos y recepciones dentro de la plataforma. La firma debe ser criptográfica y verificable; una imagen de firma no cumple este requisito.
- FirmaEC es la opción mencionada, pero su método de integración y los certificados de prueba siguen pendientes. No declarar una firma como válida sin verificarla.
- Catálogos institucionales precargados mediante seeders. Solo Administración los modifica; los demás roles consultan la información que necesitan.

## 2. Cambios implementados en este primer paquete

### Carga masiva y consulta del padrón

- Administración conserva sus endpoints; Coordinación dispone de endpoints equivalentes con control de acceso por carrera.
- Nueva plantilla con siete columnas, en este orden:

```csv
tipo_identificacion,cedula,nombres,apellidos,email,numero_celular,carrera
pasaporte,PRUEBA001,Ana,Perez,ana@example.test,,NOMBRE EXACTO DE LA CARRERA
```

- Se permite dejar vacía la celda de celular. Si se informa, debe contener diez dígitos.
- Carrera se resuelve por nombre completo, ignorando mayúsculas y espacios al principio y al final. No se elige una carrera arbitrariamente si hay nombres duplicados; esa fila se rechaza.
- Un archivo puede contener varias carreras. El Coordinador solo puede importar filas de carreras asignadas a su cuenta.
- Se conserva vista previa, confirmación explícita, resultados por fila, descarga de errores y confirmación idempotente.
- Los registros existentes no se sobrescriben. Identificaciones o correos en conflicto se rechazan.
- Al confirmar se revalidan datos, disponibilidad y asignación de carrera. Retirar permisos después de la vista previa impide importar esas filas.
- La importación no crea cuentas, solicitudes ni envía correos. Esas acciones pertenecen al inicio posterior del trámite.
- El listado de Coordinación filtra por sus carreras; permite buscar por nombres, apellidos, identificación o correo e incluye el nombre de carrera.
- Compatibilidad transitoria: el servicio acepta el CSV anterior de seis columnas únicamente si el cliente proporciona `carrera_id`. La interfaz y la plantilla nuevas siempre utilizan la columna `carrera`.

### Checklist en una operación

- La interfaz prepara los resultados localmente; marcar una casilla no escribe inmediatamente ni avanza el expediente.
- La selección masiva conserva los observados para no aprobarlos accidentalmente.
- Se guarda el checklist completo con sus observaciones mediante una operación transaccional y confirmación explícita.
- No se admiten documentos de otro expediente, identificadores repetidos o checklist incompleto.
- Si todos los obligatorios quedan aprobados, el flujo existente habilita el análisis académico después del guardado.
- Se conservan los endpoints individuales anteriores por compatibilidad. Los clientes nuevos deben usar el endpoint conjunto.

### Comparación académica

- Homologación acepta exactamente 80 % y rechaza valores menores al crear, actualizar y finalizar equivalencias.
- Reconocimiento conserva provisionalmente el criterio anterior, estrictamente superior a 75 %, hasta que la institución indique su regla. No presentar ese criterio provisional como validación institucional nueva.
- El servidor informa al frontend el mínimo y si es inclusivo, evitando que la pantalla imponga una regla diferente.
- Se limitan las nuevas equivalencias a uno o dos orígenes en validación HTTP, servicio y selección de interfaz.
- El cálculo continúa comprobando créditos suficientes, materias autorizadas, mallas del estudiante/carrera y ausencia de doble reconocimiento.
- El resultado guarda una instantánea del criterio utilizado. El PDF existente refleja ese mínimo; su nueva plantilla institucional completa sigue pendiente.
- No se modifican ni regeneran automáticamente informes históricos ya emitidos.

### Segundo paquete: separación operativa de procedimientos

- `StudentIntakeService` centraliza el inicio desde el padrón y conserva transacciones, asociación al estudiante e historial de apertura.
- Solo Secretaría del Decanato puede iniciar nuevas Homologaciones. Solo el Coordinador puede iniciar Reconocimiento; debe seleccionar su propia coordinación y una carrera asignada.
- El catálogo de inicio de Secretaría contiene únicamente Homologación; el de inicio de Coordinación únicamente Reconocimiento. El servidor impide alterar el procedimiento para saltarse esta restricción.
- Reconocimiento copia exclusivamente requisitos activos de su carrera con `origen_configuracion=coordinador`. Los globales o configurados por Administración se ignoran en las solicitudes nuevas de este proceso.
- El Coordinador configura requisitos por carrera y trámite con la pantalla existente. La solicitud guarda una copia de nombre, descripción y obligatoriedad para conservar su historia. Si en el futuro se requieren listas distintas por estudiante, falta añadir la edición específica por expediente.
- Si Reconocimiento no tiene requisitos obligatorios configurados, inicia en `en_proceso`. Si tiene obligatorios propios, inicia en `en_revision` y usa el guardado conjunto del checklist.
- Homologación conserva la exigencia de requisitos obligatorios y comienza en `en_recepcion` por Secretaría.
- Administración ya no puede copiar ni asignar la biblioteca precargada a Reconocimiento. Los registros históricos no se eliminan ni se reasignan automáticamente.
- La navegación de Coordinación separa los listados Homologación y Reconocimiento, filtra por procedimiento y ofrece iniciar Reconocimiento seleccionando del padrón. La entrada de alta individual se retira del panel principal de estudiantes; la edición de cuentas existentes permanece.
- Los endpoints antiguos de alta individual de Coordinación siguen por compatibilidad y ahora rechazan Homologación. Su retirada definitiva queda pendiente; el recorrido recomendado siempre usa el padrón.
- Reconocimiento rechaza transiciones nuevas a Consejo, entrega por Secretaría o cierre administrativo. Los historiales previos se conservan; no se migran expedientes antiguos de oficio.
- El nombre técnico de rol sigue siendo `secretaria` para no romper sus asignaciones; la interfaz lo presenta como Secretaría del Decanato.
- El final actual de Reconocimiento conserva la generación del informe y estado `terminado`. La nueva firma, notificación y cierre definitivo deben integrarse antes de validar ese circuito como completo.

## 3. Contrato HTTP disponible

Todas las rutas parten de `/api/v1`, requieren autenticación, cuenta activa y contraseña cambiada.

| Método y ruta | Permiso | Resultado |
| --- | --- | --- |
| `GET /admin/student-register/template` | Administrador | CSV con Carrera y celular opcional |
| `GET /coordinator/student-register/template` | Coordinador | Misma plantilla |
| `POST /admin/student-imports/preview` | Administrador | Multipart `archivo`; crea vista previa, HTTP 201 |
| `POST /coordinator/student-imports/preview` | Coordinador | Vista previa con validación de carreras asignadas |
| `POST /{admin o coordinator}/student-imports/{id}/confirm` | Propietario del lote y rol permitido | Guarda filas válidas y devuelve conteos |
| `GET /{admin o coordinator}/student-imports/{id}/errors` | Propietario del lote | CSV de errores |
| `GET /{admin o coordinator}/student-register?search=...&page=1` | Según rol | Padrón paginado; Coordinador ve sus carreras |
| `GET /coordinator/student-register/catalog` | Coordinador | Carreras propias, coordinaciones y procedimiento de Reconocimiento |
| `POST /coordinator/student-register/solicitudes` | Coordinador | Inicio de Reconocimiento desde `registro_id`; HTTP 201 |
| `PUT /coordinator/solicitudes/{id}/documents/checklist` | Coordinador responsable | Guarda revisión conjunta |

Ejemplo del checklist:

```json
{
  "documentos": [
    {"id": 10, "estado": "aprobado"},
    {"id": 11, "estado": "observado", "observacion": "Falta la certificación correspondiente"}
  ]
}
```

Debe enviarse un resultado por cada documento del expediente. Estados admitidos: `presentado`, `aprobado`, `observado`; observado exige motivo. El servidor responde 422 ante datos inválidos, 404 ante acceso a expedientes ajenos y 409 ante una etapa que no permite revisión.

El recurso de solicitud añade:

```json
{"criterio_coincidencia": {"minimo": 80, "inclusivo": true}}
```

Este valor corresponde al procedimiento de esa solicitud. No reutilizar el de Homologación para Reconocimiento.

## 4. Archivos principales

| Área | Archivos |
| --- | --- |
| Importación | `app/Services/StudentImportService.php`, `app/Http/Controllers/Api/Admin/StudentImportController.php`, `app/Http/Requests/Api/Admin/ImportStudentsRequest.php` |
| Padrón e inicio | `app/Models/StudentRegister.php`, `app/Services/StudentIntakeService.php`, `app/Http/Controllers/Api/Coordinator/StudentRegisterController.php` |
| Checklist | `app/Services/CoordinatorDocumentService.php`, `app/Http/Requests/Api/Coordinator/SaveChecklistRequest.php`, `app/Http/Controllers/Api/Coordinator/DocumentController.php` |
| Criterios académicos | `app/Models/Solicitud.php`, `app/Services/AcademicAnalysisService.php`, `config/homologacion.php`, `app/Http/Resources/Api/SolicitudResource.php` |
| Equivalencias | `app/Http/Requests/Api/Coordinator/StoreComparisonRequest.php`, `UpdateComparisonRequest.php` |
| PDF anterior | `app/Services/AcademicReportPdf.php`; solo ajuste del criterio, no sustituye la tarea de nuevas plantillas |
| Rutas | `routes/api.php` |
| Frontend | `views/admin/importar-estudiantes.tsx`, `views/coordinator/solicitud-detalle.tsx`, `components/app/shell.tsx`, `app/page.tsx` |

## 5. Reparto del trabajo restante

### Desarrollador del flujo y frontend: trabajo pendiente

1. Separación de inicio desde el padrón implementada. Pendiente retirar los endpoints individuales históricos después de verificar todos los consumidores.
2. Incorporar rol Decano y ámbito de facultad; presentar Secretaría como Secretaría del Decanato sin perder asignaciones existentes.
3. Exclusión de precargados en nuevos Reconocimientos implementada. Configuración por carrera y trámite; validar si harán falta excepciones por expediente.
4. Entradas de navegación separadas y selección desde padrón implementadas. Falta agrupación por ciclo.
5. Definir ciclos numéricos y migración compatible con los valores actuales en texto. No reinterpretar el período académico como ciclo sin confirmación.
6. Implementar estados, bandejas y permisos del nuevo circuito electrónico, incluidas devoluciones. No reutilizar el cierre por entrega física como sustituto del circuito nuevo.
7. Incorporar el registro del resultado del Consejo con respaldo y controles antes de notificar.
8. Implementar cambio de procedimiento solo en etapas permitidas, con revisión de datos incompatibles y bloqueo tras documentos definitivos.
9. Mantener enlaces claros para continuar, volver al expediente y distinguir borrador, enviado, recibido, devuelto y firmado.

### Compañero de backend: documentos, firmas y correo

1. Cambiar el alta por enlace seguro para establecer contraseña: token con vencimiento, uso único, revocación y respuestas sin secretos. Coordinar con `UserService` y recuperación; no seguir enviando la cédula como contraseña.
2. Diagnosticar SMTP en producción con los logs y variables reales de Dokploy. La autenticación SMTP local funcionó, pero eso no prueba la configuración publicada. No publicar credenciales.
3. Implementar informes con las referencias DOCX de Homologación y Reconocimiento; plantillas versionadas por carrera y lista explícita de apartados editables.
4. Preparar la tabla comparativa y vista previa dentro de la plataforma. Confirmar si Formato V es la misma tabla recibida o una plantilla adicional.
5. Crear resolución provisional con datos automáticos, textos editables, borrador, previsualización y numeración institucional configurable. Identificarla como provisional hasta validar el formato.
6. Evaluar FirmaEC con una prueba real de integración. Confirmar certificado de archivo o token y si exige cliente de escritorio; si la institución prohíbe abrir aplicaciones externas, validar una alternativa compatible antes de prometer ese comportamiento.
7. Firmar informes por Coordinador y resoluciones por Decano; validar integridad, certificado y firmante. Persistir evidencia y versiones, no contraseñas del certificado ni claves privadas en texto plano.
8. Los documentos firmados son inmutables. Las correcciones generan una nueva versión; conservar original e historial y exigir nueva firma.
9. Conectar envíos documentales a los estados y bandejas acordados con el desarrollador del flujo. No crear un segundo sistema de estados en paralelo.
10. Notificar recepción, devolución y resultado con colas, reintentos y registro de entrega. La aceptación SMTP no garantiza entrega en bandeja.
11. Evitar correos que anuncien aprobación usando solo la conclusión académica: comprobar el resultado oficial del Consejo y la etapa de remisión final.

### Responsabilidad conjunta

- Acordar y revisar migraciones antes de integrarlas; probar sobre una copia de datos existentes.
- Un solo contrato para estados, eventos, versiones documentales y permisos.
- Integración completa de dos recorridos: Homologación y Reconocimiento, con pruebas positivas y negativas por cada rol.
- Comprobar el despliegue real, acceso API/HTTPS, cola, SMTP y persistencia de archivos.
- No considerar completado un requisito por mostrar un botón o un PDF de ejemplo.

## 6. Base de datos

Los dos paquetes implementados **no crean ni modifican tablas**. Reutiliza `student_registers`, `student_imports`, documentos, observaciones, verificaciones, historial y resultados existentes. Carrera continúa almacenándose como `carrera_id`; el nombre del CSV solo sirve para resolver la relación. Celular vacío se almacena como `null`.

Cambios futuros que deben diseñarse conjuntamente, todavía no implementados:

- Ámbito de facultad y asignaciones del Decano.
- Plantillas institucionales y versiones de informes/resoluciones con apartados autorizados.
- Documentos generados y firmados, hash, autor, versión, fecha y evidencia de verificación.
- Envíos, destinatarios, recepción confirmada y devolución con motivo.
- Decisión del Consejo con resultado, fecha, referencia y usuario que registra.
- Ciclo del estudiante y conversión segura de los ciclos de asignaturas.
- Auditoría coherente con `historial_estados` y `movimientos_expediente`, sin borrar historia ni almacenar secretos.

La estructura concreta y sus migraciones deben quedar aprobadas entre ambos desarrolladores antes de programar firmas y bandejas sobre ellas.

## 7. Secuencia de integración

1. Revisar este paquete y sus pruebas. Los cambios locales aún no equivalen a un commit compartido.
2. Integrar y verificar el commit remoto del catálogo académico que ya estaba pendiente; conservar el trabajo de los compañeros.
3. Completar separación de procesos, roles, ámbito y contrato de estados.
4. Acordar y agregar las migraciones de documentos, decisiones y envíos.
5. Conectar plantillas, borradores y previsualización a solicitudes reales.
6. Validar firma criptográfica real y bloquear edición posterior.
7. Conectar bandejas, recepción, devolución, remisión final y notificaciones.
8. Ejecutar pruebas completas; luego revisar y desplegar una versión integrada.

No enviar a producción un circuito administrativo incompleto como si estuviera terminado.

## 8. Pruebas y aceptación

Ejecutar desde `backend-homologacion-main`:

```powershell
php artisan test --compact
```

`phpunit.xml` apunta a `homologacion_ueb_test`, nunca ejecutar pruebas destructivas sobre la base publicada.

Desde `frontend-homologacion-ueb-main`:

```powershell
npx.cmd tsc --noEmit
npm.cmd test
npm.cmd run build
```

Las pruebas de navegador usan API simulada y requieren frontend iniciado y Chrome/Edge. Para indicar una instancia local:

```powershell
$env:UEB_TEST_FRONTEND_URL='http://127.0.0.1:3100'
npm.cmd run test:browser
```

Verificación ejecutada del paquete: **316 pruebas de backend y 2293 aserciones**, **10 pruebas unitarias de frontend**, **3 pruebas de navegador con API simulada**, TypeScript y compilación de producción correctos. Estas pruebas locales no certifican SMTP, firma ni despliegue en producción.

Casos añadidos: importación del Coordinador con celular vacío, carrera ajena/inexistente, consulta por ámbito, lote de otro usuario, permisos retirados antes de confirmar, 80 % exacto, rechazo de 79,99 %, guardado conjunto con observaciones y rechazo de documentos ajenos.

Aceptación manual del paquete:

1. Administrador descarga plantilla nueva, coloca dos carreras existentes y deja celular vacío; valida y confirma. Solo filas correctas se guardan.
2. Coordinador repite con una carrera propia y otra ajena; solo puede importar y consultar la propia.
3. En un expediente en revisión, marcar casillas no produce peticiones de guardado ni cambia el estado. Completar observaciones y confirmar guarda todo junto.
4. En Homologación, 79,99 % se rechaza y 80 % se admite. Una tercera materia de origen no se puede seleccionar.
5. Verificar que usuarios sin permisos no acceden por URL directa a los endpoints nuevos.

## 9. Pendientes de validación institucional y producción

- Criterio específico y cierre definitivo de Reconocimiento.
- Significado de ciclo del estudiante y alcance de los requisitos que configura el Coordinador.
- Formato oficial de resolución, Formato V y variantes por carrera.
- Integración de firma y certificados válidos disponibles para prueba.
- Datos adicionales de los modelos: calificaciones, períodos y referencias. No inventarlos si no están registrados.
- Acceso a Dokploy para resolver el correo publicado y el error de conexión API reportado. No se han corregido ni comprobado remotamente desde este paquete.

## 10. Repositorio y entrega al compañero

- Compartir este documento y el commit revisado de la rama de trabajo cuando se publique; no copiar carpetas locales encima del repositorio.
- Cada desarrollador trabaja en su rama; acordar cambios en archivos compartidos (`routes/api.php`, servicios de flujo y migraciones).
- `entregables/` permanece excluido del repositorio. Los documentos personales, certificados y datos de ejemplo locales no se publican.
- Las credenciales de SMTP, certificados, contraseñas y archivos `.env` no forman parte de la documentación compartida.


### Datos para el nuevo inicio desde el padrón

`POST /coordinator/student-register/solicitudes` recibe los mismos datos de origen y modalidad que el inicio de Secretaría, pero solo permite Reconocimiento:

```json
{
  "registro_id": 15,
  "coordinador_carrera_id": 3,
  "tramite_proceso_id": 1,
  "modalidad_id": 1,
  "procedencia": "interna",
  "carrera_origen_id": 2,
  "periodo_cursado": "Primer ciclo / semestre"
}
```

Los identificadores del ejemplo deben reemplazarse por los del catálogo real. Si la procedencia es externa, se requieren `universidad_origen`, `carrera_origen` y `tipo_institucion`. Se conserva la validación existente del período; aún no representa el nuevo ciclo numérico pendiente.

Verificación adicional del segundo paquete: las cinco pruebas de `ProcessSeparationTest` pasaron, incluido el recorrido desde padrón hasta comparación e informe PDF sin requisitos precargados ni Secretaría. La suite completa anterior de este paquete pasó con 316 pruebas; después se añadió esta comprobación integral y se ejecutó la clase completa de cinco casos.

Pruebas añadidas en `ProcessSeparationTest`: inicio correcto sin requisitos precargados, requisitos propios, rechazo por rol o coordinación ajena, ausencia de cuentas parciales, inicio de Homologación por Secretaría y asociación al estudiante del padrón.
