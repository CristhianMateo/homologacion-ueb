# Resumen de cambios: interfaz y flujo académico

Fecha: 6 de octubre de 2026. Commit de implementación: `46c9242`.
Rama publicada: `mejora/flujo-presencial`.

## Objetivo

Hacer más clara la interfaz de los tres roles, separar reconocimiento y homologación, simplificar el registro de estudiantes y permitir que el administrador configure y asigne requisitos precargados sin repetir trabajo.

## Qué cambió para cumplir lo solicitado

| Solicitud | Cambio implementado |
| --- | --- |
| Mantener una interfaz legible y consistente | Se ajustaron tipografía Manrope, contraste, jerarquía, tamaños, espaciados e iconos. El escritorio se hizo más compacto para usarlo al 100 % de zoom. |
| Mejorar el acceso | Se reorganizó el formulario en una tarjeta con identidad UEB y mascota, y se ajustaron sus dimensiones y estilos de campos. |
| Evitar accesos repetidos a notificaciones | Se retiró la opción duplicada del menú lateral; se conserva el acceso de la campana. |
| Entender documentos y seguimiento | Se mejoraron checklist, estados, observaciones e historial. Las observaciones destacan qué corregir. |
| Registrar estudiantes de forma intuitiva | Se organizó el registro en cuatro pasos: trámite y destino, datos personales, estudios de origen y revisión. El resumen distingue identificación y contacto. |
| Detectar datos duplicados antes de continuar | Se añadió validación de identidad contra el backend antes de salir del paso de datos, además de la validación final al guardar. Los errores de campos se muestran junto al campo correspondiente. |
| Separar los procesos | Primero se elige Homologación o Reconocimiento. Homologación despliega sus dos modalidades; Reconocimiento corresponde a malla a malla. |
| Mantener coherencia con la institución de origen | La homologación entre carreras UEB requiere procedencia interna; la homologación desde otra institución requiere procedencia externa. El backend rechaza combinaciones incoherentes. |
| Permitir la misma carrera de origen y destino | Se permite seleccionarlas iguales; la elección no implica aprobación automática de equivalencias. |
| No hacer que el coordinador declare antecedentes de procesos | Se retiró esa declaración del registro. Los avisos se basan en solicitudes realmente guardadas en el sistema. |
| Configurar requisitos precargados | El administrador tiene creación, consulta, edición y eliminación de plantillas; cada plantilla se clasifica por proceso. |
| Asignar requisitos rápidamente | Se puede filtrar por facultad, buscar y seleccionar carreras, elegir requisitos y asignarlos a varias carreras para un trámite. No se duplican requisitos ni se sobrescriben ajustes existentes. |
| Corregir seleccionar todos | La selección opera sobre requisitos activos del proceso elegido. Los precargados sin clasificar tienen una acción explícita para incorporarlos y seleccionarlos. |
| Mantener control por carrera | Cada carrera recibe su lista; el coordinador puede ajustar los requisitos de sus carreras. La consulta de asignaciones del administrador quedó secundaria y plegable. |
| Revisar equivalencias manualmente | El coordinador selecciona las materias; se permite agrupar varias materias de origen para un destino. El servidor calcula créditos y cobertura y evita reutilizaciones incompatibles. |
| Conservar el origen de cada expediente | Las solicitudes nuevas guardan carrera y procedencia de origen, para que editar los antecedentes actuales no altere ese contexto. |

La clasificación `reconocimiento → malla_a_malla` ya existía en el código anterior; la interfaz ahora la presenta de forma explícita. Esta organización técnica no sustituye la aprobación institucional de la nomenclatura o de los requisitos académicos.

## Migraciones incluidas

Todas están en `database/migrations/` y se ejecutan en el orden de sus nombres.

