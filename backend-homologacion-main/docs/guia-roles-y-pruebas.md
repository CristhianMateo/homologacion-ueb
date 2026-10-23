# Guía del flujo actual, responsabilidades y pruebas

Sistema de Registro y Control de Procesos de Homologación o Reconocimiento — Universidad Estatal de Bolívar.

**Revisión:** 23 de octubre de 2026. **Código funcional de referencia:** `5601f92`, rama `main`. Esta guía describe lo implementado y sirve como libreto de validación para el equipo. Los datos y porcentajes de los ejemplos son ficticios; no representan una evaluación académica real.

## 1. Cómo realizar la validación

1. Confirmar que el entorno tenga desplegada la versión con Secretaría y las migraciones aplicadas. Un push a GitHub no demuestra que el servidor ya esté actualizado.
2. Preparar carreras, cuentas y requisitos conforme al apartado 4.
3. Ejecutar el recorrido principal de los apartados 6 a 11 cambiando de sesión cuando corresponda.
4. Probar reconocimiento y las situaciones de error en expedientes independientes.
5. Registrar resultados y observaciones con el formato del apartado 16.

Usar perfiles o ventanas de navegador separados para cada rol. Si se utiliza una misma ventana, cerrar sesión antes de cambiar de cuenta. Cada participante necesita su cuenta autorizada; este documento no contiene contraseñas reales.

La prueba con dos asignaturas puede organizarse en aproximadamente 25–40 minutos si ya existen cuentas y catálogos. Es una estimación para la reunión, no una medición de rendimiento.

## 2. Conceptos importantes

| Concepto | Significado actual |
| --- | --- |
| Padrón | Estudiantes precargados por Administración. No implica cuenta ni solicitud. |
| Cuenta | Acceso con correo, contraseña, rol y estado activo. |
| Expediente o solicitud | Trámite asociado a estudiante, carrera, coordinación y proceso específicos. |
| Recepción | Secretaría registra entrega física; no aprueba el contenido. |
| Validación | El coordinador revisa un requisito y lo valida u observa. |
| Equivalencia | Comparación manual entre una o varias materias de origen y una materia UEB. |
| Similitud | Coincidencia de contenidos por equivalencia: debe superar 75 %. |
| Cobertura | Créditos reconocidos respecto al total de la malla de destino. No es la similitud. |
| Informe académico | PDF generado del análisis; no sustituye una resolución oficial firmada. |
| Cierre administrativo | Secretaría registra la entrega del resultado y cierra el expediente. |

«Validado» en un documento no significa que la homologación esté terminada. Tener al estudiante en el padrón tampoco significa que ya pueda iniciar sesión.

## 3. Responsabilidades por rol

### 3.1. Administrador

Prepara el sistema: administra cuentas, roles, carreras asignadas, facultades, carreras, modalidades y requisitos por proceso. Crea el usuario de Secretaría y le asigna carreras activas. Importa el padrón desde CSV, revisa su vista previa, confirma filas válidas y consulta estudiantes.

Puede activar o desactivar cuentas según las reglas existentes. Solo se pueden eliminar cuentas sin historial ni referencias protegidas. Una cuenta con expedientes, importaciones o auditoría debe desactivarse conservando sus datos. No obtiene acceso a los endpoints académicos del coordinador ni a los de cierre de Secretaría por el solo hecho de ser administrador.

**Menú:** Panel principal; Usuarios; Carga de estudiantes; Requisitos por carrera; Facultades y carreras; Estudiantes.

### 3.2. Secretaría

Busca estudiantes del padrón de sus carreras asignadas. Selecciona al estudiante, completa datos del proceso, procedencia y modalidad, y elige una coordinación activa de la misma carrera de destino. Los datos personales existentes no se vuelven a escribir.

Abre el expediente, registra recepción física individual o conjunta, remite a Coordinación y consulta estados, observaciones y resultado. Cuando el informe está disponible, registra la entrega realizada y el cierre administrativo. Puede incorporar una resolución oficial externa en PDF si corresponde y consultar o imprimir movimientos.

No valida contenidos, no registra equivalencias ni similitudes y no cambia créditos o resultados. Consulta expedientes iniciados con Secretaría de sus carreras activas; no hereda automáticamente los expedientes antiguos del coordinador. Puede reenviar credenciales únicamente a una cuenta activa creada por ese mismo usuario y dentro de su alcance. El reenvío restablece una contraseña temporal: no es una consulta inocua de credenciales.

