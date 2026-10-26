# Flujo académico del sistema

> Revisión de octubre en curso: las nuevas Homologaciones las inicia Secretaría del Decanato desde el padrón; Reconocimiento lo inicia Coordinación y solo incorpora sus requisitos propios de carrera. Consulte el alcance vigente y los pendientes en [Implementación y relevo](implementacion-y-relevo-2026-10-25.md).

## Procesos disponibles

Primero se elige el tipo de trámite y después su modalidad de proceso. La API los identifica mediante `tramite_proceso_id`, que relaciona ambos catálogos.

| Tipo de trámite | Tipo de proceso | Uso |
| --- | --- | --- |
| `reconocimiento` | `malla_a_malla` | Cambio de malla curricular |
| `homologacion` | `carreras_facultad` | Homologación entre carreras de la UEB |
| `homologacion` | `otra_universidad` | Homologación desde otra institución |

Reconocimiento y homologación tienen bibliotecas de requisitos separadas. No se asignan automáticamente los mismos documentos a todos los procesos. La procedencia de origen debe corresponder al proceso elegido; una homologación externa no debe registrar a la UEB como institución de origen. Origen y destino pueden compartir carrera cuando la modalidad académica lo permite.

## 1. Preparación por administración

El administrador configura facultades, carreras, modalidades y coordinadores. En la biblioteca crea, modifica, desactiva o elimina requisitos precargados para un tipo de trámite. Selecciona el proceso, las carreras y los requisitos y los asigna en conjunto. Las asignaciones existentes no se duplican ni se sobrescriben.

Cada carrera recibe su configuración para ese trámite. El coordinador puede ajustarla dentro de su alcance. Una solicitud nueva necesita al menos un requisito obligatorio activo; su checklist contiene una copia de nombres, instrucciones y obligatoriedad. Cambiar la configuración no altera los expedientes ya registrados.

## 2. Padrón e inicio por Secretaría

El administrador asigna carreras al usuario con rol `secretaria` e importa el padrón desde CSV UTF-8 (hasta 1000 filas y 2 MB, coma o punto y coma). Selecciona una carrera por archivo y valida antes de confirmar. La importación inserta estudiantes del padrón; no crea cuentas, contraseñas ni solicitudes. Las filas inválidas se excluyen y los existentes se conservan sin sobrescribirlos.

Secretaría busca al estudiante por nombre, identificación o correo, elige trámite, coordinación de la misma carrera, modalidad activa y antecedentes. `SecretaryService` crea o reutiliza la cuenta y registra la solicitud transaccionalmente. Si falta una configuración de requisitos obligatorios activos, la creación se rechaza y revierte. Una cuenta nueva recibe credenciales después de confirmar la transacción si el transporte está habilitado. No se reinicia la contraseña de una cuenta reutilizada.

La solicitud comienza en `en_recepcion`. Secretaría registra documentos físicos individualmente o con «Recibir todos» y confirmación. Esto no valida su contenido. Tras recibir todos los obligatorios remite a Coordinación y el estado cambia a `en_revision`. La carrera y el estudiante se conservan asociados al expediente.

El registro directo del coordinador mediante `CoordinatorStudentService` sigue disponible como flujo compatible. Conserva su formulario de cuatro pasos y comienza en `en_revision`; no se convierte automáticamente al flujo de Secretaría. El estudiante no crea ni envía solicitudes.

## 3. Revisión presencial de requisitos

Los documentos se entregan presencialmente. El estudiante consulta checklist, observaciones y progreso; no sube archivos ni envía su solicitud. Los endpoints históricos de archivos solo permiten descargas autorizadas.

El coordinador valida cada requisito con una casilla o registra una observación. Validar registra también recepción, responsable y verificación; no exige una segunda acción previa de recepción. Desmarcar vuelve a recibido cuando la etapa permite editar. «Validar todos» pide confirmación antes de guardar; el avance posterior es automático. La validación conjunta admite documentos seleccionados de la misma solicitud, pero excluye los observados: deben corregirse y revisarse individualmente.

Un requisito obligatorio observado lleva la solicitud a `observado`. Secretaría puede registrar la recepción individual de una corrección; el coordinador debe volver a revisar el documento. Al resolver la última observación obligatoria mediante la revisión del coordinador, vuelve a `en_revision`. Cuando todos los obligatorios cumplen recepción, validez y verificación, pasa a `en_proceso`. Validar requisitos no aprueba por sí mismo equivalencias académicas.

## 4. Análisis académico

El coordinador selecciona una malla de origen del estudiante y una malla institucional de la carrera de destino, ambas activas y con asignaturas. Registra manualmente las equivalencias; puede agrupar varias materias de origen para una de destino. Las mallas y sus materias se pueden registrar manualmente o importar por CSV desde el detalle de cada malla, con plantilla y vista previa. Los conflictos impiden la importación completa de ese archivo de asignaturas. La interfaz avisa desde el inicio del expediente si faltan mallas; esto no impide revisar requisitos. El análisis se presenta en tres pasos: elegir mallas, agregar equivalencias y revisar/finalizar con confirmación. No se decide equivalencia automáticamente por nombres ni mediante `similar_text`.

En **Homologación** la similitud debe ser **al menos 80 % y no superar 100 %**; 80 % exacto es válido. En **Reconocimiento** se conserva provisionalmente el criterio anterior, mayor a 75 % y hasta 100 %, pendiente de ratificación. Se comprueba al crear, editar y finalizar. Este porcentaje es independiente de la cobertura total de la malla.

Una materia de origen no se reutiliza en otra equivalencia. Una materia de destino solo se reconoce una vez. La suma de créditos de origen debe cubrir los créditos de destino; si es insuficiente, esa equivalencia no aporta créditos reconocidos.