| Archivo | Efecto y tratamiento de datos |
| --- | --- |
| `2026_10_06_030528_add_separate_names_to_users_table.php` | Añade `nombres` y `apellidos` opcionales a `users`. Conserva `nombres_completos`; no divide automáticamente los nombres históricos. |
| `2026_10_06_034552_group_requirements_by_career.php` | Añade `origen_configuracion`. Copia los requisitos generales a las carreras cuando no existe un requisito del mismo nombre y trámite, y desactiva los generales originales. Su reversión elimina la columna, pero no deshace esas copias ni reactiva los originales. |
| `2026_10_06_051244_add_grouped_origins_to_comparisons.php` | Crea `comparacion_asignatura_origen`, con claves foráneas, para agrupar materias de origen. Migra las comparaciones existentes a esa relación y conserva su campo original. |
| `2026_10_06_052020_preserve_academic_origin_on_solicitudes.php` | Añade `carrera_origen` y `procedencia_origen` opcionales a `solicitudes`. No completa retroactivamente esos campos en solicitudes históricas. |
| `2026_10_06_052604_add_declared_prior_process_to_users.php` | Añade `tiene_proceso_previo` y `detalle_proceso_previo`. Son campos remanentes de una propuesta inicial: el registro del coordinador prohíbe recibirlos y el flujo final no permite declarar antecedentes con ellos. |
| `2026_10_06_061520_create_requirement_templates_table.php` | Crea `requirement_templates` y carga seis documentos iniciales con indicaciones de entrega presencial. Son una biblioteca editable, no una validación normativa de requisitos. |
| `2026_10_06_065005_add_process_type_to_requirement_templates.php` | Añade `tipo_tramite` opcional y cambia la unicidad del nombre por la combinación proceso/nombre. Los registros anteriores quedan sin clasificar hasta incorporarlos a un proceso. |

La biblioteca de plantillas y los requisitos ya asignados son registros separados: editar o eliminar una plantilla no modifica automáticamente las copias asignadas. Los expedientes existentes conservan su checklist; las nuevas solicitudes usan los requisitos activos configurados para su carrera y trámite.

## Backend y controles

- Nuevos endpoints autenticados para administrar plantillas, incorporarlas a un proceso y asignarlas en lote.
- Validación de cédula y pasaporte con reglas distintas, correo único y formato del celular.
- Nombres y apellidos separados, organización de facultad/carrera y validaciones de cuentas de coordinadores.
- Restricción de solicitudes y estudiantes al coordinador correspondiente, incluso si varios coordinadores comparten carrera.
- El registro crea cuenta, antecedentes, matrícula, solicitud y checklist dentro del flujo transaccional; una validación fallida no debe dejar una cuenta incompleta.
- Los resultados académicos se calculan en el servidor; el cliente no decide los créditos ni la conclusión. Se conservan los umbrales configurados en `config/homologacion.php`.
- Se retiró el controlador de ejemplos documentales en PDF del flujo de requisitos para ajustarlo a la entrega y revisión presencial.

## Verificación realizada

- Suite completa del backend: 283 pruebas ejecutadas; inicialmente 282 pasaron y una falló por datos de prueba incompatibles con la nueva procedencia interna.
- Se corrigió ese escenario para usar procedencia interna y carrera de origen cuando corresponde. El archivo afectado se volvió a ejecutar: 13 pruebas aprobadas, 252 aserciones. No se volvió a ejecutar toda la suite después de esa corrección de datos de prueba.
- Frontend: 9 pruebas aprobadas, revisión TypeScript sin errores y compilación de producción correcta.
- Formato PHP verificado con Laravel Pint y cambios comprobados con `git diff --check`.
- Estas comprobaciones locales no equivalen a una prueba completa de los cambios en producción.

## Correo configurado en Dokploy

Se configuró SMTP del dominio de correo con conexión SMTPS en puerto 465 y se activó `STUDENT_MAIL_NOTIFICATIONS=true`. El despliegue terminó correctamente, con backend saludable y worker iniciado. El usuario confirmó que recibió el correo de recuperación de contraseña.