**Menú:** Inicio; Buscar estudiante; Expedientes y seguimiento.

### 3.3. Coordinador académico

Revisa expedientes asignados, valida u observa documentos y vuelve a revisar correcciones. Consulta o ajusta requisitos de sus carreras. Prepara mallas institucionales y de origen y agrega materias manualmente o por CSV.

Define equivalencias, similitud y justificación; revisa el resultado calculado por el servidor; finaliza el análisis y genera el informe. Puede agrupar varias materias de origen para cubrir una de destino. No puede reutilizar una materia de origen en otra equivalencia ni reconocer dos veces el mismo destino.

Conserva el registro directo de estudiantes y nuevas solicitudes como flujo compatible. Ese registro no pasa automáticamente por Secretaría. No realiza el cierre administrativo de un expediente iniciado por Secretaría. Compartir carrera no permite consultar solicitudes asignadas a otro coordinador.

**Menú:** Panel principal; Solicitudes; Estudiantes; Requisitos por trámite; Mallas curriculares.

### 3.4. Estudiante

Accede con su cuenta, cambia la contraseña temporal y consulta solicitudes, checklist, observaciones, estado e historial. Puede actualizar su celular y gestionar antecedentes académicos según las pantallas disponibles; sus datos personales principales los administra la universidad.

La solicitud es de consulta: no inicia el trámite, no sube documentos ni lo remite desde su panel. Entrega los documentos físicamente a la institución. Descarga el informe al finalizar: `cerrado` en el flujo de Secretaría o `terminado`/`listo` en flujos compatibles. Una resolución solo aparece cuando existe y el estado permite descargarla.

No puede abrir expedientes ajenos ni modificar validaciones, equivalencias o estados.

### 3.5. Matriz resumida

| Acción | Responsable principal | Condición |
| --- | --- | --- |
| Crear cuentas y asignar carreras | Administrador | Cambio de contraseña inicial obligatorio. |
| Importar padrón | Administrador | Un archivo por carrera; no crea solicitudes. |
| Iniciar desde el padrón | Secretaría | Carrera asignada y coordinación de esa carrera. |
| Recibir y remitir | Secretaría | Todos los obligatorios recibidos para remitir. |
| Validar u observar | Coordinador | Solo sus solicitudes y etapas editables. |
| Preparar mallas e importar materias | Coordinador | Estudiante o carrera dentro de su alcance. |
| Evaluar equivalencias y emitir informe | Coordinador | Similitud y créditos conforme a las reglas. |
| Registrar entrega y cerrar | Secretaría | Informe disponible y pendiente de entrega. |
| Consultar y descargar resultado propio | Estudiante | Propiedad del expediente y estado permitido. |

## 4. Preparación previa

El responsable técnico comprueba frontend, backend, PostgreSQL y migraciones. En Dokploy se revisa el despliegue de la versión; los datos locales no se publican automáticamente con el código.

Administración debe preparar:

- Facultad y carrera de destino activas, por ejemplo Ingeniería de Software, con modalidad Presencial habilitada.
- Coordinador activo asignado a esa carrera.
- Secretaría activa con esa misma carrera asignada.
- Requisitos de la combinación exacta de carrera y proceso, con al menos uno obligatorio activo.
- Estudiante ficticio en el padrón.

Para homologación externa, elegir Desde otra institución; para interna, la modalidad entre carreras UEB; para reconocimiento, cambio de malla. No usar requisitos de una combinación como si fueran los de otra.

Las cuentas nuevas deben completar el cambio inicial de contraseña antes de acceder al módulo. No restablecer contraseñas de compañeros para ejecutar la prueba.

## 5. Recorrido y estados esperados

Administrador carga padrón → Secretaría inicia, recibe y remite → Coordinador valida, analiza y genera informe → Secretaría entrega y cierra → Estudiante consulta y descarga.

| Estado visible / técnico | Significado | Siguiente responsable |
| --- | --- | --- |
| Recepción en Secretaría / `en_recepcion` | Solicitud creada; recepción pendiente. | Secretaría |
| En revisión / `en_revision` | Expediente remitido para revisión documental. | Coordinador |
| Observado / `observado` | Existe un obligatorio observado. | Corregir y volver a revisar |
| Análisis académico / `en_proceso` | Requisitos obligatorios válidos. | Coordinador |
| Revisado / `revisado` | Análisis finalizado y edición cerrada. | Coordinador genera informe |
| Pendiente de entrega / `pendiente_entrega` | Informe guardado para entrega administrativa. | Secretaría |
| Cerrado administrativamente / `cerrado` | Entrega registrada y expediente cerrado. | Consulta y descarga |

