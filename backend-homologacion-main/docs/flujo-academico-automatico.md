# Flujo académico del sistema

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

## 2. Registro del estudiante

`CoordinatorStudentService` registra cuenta, antecedentes, asignación académica y solicitud de forma transaccional. El formulario solicita trámite y destino, identidad y contacto, estudios de origen y confirmación final. La identificación y el correo se comprueban antes de avanzar y nuevamente al guardar; las restricciones de la base evitan duplicados concurrentes.

La solicitud conserva su procedencia y carrera de origen. Modificar la cuenta no crea otro proceso. Para un estudiante existente hay una operación explícita de nueva solicitud; el historial anterior se conserva y no se permite duplicar un expediente activo incompatible.

Los procesos previos registrados se muestran al coordinador como información. El coordinador no declara antecedentes anteriores mediante una casilla de registro. El estudiante recibe sus credenciales cuando el envío está configurado y debe cambiar la contraseña temporal.

## 3. Revisión presencial de requisitos

Los documentos se entregan presencialmente. El estudiante consulta checklist, observaciones y progreso; no sube archivos ni envía su solicitud. Los endpoints históricos de archivos solo permiten descargas autorizadas.

El coordinador valida cada requisito con una casilla o registra una observación. Validar registra también recepción, responsable y verificación; no exige una segunda acción previa de recepción. Desmarcar vuelve a recibido cuando la etapa permite editar. La validación conjunta admite documentos seleccionados de la misma solicitud, pero excluye los observados: deben corregirse y revisarse individualmente.

Un requisito obligatorio observado lleva la solicitud a `observado`. Al recibir las correcciones pendientes vuelve a `en_revision`. Cuando todos los obligatorios cumplen recepción, validez y verificación, pasa a `en_proceso`. Validar requisitos no aprueba por sí mismo equivalencias académicas.

## 4. Análisis académico

El coordinador selecciona una malla de origen del estudiante y una malla institucional de la carrera de destino, ambas activas y con asignaturas. Registra manualmente las equivalencias; puede agrupar varias materias de origen para una de destino. No se decide equivalencia automáticamente por nombres ni mediante `similar_text`.

La similitud de cada equivalencia debe ser **mayor al 75 % y no superar el 100 %**. Se comprueba al crear, editar y finalizar; 75 % exacto no es válido. Este porcentaje es independiente de la cobertura total de la malla.

Una materia de origen no se reutiliza en otra equivalencia. Una materia de destino solo se reconoce una vez. La suma de créditos de origen debe cubrir los créditos de destino; si es insuficiente, esa equivalencia no aporta créditos reconocidos.

El backend calcula los créditos de destino reconocidos y la cobertura:

```text
cobertura = 100 × créditos reconocidos / créditos totales de destino
```

| Parámetro en `config/homologacion.php` | Valor actual | Interpretación |
| --- | ---: | --- |
| `coincidencia_minima` | 75 | La similitud debe superar este valor |
| `cobertura_parcial_minima` | 30 | Cobertura mínima para conclusión global parcial |
| `cobertura_total_minima` | 100 | Cobertura total y todas las materias cubiertas |

Sin créditos válidos o con cobertura inferior al mínimo parcial, la conclusión interna es `rechazada`; con cobertura suficiente es `parcial`; con cobertura total y todas las asignaturas cubiertas es `total`. La conclusión no es un estado del expediente ni una resolución del Consejo. Los umbrales de cobertura son configuración del sistema; no acreditan por sí mismos una normativa institucional.

La instantánea de `criterios_aplicados` conserva mallas, materias, ciclos, créditos y valores usados. El cliente no puede imponer créditos ni conclusión. Finalizar el análisis registra `revisado`. Si no hay equivalencias, debe existir una observación que explique el caso.

## 5. Informe y finalización

`TechnicalReportService` genera y guarda el PDF privado, registra su fecha y pasa a `terminado`. `AcademicReportPdf` utiliza el formato de homologación basado en el memorando de Mayco para los dos procesos de homologación; para reconocimiento utiliza el formato de cambio de malla basado en Anthony.

Se completan estudiante, identificación, procedencia, carreras, facultad, mallas, créditos, similitudes, ciclos y coordinación con los datos disponibles. El informe separa asignaturas reconocidas y pendientes de matrícula. Las recomendaciones no sustituyen los prerrequisitos ni la programación académica.

Un reconocimiento sin equivalencias puede emitir informe con materias pendientes; se presenta como «Sin asignaturas reconocidas», sin atribuir equivalencias aprobadas. El número de memorando sigue identificado como ejemplo; el nombre del decano y la base normativa particular no están configurados. Las notas ausentes se indican como N/R; no se copian las del ejemplo.

El archivo emitido no se sobrescribe. Volver a generar devuelve el mismo PDF y fecha; todavía no hay una operación de nueva versión. El estudiante solo ve el enlace y puede descargar el informe en `terminado` o `listo`. En otros estados el backend bloquea la descarga aunque exista un PDF antiguo.

Los expedientes históricos en `en_consejo` conservan el registro de resolución institucional externa y el cierre a `listo`. Esa resolución firmada se carga como PDF; no se genera con el memorando académico.

## Estados y archivos responsables

```mermaid
flowchart TD
    A[CoordinatorStudentService: registro] --> B[en_revision]
    B --> C[CoordinatorDocumentService: checklist]
    C -->|Obligatorio observado| D[observado]
    D -->|Corrección recibida| B
    C -->|Obligatorios validados| E[en_proceso]
    E --> F[AcademicAnalysisService: equivalencias y resultado]
    F --> G[revisado]
    G --> H[TechnicalReportService + AcademicReportPdf]
    H --> I[terminado: PDF guardado]
    I --> J[Estudiante: descarga autorizada]
```

`SolicitudWorkflowService` valida las condiciones y conserva actor, fecha, observación y etapa anterior. Los estados avanzan por acciones reales; el endpoint manual de estado está deshabilitado.

## Comprobación funcional

1. Configura requisitos diferentes para reconocimiento y homologación y asígnalos a una carrera.
2. Registra un estudiante; comprueba que identificación o correo repetidos no crean datos parciales.
3. Observa un obligatorio y después corrígelo. Valida los pendientes y comprueba el avance a análisis.
4. Registra una equivalencia con 75 %: debe rechazarse. Prueba una superior a 75 %, créditos insuficientes y un origen reutilizado.
5. Finaliza el análisis y genera el informe. Comprueba formato, almacenamiento y estado `terminado`.
6. Ingresa como estudiante: descarga solo tras finalizar. Una URL directa anticipada devuelve 409; un expediente ajeno devuelve 404.
7. Repite la generación: conserva el archivo. Comprueba también reconocimiento sin equivalencias, con justificación y materias pendientes.
8. Desactiva una cuenta con historial: los procesos permanecen. La eliminación debe rechazarse.