El envío de credenciales al registrar un estudiante y las notificaciones de cambios de estado están preparados en la aplicación, pero no se confirmó aquí una prueba real de ambos flujos. Las contraseñas, claves y archivos `.env` no se incluyen en este documento ni en el commit.

## Estado de publicación y pasos antes de producción

Dokploy está configurado con el repositorio `CristhianMateo/homologacion-ueb`, rama `main` y archivo `compose.production.yml`. Autodeploy aparece activado; no se verificó el webhook de GitHub.

Los cambios de implementación se publicaron en `mejora/flujo-presencial`; no se integraron en `main`. La configuración SMTP se aplicó al despliegue existente de `main` por separado.

Antes de integrar la rama de mejoras:

1. Respaldar la base de datos y los documentos privados.
2. Probar las migraciones y los flujos de los tres roles en un entorno separado.
3. Revisar las plantillas y clasificarlas según el proceso; confirmar los requisitos académicos con la institución.
4. Acordar el momento del despliegue, ya que actualizar `main` podría activarlo automáticamente.

El servicio `migrate` de Compose ejecuta las migraciones pendientes con `php artisan migrate --force --no-interaction`. No usar `migrate:fresh` en producción. Volver al código anterior no revierte automáticamente la base de datos; algunas migraciones transforman datos y requieren un plan de restauración.


## Actualización del 7 de octubre: correcciones e informes por proceso

- Las cuentas con historial académico o referencias que deben conservarse permiten desactivación, pero no eliminación. La interfaz oculta la acción y el backend conserva la protección ante llaves foráneas.
- El checklist de coordinación usa una casilla de validación por documento, conserva las observaciones e incorpora validación conjunta. La recepción y el avance del estado se registran automáticamente cuando corresponde.
- Las equivalencias requieren similitud estrictamente mayor al 75 %. Se valida al registrar, editar y finalizar el análisis, incluidos registros antiguos que no cumplan la regla.
- Se corrigieron las alertas temporales, la distribución de los iconos en formularios y los enlaces de las notificaciones hacia la solicitud. Se mejoró el formato del correo de seguimiento.
- El PDF académico usa formatos diferenciados de homologación y reconocimiento, basados en los dos memorandos facilitados. El modelo de homologación sirve tanto para carreras de la UEB como para otra universidad, con la procedencia real del expediente.
- El informe completa estudiante, identificación, institución y carrera de origen, carrera y facultad de destino, mallas evaluadas, créditos, coincidencias, ciclos y coordinación. Las materias reconocidas y pendientes provienen del análisis; los ciclos también se conservan en su instantánea.
- Se permite emitir el informe de reconocimiento sin equivalencias cuando existe una revisión documentada. Esto no acredita asignaturas ni elimina la validación de similitud de las equivalencias registradas.
- El archivo y su fecha se guardan al generar el informe. Las descargas posteriores conservan el PDF emitido, aunque después se editen datos. Los documentos emitidos anteriormente no se sobrescriben.
- La numeración del memorando es provisional y está marcada como ejemplo. El nombre del decano y las referencias normativas específicas siguen pendientes de configuración; las notas ausentes se muestran como N/R. No se copian nombres, notas ni resoluciones particulares de los estudiantes de ejemplo.
- Estos cambios no requieren nuevas migraciones ni dependencias. Se mantiene por separado el registro del PDF firmado de resolución institucional.

Verificación de esta actualización: suite completa del backend con 292 pruebas y 2085 aserciones aprobadas; frontend con 9 pruebas aprobadas, TypeScript sin errores y compilación de producción correcta. Se revisaron visualmente ambos PDF con datos de prueba y se verificó la paginación de equivalencias extensas.

La descarga del informe para el estudiante se habilita únicamente en los estados `terminado` o `listo`. En otros estados se oculta el enlace y el backend devuelve 409 aunque exista un PDF histórico, manteniendo el archivo intacto y el control de propiedad del expediente.