Los estados avanzan al ejecutar acciones reales. No se necesita un selector manual para cambiarlos.

## 6. Administración: cargar estudiantes

1. Abrir Carga de estudiantes y descargar la plantilla CSV.
2. Conservar nombres y orden de columnas y reemplazar el ejemplo.
3. Seleccionar la carrera del padrón y el archivo.
4. Pulsar Validar archivo y revisar filas, errores y existentes.
5. Confirmar las filas válidas y anotar creados, conservados y rechazados.
6. Buscar al estudiante en el padrón y comprobar sus datos.

**Formato:** CSV UTF-8, coma o punto y coma, hasta 1000 registros y 2 MB. Excel puede abrirlo, pero debe guardarse como CSV UTF-8; no se acepta XLSX. Identificaciones y teléfonos se conservan como texto para no perder ceros iniciales.

**Cabeceras exactas:** `tipo_identificacion,cedula,nombres,apellidos,email,numero_celular`.

Los CSV ficticios de apoyo se comparten por separado y no forman parte del repositorio. También se pueden preparar desde la plantilla descargable de la interfaz. Para probar validaciones, incluir tres registros válidos y dos filas incorrectas. En una base limpia se esperan tres nuevas y dos errores; si ya se importó, las válidas aparecen como existentes. No deben duplicarse.

El celular del padrón puede quedar vacío; si existe, exige diez dígitos. La cédula debe pasar su validación. Para datos ficticios se usan pasaportes de prueba alfanuméricos en mayúsculas de 5 a 20 caracteres, sin espacios.

**Resultado esperado:** solo se guarda el padrón confirmado. No crea cuentas, solicitudes ni envía credenciales. Los existentes se conservan; datos incompatibles generan conflicto. La vista previa pertenece al usuario y caduca tras una hora. Este importador permite confirmar solo las filas válidas de un archivo mixto.

## 7. Secretaría: iniciar, recibir y remitir

### 7.1. Crear la solicitud

Cerrar sesión de Administración e ingresar como Secretaría. En Buscar estudiante localizar a Sofía Molina Prueba Interfaz, si se usó el archivo incluido, y pulsar Iniciar trámite. Comprobar identidad, correo y carrera precargados.

| Campo | Ejemplo ficticio para homologación externa |
| --- | --- |
| Proceso | Homologación |
| Tipo | Desde otra institución |
| Coordinador | El disponible para la carrera de destino |
| Modalidad | Presencial, si está habilitada |
| Procedencia | Estudios en otra institución |
| Institución de origen | Universidad de Prueba |
| Carrera de origen | Ingeniería en Sistemas |
| Tipo de institución | Pública |
| Ciclo cursado | Cuarto ciclo / semestre |

Pulsar Crear solicitud e iniciar recepción. Anotar el número de expediente. Debe abrirse en Recepción en Secretaría con el checklist correspondiente.

Si faltan requisitos obligatorios activos, debe rechazar la creación y revertir los cambios. Administración configura los requisitos y se reintenta. Si existe un proceso activo incompatible, debe bloquear otro inicio.

En este momento se crea una cuenta si no existe, o se reutiliza la compatible sin restablecer contraseña. En una cuenta nueva, la identificación es la contraseña inicial y se exige cambiarla. Si ya se cambió o reenviaron credenciales, esa identificación no es la contraseña vigente. Un correo `.test` no recibe mensajes reales.

### 7.2. Recepción y remisión

1. Registrar recepción de un documento entregado físicamente y verificar fecha.
2. Para el resto usar Recibir todos, revisar la confirmación y aceptarla.
3. Comprobar que estén recibidos, pero todavía no validados académicamente.
4. Remitir expediente a Coordinación una vez recibidos todos los obligatorios.
5. Verificar estado En revisión y fecha/responsable de remisión.

Recibir todos no remite ni valida automáticamente. Remitir sin un obligatorio recibido debe rechazarse. Probar este faltante en otro expediente antes de recibir todos.

## 8. Coordinador: revisar documentos