El backend calcula los créditos de destino reconocidos y la cobertura:

```text
cobertura = 100 × créditos reconocidos / créditos totales de destino
```

| Parámetro en `config/homologacion.php` | Valor actual | Interpretación |
| --- | ---: | --- |
| `coincidencia_minima` | 80 | Mínimo inclusivo de Homologación |
| `reconocimiento_coincidencia_minima` | 75 | Mínimo exclusivo provisional de Reconocimiento |
| `cobertura_parcial_minima` | 30 | Cobertura mínima para conclusión global parcial |
| `cobertura_total_minima` | 100 | Cobertura total y todas las materias cubiertas |

Sin créditos válidos o con cobertura inferior al mínimo parcial, la conclusión interna es `rechazada`; con cobertura suficiente es `parcial`; con cobertura total y todas las asignaturas cubiertas es `total`. La conclusión no es un estado del expediente ni una resolución del Consejo. Los umbrales de cobertura son configuración del sistema; no acreditan por sí mismos una normativa institucional.

La instantánea de `criterios_aplicados` conserva mallas, materias, ciclos, créditos y valores usados. El cliente no puede imponer créditos ni conclusión. Finalizar el análisis registra `revisado`. Si no hay equivalencias, debe existir una observación que explique el caso.

## 5. Informe y finalización

`TechnicalReportService` genera y guarda el PDF privado y registra su fecha. En expedientes iniciados por Secretaría pasa a `pendiente_entrega`. En el flujo directo o anterior sin `secretaria_id` pasa a `terminado`. `AcademicReportPdf` utiliza el formato de homologación basado en el memorando de Mayco para los dos procesos de homologación; para reconocimiento utiliza el formato de cambio de malla basado en Anthony.

Se completan estudiante, identificación, procedencia, carreras, facultad, mallas, créditos, similitudes, ciclos y coordinación con los datos disponibles. El informe separa asignaturas reconocidas y pendientes de matrícula. Las recomendaciones no sustituyen los prerrequisitos ni la programación académica.

Un reconocimiento sin equivalencias puede emitir informe con materias pendientes; se presenta como «Sin asignaturas reconocidas», sin atribuir equivalencias aprobadas. El número de memorando sigue identificado como ejemplo; el nombre del decano y la base normativa particular no están configurados. Las notas ausentes se indican como N/R; no se copian las del ejemplo.

El archivo emitido no se sobrescribe. Volver a generar devuelve el mismo PDF y fecha; todavía no hay una operación de nueva versión. El estudiante solo ve el enlace y puede descargar el informe en `terminado`, `listo` o `cerrado`. En otros estados el backend bloquea la descarga aunque exista un PDF antiguo.

Los expedientes históricos en `en_consejo` conservan el registro de resolución institucional externa y el cierre a `listo`. Esa resolución firmada se carga como PDF; no se genera con el memorando académico.

## 6. Entrega y cierre por Secretaría

En `pendiente_entrega`, Secretaría descarga el informe y, si corresponde, incorpora una resolución oficial externa en PDF con número y fecha. El informe académico no sustituye una resolución institucional. Registra documento entregado disponible, medio (`presencial` o `correo`), referencia y constancia; revisa y confirma el cierre. Se registra `cerrado` y se conserva la trazabilidad.

El formulario acredita una entrega realizada: no envía el PDF por correo. La obligación de resolución firmada depende del procedimiento institucional y debe ratificarse. Al cerrar no se permiten nuevas recepciones, remisiones o cierres; se mantienen consulta y descarga. El estudiante solo obtiene su informe de este flujo tras `cerrado`.

## Estados y archivos responsables

```mermaid
flowchart TD
    A[Administrador: importar padrón] --> B[Secretaría: seleccionar estudiante]
    B --> C[en_recepcion: recibir documentos]
    C --> D[en_revision: remitir al coordinador]
    D --> E{Checklist}
    E -->|Obligatorio observado| O[observado: corrección y revisión individual]
    O --> D
    E -->|Obligatorios válidos| F[en_proceso: equivalencias manuales]
    F --> G[revisado: finalizar análisis]
    G --> H[pendiente_entrega: generar informe]
    H --> I[Secretaría: registrar entrega]
    I --> J[cerrado: consulta e informe del estudiante]
    K[Registro directo del coordinador] --> D
    G -->|Sin secretaria_id: generar informe| L[terminado: flujo compatible]
```

`SolicitudWorkflowService` valida las condiciones y conserva actor, fecha, observación y etapa anterior. Los estados avanzan por acciones reales; el endpoint manual de estado está deshabilitado.

## Comprobación funcional

1. Configura requisitos diferentes para reconocimiento y homologación y asígnalos a una carrera.
2. Registra un estudiante; comprueba que identificación o correo repetidos no crean datos parciales.
3. Observa un obligatorio y después corrígelo. Valida los pendientes y comprueba el avance a análisis.
4. En Homologación comprueba que 79,99 % se rechaza y 80 % se admite. Prueba créditos insuficientes y un origen reutilizado. En Reconocimiento conserva la prueba del criterio provisional mayor a 75 %.
5. Finaliza el análisis y genera el informe. Comprueba formato, almacenamiento y estado `pendiente_entrega` para Secretaría o `terminado` para el flujo compatible. En el primer caso registra la entrega y verifica `cerrado`.
6. Ingresa como estudiante: descarga solo tras finalizar. Una URL directa anticipada devuelve 409; un expediente ajeno devuelve 404.
7. Repite la generación: conserva el archivo. Comprueba también reconocimiento sin equivalencias, con justificación y materias pendientes.
8. Desactiva una cuenta con historial: los procesos permanecen. La eliminación debe rechazarse.
