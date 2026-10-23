# Base de datos

PostgreSQL es el motor definitivo. `.env.example` contiene la plantilla de conexión y `phpunit.xml` fuerza una base exclusiva `homologacion_ueb_test`.

## Preparación local

```sh
createdb backend_homologacion
createdb homologacion_ueb_test
php artisan migrate --seed
php artisan migrate:status
```

Nunca ejecutes `migrate:fresh` sobre una base compartida o productiva. Las credenciales reales solo pertenecen a `.env` o al gestor de secretos; no deben versionarse.

Los comandos `createdb` requieren acceso administrativo y deben usar el host/usuario apropiados para cada equipo. Ambas bases deben pertenecer al usuario de conexión configurado. El servidor local puede ser PostgreSQL 17 (verificado); no es necesario instalar PostgreSQL 18 para esta entrega. Las pruebas heredan host, puerto y credenciales del entorno, pero fuerzan la base `homologacion_ueb_test`. Ejecutar `php artisan config:clear` antes de pruebas si existía configuración cacheada.

## Roles

La fuente de verdad es:

```text
roles(id, nombre UNIQUE, timestamps)
user_has_rol(user_id, rol_id, timestamps, PRIMARY KEY(user_id, rol_id))
```

Los valores sembrados son `administrador`, `secretaria`, `coordinador` y `estudiante`. La migración correctiva copia asignaciones históricas desde `model_has_roles`, normaliza nombres y elimina esa tabla para impedir dos fuentes de verdad.

## Integridad y concurrencia

Las claves foráneas protegen propietarios y relaciones. Existen restricciones únicas para correo, cédula, roles, asignaciones de rol, Coordinador–Carrera, Estudiante–Coordinación, requisitos por solicitud, comparaciones, resultado, resolución y número de resolución. Los servicios bloquean la solicitud o documento antes de decisiones críticas; la base actúa como última barrera ante carreras concurrentes.

## Seeders

Los seeders idempotentes crean roles, tipos de trámite/proceso, estados documentales, estados de solicitud y combinaciones habilitadas. El administrador inicial solo se crea con todas las variables `INITIAL_ADMIN_*`. Los datos de demostración se limitan a entornos local/testing.

## Archivos y respaldo

La base guarda metadatos y rutas privadas; los binarios viven en `storage/app/private`. Un respaldo operativo debe incluir PostgreSQL y ese almacenamiento en un punto temporal coherente. Deben probarse restauraciones antes de producción.

## Entidades del dominio

| Grupo | Tablas principales | Relación y función |
| --- | --- | --- |
| Identidad | `users`, `roles`, `user_has_rol`, `personal_access_tokens` | Cuenta, roles y accesos Bearer |
| Organización | `facultades`, `carreras`, `modalidades`, `coordinador_carreras` | Oferta académica y alcance de coordinación |
| Secretaría y padrón | `secretaria_carreras`, `student_registers`, `student_imports`, `movimientos_expediente` | Alcance por carrera, padrón sin cuenta obligatoria, lotes de importación y auditoría administrativa |
| Procedencia | `antecedentes_academicos` | Estudios de origen; la solicitud conserva su procedencia y carrera |
| Procesos y requisitos | `tipos_tramite`, `tipos_proceso`, `tramite_proceso`, `requirement_templates`, `documentos_requeridos_proceso` | Combinaciones habilitadas y configuración documental |
| Expediente | `solicitudes`, `historial_estados_solicitud` | Estudiante, coordinación responsable, carrera y trazabilidad |
| Documentación | `solicitud_documentos`, `observaciones_documentacion`, `verificaciones_documento`, `historial_documentos` | Checklist con copia de configuración, observaciones y auditoría |
| Mallas | `mallas_curriculares`, `asignaturas_creditos`, `temas_silabo_asignaturas` | Materias de origen y destino |
| Equivalencias | `comparaciones_asignatura`, `comparacion_asignatura_origen` | Equivalencia y agrupación de materias de origen |
| Cierre | `resultados_solicitud`, `resoluciones_solicitud` | Resultado calculado, instantánea e informe; resolución externa histórica |
| Operación | `notifications`, `jobs`, `failed_jobs` | Avisos internos y cola |

Los nombres físicos completos y restricciones se verifican en `database/migrations` y `app/Models`; no se crean tablas desde esta documentación.

## Conservación del historial

No eliminar cuentas con solicitudes, antecedentes o referencias académicas: utilizar `cuenta_activa=false`. El servicio comprueba referencias y la base conserva sus llaves foráneas. Desactivar no borra expedientes, informes ni auditoría. Eliminar una plantilla de biblioteca no elimina las copias asignadas a carreras o solicitudes.

`resultados_solicitud.criterios_aplicados` conserva criterios, mallas, asignaturas y ciclos usados. `ruta_informe_tecnico` e `informe_generado_at` identifican el archivo emitido. Cambiar un catálogo posteriormente no regenera el informe.

## Migraciones

`database/migrations` es el registro ejecutable y ordenado del esquema: incluye roles, configuración de procesos, asignaciones, solicitudes, revisión documental, mallas, resultados, informes y biblioteca de requisitos. Comprueba qué está aplicado con `php artisan migrate:status`; actualiza con `php artisan migrate --force --no-interaction` en producción. Los seeders no sustituyen el historial de migraciones.

Una reversión de código no deshace el esquema ni los datos transformados por migraciones. Respaldar y restaurar debe contemplar conjuntamente PostgreSQL y el almacenamiento privado. Los ajustes de formato de informe y de disponibilidad de descarga no añaden nuevas migraciones.

## Incorporación de Secretaría

La migración `2026_10_23_031944_add_secretary_workflow` añade el rol y los estados `en_recepcion`, `pendiente_entrega` y `cerrado`, crea las cuatro tablas indicadas y añade `secretaria_id`, `remitido_at` y `cerrado_at` a solicitudes y `registrado_por_id` a resoluciones. Las referencias nuevas restringen eliminaciones; no se borran expedientes antiguos ni se les asigna Secretaría automáticamente.

El padrón tiene identificación y correo únicos. Cada registro pertenece actualmente a una carrera y puede enlazarse con una cuenta de estudiante. Validar CSV guarda un lote de vista previa, no estudiantes ni cuentas; confirmar inserta las filas nuevas válidas. Las vistas previas caducan a la hora; confirmar un lote ya confirmado devuelve el resultado previo.

Las asignaturas CSV se agregan a una malla de origen o institucional ya seleccionada. No añaden tablas: la importación reutiliza `asignaturas_creditos`, conserva registros existentes equivalentes y bloquea conflictos. La confirmación revalida el archivo y guarda en una transacción.