Ingresar como el coordinador seleccionado y abrir la solicitud. Otro coordinador no debe verla por compartir carrera o conocer su URL.

Revisar el aviso de mallas al inicio del expediente: se puede validar documentación antes de prepararlas, pero no terminar el análisis sin ellas.

Validar una casilla después de revisar el documento físico. Para las restantes usar Validar todos: debe pedir confirmación antes de guardar. Los observados se excluyen de la validación conjunta y deben revisarse individualmente.

**Resultado esperado:** los obligatorios con recepción, validez y verificación permiten avanzar automáticamente a Análisis académico. Se conserva el responsable original de recepción de Secretaría.

En otro expediente observar un obligatorio y escribir qué debe corregirse. Debe quedar Observado. Secretaría puede registrar la corrección recibida; el coordinador debe volver a revisarla. Al resolver la última observación obligatoria mediante revisión del coordinador vuelve a En revisión y avanza si todo cumple. La recepción de una corrección no sustituye su validación.

## 9. Coordinador: preparar mallas y materias

### 9.1. Las dos mallas

Crear una malla Origen del estudiante seleccionando al estudiante del expediente, por ejemplo Malla de origen de prueba – Sofía Molina. Crear o reutilizar una Institucional de la carrera de destino UEB, por ejemplo Malla institucional de prueba – Ingeniería de Software.

La institucional corresponde a la carrera y puede reutilizarse para sus estudiantes; no se necesita una copia por solicitud si aplica el mismo plan. Ambas deben aparecer Activas. Usar Volver al expediente si se llegó desde su aviso para mantener el contexto.

### 9.2. Datos ficticios de asignaturas

| Malla | Código y asignatura | Créditos | Ciclo |
| --- | --- | --- | --- |
| Origen | ORI-QA-001 — Programación I | 4 | primero |
| Origen | ORI-QA-002 — Bases de Datos | 4 | segundo |
| Destino | UEB-QA-001 — Fundamentos de Programación | 4 | primero |
| Destino | UEB-QA-002 — Base de Datos I | 4 | segundo |

Agregar cada fila manualmente o preparar dos CSV con los datos de la tabla, usando la plantilla descargable de la interfaz. Importar cada archivo dentro de la malla correspondiente. Los archivos de apoyo se comparten por separado.

Para CSV: descargar plantilla, seleccionar archivo, pulsar Validar archivo, revisar y confirmar. Se incorporan materias a una malla ya seleccionada; no se crean múltiples planes de distintas carreras desde ese archivo.

**Cabeceras:** `codigo_asignatura,nombre_asignatura,numero_creditos,nivel_ciclo`. UTF-8, coma o punto y coma, hasta 1000 filas y 2 MB. Créditos enteros no negativos. Ciclos: primero, segundo, tercero, cuarto, quinto, sexto, septimo, octavo, noveno, decimo, sin tildes.

Cualquier fila errónea bloquea la confirmación completa del archivo de asignaturas. Los códigos existentes con los mismos datos se conservan; con otros datos generan conflicto. A diferencia del padrón, aquí hay que corregir todos los errores antes de guardar. La vista previa no debe añadir materias.

**Resultado de la malla aislada de prueba:** dos materias y ocho créditos por malla. Si se reutiliza una malla real con más materias, la cobertura posterior se calcula sobre todo ese plan; dos equivalencias no garantizan 100 %.

## 10. Coordinador: equivalencias e informe

### Paso 1. Elegir mallas

Volver al expediente, abrir Análisis académico, seleccionar origen de Sofía y destino de su carrera y pulsar Continuar a equivalencias. Corregir antes cualquier malla faltante, inactiva o sin materias.

### Paso 2. Guardar una equivalencia a la vez

Primera: destino Fundamentos de Programación; origen Programación I; similitud 90; justificación «Prueba funcional: contenidos de programación básica equivalentes y cuatro créditos en ambas materias». Pulsar Añadir equivalencia y comprobar la fila.

Segunda: destino Base de Datos I; origen Bases de Datos; similitud 85; justificación «Prueba funcional: coinciden modelado relacional, SQL y normalización; cuatro créditos en ambas materias». Guardar y comprobar ambas filas.

En esta malla de ocho créditos se esperan ocho reconocidos, cobertura 100 % y conclusión provisional Homologación total. Las similitudes 90 y 85 no se suman ni promedian para calcular la cobertura.

Antes de finalizar se pueden editar o eliminar equivalencias. No se reutiliza origen ni se reconoce dos veces un destino. Si los créditos de origen son insuficientes, se muestra aviso y esa comparación no aporta créditos reconocidos: poder guardarla no significa que sea reconocida válidamente.

### Paso 3. Revisar y finalizar

Pulsar Continuar a revisión final. Escribir «Prueba funcional: dos equivalencias superiores al 75 %, ocho créditos reconocidos y cobertura completa de la malla de prueba». Revisar resultado, pulsar Finalizar análisis manual y confirmar. Cierra la edición y registra Revisado.

Pulsar Generar informe académico. Debe guardar el PDF y pasar a Pendiente de entrega del resultado en un expediente de Secretaría. Descargar y comprobar estudiante, procedencia, carrera, materias, créditos, similitudes y conclusión.

El informe usa formato de memorando según el proceso. El número de memorando permanece identificado como ejemplo provisional; faltan ratificar campos institucionales y base normativa particular. Las calificaciones ausentes se indican N/R. No debe copiar datos personales ni notas del ejemplo original. El PDF ya emitido se conserva: descargar o generar de nuevo no cambia su formato ni crea otra versión.

## 11. Secretaría: entrega, cierre y consulta estudiantil

### 11.1. Entrega y cierre

Ingresar como Secretaría, abrir el expediente Pendiente de entrega del resultado y descargar el mismo informe emitido por Coordinación.

Si corresponde resolución oficial, incorporar el PDF auténtico autorizado, número y fecha. No renombrar el informe como resolución. Para esta prueba ficticia de entrega de informe dejar vacía la sección opcional de resolución y completar:

| Campo | Ejemplo |
| --- | --- |
| Documento entregado | Informe académico |
| Medio | Presencial |
| Referencia | PRUEBA-ENTREGA-002 |
| Constancia | Prueba funcional: se simula la entrega presencial del informe al estudiante; registro ficticio para validar el cierre. |

Pulsar Revisar cierre administrativo, comprobar el resumen y confirmar. Debe quedar Cerrado administrativamente con fecha y movimiento de entrega. Recargar: conserva cierre e informe y ya no permite recibir, remitir o cerrar de nuevo.

El medio Correo electrónico solo registra una entrega externa ya realizada; el formulario no envía el PDF ni garantiza correo recibido. La constancia imprimible acredita movimientos administrativos, no una resolución académica.

### 11.2. Vista del estudiante

Ingresar con la cuenta del estudiante y consultar Mis solicitudes: estado cerrado, historial y descarga del mismo informe. Antes del cierre de este flujo no debe poder descargarlo aunque el coordinador ya lo haya generado.

Una cuenta nueva ficticia puede usar su identificación como contraseña inicial únicamente mientras no se haya cambiado o restablecido; debe completar el cambio obligatorio con una contraseña privada de prueba. No suponer contraseñas de cuentas reutilizadas. Para SMTP usar una cuenta de correo controlada y anotar si se comprobó entrega real o quedó pendiente.

Otro estudiante no debe abrir el expediente por URL. El titular no debe tener controles para remitir, validar, comparar o cerrar.

## 12. Variantes del recorrido

### Reconocimiento por cambio de malla

Iniciar otra solicitud con requisitos de Reconocimiento y procedencia coherente. Usar las mallas de origen y destino correspondientes al estudiante y carrera. Se mantiene la separación entre recepción, revisión, análisis, informe y cierre.

El PDF debe identificar Reconocimiento por cambio de malla, no homologación externa. Si no hay equivalencias, seleccionar ambas mallas y explicar la causa antes de finalizar. Se admite informe con cero créditos y materias pendientes, mostrando Sin asignaturas reconocidas sin fingir equivalencias aprobadas.

### Homologación interna UEB

Elegir Entre carreras de la UEB, procedencia interna y carrera de origen UEB. Comprobar que el expediente conserve esa información. No utilizar Universidad de Prueba como origen de esta variante.

### Registro directo y expedientes anteriores

El coordinador conserva su asistente de cuatro pasos: Trámite y destino; Datos del estudiante; Estudios de origen; Revisar y guardar. Registra cuenta, antecedentes y solicitud transaccionalmente, comenzando En revisión. En un estudiante existente puede crear otra solicitud mediante la acción específica, respetando procesos activos e historial.

Sin `secretaria_id`, generar informe finaliza en Terminado, sin el nuevo cierre de Secretaría. Los expedientes históricos En Consejo conservan resolución externa y Finalizado (`listo`). Esas compatibilidades no dan a Secretaría acceso automático a expedientes antiguos.

## 13. Reglas para interpretar el resultado

- Similitud válida: mayor que 75 y hasta 100 inclusive. Exactamente 75 no es válida.
- Los créditos de origen se suman en grupos; el reconocimiento toma créditos del destino una sola vez.
- Cobertura = créditos reconocidos / créditos totales de destino × 100. No es un promedio de similitudes.
- La configuración actual propone 30 % para parcial y 100 % con todas las materias cubiertas para total. Requiere ratificación institucional.
- La evaluación de contenidos y su justificación son del coordinador; no existe aprobación automática por nombres similares.
- No hay una pantalla de versionado/sustitución del informe ya emitido.
- El padrón actual vincula un registro a una carrera; recargarlo con otra carrera produce conflicto en vez de cambiarlo silenciosamente.

## 14. Pruebas negativas y de regresión

Ejecutar cada prueba en archivo o expediente independiente antes de finalizarlo. Un bloqueo debe conservar los datos anteriores.

| Caso | Acción | Resultado esperado |
| --- | --- | --- |
| CSV-01 | Identificación o correo repetido dentro del padrón. | Fila con error, sin duplicado. |
| CSV-02 | Importar padrón ya confirmado. | Conserva existentes sin duplicar. |
| CSV-03 | Alterar datos de un existente en CSV. | Conflicto, sin sobrescritura. |
| CSV-04 | Cabeceras incorrectas, vacío o XLSX. | Rechazo sin importar. |
| CSV-05 | Superar 1000 filas o 2 MB. | Rechazo por límite. |
| CSV-06 | Materias con crédito negativo o ciclo inexistente. | Error; no confirma el archivo completo. |
| CSV-07 | Validar materias sin confirmar. | Ninguna asignatura nueva almacenada. |
| SEG-01 | Secretaría intenta acceder a otra carrera. | Fuera de su listado y recurso protegido. |
| SEG-02 | Iniciar sin requisitos obligatorios activos. | Rechaza sin expediente incompleto. |
| SEG-03 | Nuevo proceso incompatible aún activo. | Conflicto, sin duplicación. |
| SEG-04 | Remitir con un obligatorio sin recibir. | Bloqueo, continúa en recepción. |
| DOC-01 | Cancelar Recibir todos o Validar todos. | No guarda esa acción cancelada. |
| DOC-02 | Validar conjuntamente un observado por API. | Bloqueo; revisión individual. |
| DOC-03 | Resolver la última observación obligatoria. | Revisión y avance si todos cumplen. |
| ACA-01 | Similitud ≤75 o >100. | No registra equivalencia válida. |
| ACA-02 | Reutilizar origen o destino ya reconocido. | Conflicto, sin duplicar créditos. |
| ACA-03 | Origen 2 créditos para destino 4. | Aviso y cero créditos reconocidos por esa comparación. |
| ACA-04 | Malla ajena, inactiva o sin materias. | No permite completar con ella. |
| ACA-05 | Finalizar sin equivalencias ni explicación. | Exige justificación. |
| CIE-01 | Cerrar sin informe disponible. | Bloqueo de etapa/archivo. |
| CIE-02 | Cerrar usando resolución inexistente. | Operación no permitida. |
| CIE-03 | Repetir cierre o recibir tras cierre. | Bloqueo, conserva historial. |
| EST-01 | Descargar informe estudiantil antes de cerrar. | Bloqueo para flujo de Secretaría. |
| EST-02 | Abrir expediente de otro estudiante. | Recurso no accesible. |
| USR-01 | Eliminar cuenta con historial. | Sin botón o rechazo API; desactivar conserva datos. |
| USR-02 | Retirar a Secretaría carrera con expedientes propios activos. | Bloqueo hasta completar gestión. |
| SES-01 | Saltar cambio inicial de contraseña. | Mantiene bloqueo del módulo. |
| UI-01 | Navegar en móvil/escritorio y recargar. | Etapas visibles, sin solapamientos ni desbordamiento general. |
| UI-02 | Guardar requisitos e importar CSV. | Confirmación visible y persistencia al consultar. |

En pruebas técnicas, 403 indica permiso insuficiente; 404 puede representar un recurso ajeno; 409 un conflicto de datos/etapa y 422 entrada inválida. Revisar el mensaje concreto antes de reportarlo como fallo del servidor.

## 15. Evidencia y límites de la validación

Antes de publicar `5601f92` pasaron **307 pruebas del backend con 2266 aserciones**, **10 pruebas unitarias del frontend**, TypeScript, compilación de producción y **tres pruebas de navegador**. Cubren permisos, alcance, importación, idempotencia, recepción sin aprobación, cierre con archivo existente, conservación de PDF y controles en móvil/escritorio.

Las pruebas de navegador usan API simulada; no acreditan por sí solas el servidor productivo ni SMTP. El recorrido manual local de Sofía llegó al cierre con dos equivalencias y ocho créditos; no sustituye probar reconocimiento y errores en el entorno entregado.

La institución debe ratificar requisitos oficiales, obligatoriedad de resolución firmada, numeración/autoridad/base normativa del memorando, cobertura mínima, continuidad del registro directo de Coordinación y necesidad de padrón multicarrera. Actualmente se puede cerrar con el informe disponible; no se impone una política de resolución obligatoria no confirmada.

Después del despliegue comprobar migraciones, HTTPS, archivos persistentes, SMTP y worker. GitHub acredita publicación; el panel Dokploy y las pruebas del sitio acreditan despliegue y operación.

## 16. Registro de observaciones y problemas habituales

| Campo de incidencia | Qué registrar |
| --- | --- |
| Identificador | Ej.: QA-2026-001. |
| Fecha y entorno | Local/pruebas/producción, URL y versión. |
| Rol | Rol y alias autorizado de la cuenta de prueba. |
| Expediente/archivo | Número de solicitud y CSV/PDF empleado. |
| Estado inicial | Etapa antes de la acción. |
| Pasos | Acciones exactas y numeradas. |
| Esperado | Lo que indica esta guía o requisito aprobado. |
| Obtenido | Mensaje, estado o dato observado. |
| Evidencia | Captura, hora y código HTTP sin credenciales. |
| Impacto | Bloquea flujo / resultado incorrecto / permisos / claridad visual. |
| Repetición | Siempre, móvil, tras recargar, etc. |
| Seguimiento | Por revisar / confirmado / corregido / reprobado / aprobado. |

No incluir contraseñas ni tokens. Para un defecto visual anotar tamaño de pantalla y zoom. No cambiar requisitos o mallas durante la prueba sin registrarlo: podría alterar el resultado esperado.

| Situación | Revisar primero |
| --- | --- |
| No aparecen estudiantes en Secretaría. | Padrón confirmado, carreras asignadas, facultad/carrera activas y filtro. |
| No hay documentos requeridos. | Configuración de obligatorios para carrera y proceso exactos. |
| No aparece coordinador/modalidad. | Asignación a esa carrera, cuenta activa y modalidad habilitada. |
| No se puede comparar. | Checklist completo, mallas correctas/activas y materias/créditos. |
| Cobertura distinta al ejemplo. | Total de créditos de la malla de destino realmente utilizada. |
| No llega correo a `.test`. | Usar correo controlado para SMTP; revisar worker/configuración. |
| PDF conserva formato anterior. | El emitido no se regenera; evaluar formato con expediente nuevo. |
| No aparece Secretaría en servidor. | Versión desplegada y migración aplicada. |
| Interfaz antigua. | Ctrl + F5 y comprobar despliegue. |
| Carga local Windows falla. | Iniciar backend con `serve-local.cmd` y su temporal de subidas. |

## 17. Criterios para aprobar el recorrido

Se valida un caso cuando el expediente pertenece al estudiante correcto, cada rol realiza solo sus tareas, los estados avanzan por acciones reales y los créditos e informe corresponden a las materias de prueba. Entrega y cierre deben persistir al recargar y el estudiante correcto debe descargar su resultado final.

También deben superarse controles críticos de duplicados, permisos, similitud inválida, créditos insuficientes y cierre anticipado. Si falla uno, registrar la incidencia: terminar un caso exitoso no demuestra que todo el sistema carezca de defectos.

Complementos técnicos: [API](api.md), [flujo académico](flujo-academico-automatico.md), [base de datos](base-de-datos.md), [autenticación](autenticacion.md) y [despliegue](despliegue-dokploy.md).
