# Flujo académico automático

## Cambios de comportamiento

- La cédula se valida en Laravel y en los formularios de usuarios y estudiantes: 10 dígitos, provincia 01–24 o 30, tercer dígito 0–5 y verificador módulo 10. Los pasaportes conservan su validación anterior. No se consulta el Registro Civil ni se modifican identificaciones o contraseñas existentes.
- El administrador ya no tiene menú ni vista de Solicitudes. Sus endpoints administrativos se conservan.
- El alcance del coordinador se obtiene de `solicitudes.coordinador_id`. Compartir carrera no permite consultar documentos, comparaciones, resultados, informes ni solicitudes de otro coordinador. Los recursos ajenos responden 404; las rutas de otro rol responden 403.
- Registrar al estudiante crea su cuenta, antecedente, asignación, solicitud y checklist en una transacción. El formulario incluye `tramite_proceso_id`. Debe existir un requisito obligatorio activo para esa carrera y trámite; de lo contrario se devuelve 409 sin crear la cuenta. Para clientes antiguos que omitan el trámite se utiliza el primero que tenga requisitos configurados.
- Actualizar al estudiante no crea otra solicitud. La procedencia y las carreras no pueden cambiar durante un expediente activo.
- El estudiante consulta solicitudes y descarga archivos propios; creación, edición y envío están bloqueados con 403. Puede seguir consultando su perfil y gestionando las opciones personales existentes.

## Estados y acciones

| Acción real | Estado resultante | Registro automático |
| --- | --- | --- |
| El coordinador registra al estudiante | `en_revision` | Responsable y fecha de creación del expediente |
| Observa un documento obligatorio | `observado` | Observación y notificación existentes |
| Registra nuevamente el documento corregido | `en_revision` | Corrección documental |
| Aprueba todos los documentos obligatorios y sus verificaciones | `en_proceso` | Requisitos aprobados; habilita análisis académico |
| Compara las mallas completas | `revisado` | Créditos y cobertura calculados, responsable y fecha |
| Genera el informe PDF | `terminado` | Informe generado y cierre del proceso |

`en_proceso` se conserva como subetapa de análisis dentro de la revisión para mantener compatibilidad con la arquitectura existente. El resultado (total, parcial o rechazado) es independiente del avance: también se genera informe y se termina un análisis rechazado. Repetir la generación devuelve el mismo archivo y fecha, sin duplicar historial. El cambio manual de estado devuelve 409.

Los expedientes antiguos conservan sus estados e informes. Los que ya estaban aprobados terminan automáticamente al generar o recuperar su informe existente. Los que ya estaban en Consejo conservan el registro de resolución y cierre `en_consejo → listo`. Un informe existente no se sobrescribe. Terminar el análisis académico no equivale a emitir una resolución del Consejo.

## Reglas propuestas de comparación

Configuración: [`config/homologacion.php`](../config/homologacion.php). **Estos valores requieren ratificación académica de la institución.**

| Configuración | Valor | Uso |
| --- | ---: | --- |
| `coincidencia_minima` | 80 | Porcentaje mínimo de similitud entre nombres de asignaturas |
| `cobertura_parcial_minima` | 30 | Cobertura mínima de créditos de destino para resultado parcial |
| `cobertura_total_minima` | 100 | Cobertura de créditos necesaria para resultado total; también deben cubrirse todas las asignaturas |

Se normalizan mayúsculas, acentos, puntuación y espacios. Los nombres iguales obtienen 100%; los demás se comparan con `similar_text`. Números o niveles romanos distintos impiden el emparejamiento automático (Matemática I no equivale a Matemática II). Los códigos pueden variar entre universidades y no se utilizan como prueba de equivalencia.

Se ordenan las coincidencias por mayor similitud y se asigna cada materia una sola vez, con desempate estable por ID. Se reconocen los créditos de **destino**, sin ponderarlos por la similitud ni duplicarlos. La cobertura es `100 × créditos de destino reconocidos / créditos totales de la malla de destino`. Se decide con el valor sin redondear y se guarda con dos decimales.

- Sin equivalencias o cobertura inferior al 30%: `rechazada` (Rechazado).
- Cobertura desde el 30% que no cumple las condiciones de total: `parcial`.
- Cobertura del 100% y todas las materias de destino cubiertas: `total`.

Ejemplo: una malla de destino de 40 créditos con 12 reconocidos obtiene 30% y resultado parcial. Con 8 reconocidos obtiene 20% y resultado rechazado. Los créditos de las equivalencias se conservan en el resumen aunque el resultado global sea rechazado.

La similitud de nombres es una regla computacional propuesta; no verifica contenidos completos de sílabos ni una normativa institucional. Conviene ratificar tanto esta forma de identificar equivalencias como los umbrales antes de usar el resultado como decisión académica definitiva. Se guarda una instantánea de criterios, mallas y asignaturas para que cambios posteriores en los catálogos no alteren el análisis documentado.

## API

Rutas relativas a `/api/v1`; requieren Sanctum, cuenta activa y contraseña cambiada.

- `POST /coordinator/students`: el cuerpo habitual incluye `tramite_proceso_id`; crea también la solicitud. La respuesta del usuario mantiene su contrato anterior.
- `POST /coordinator/solicitudes/{id}/compare-curricula`: recibe `malla_origen_id`, `malla_destino_id` y `observacion` opcional, hasta 2000 caracteres. Exige documentación aprobada, mallas activas con materias y créditos de destino positivos. Origen debe pertenecer al estudiante y destino a la carrera de la solicitud. Devuelve 201 con el resultado; repetirlo tras completar el análisis devuelve 409.
- `POST /coordinator/solicitudes/{id}/technical-report`: genera el informe y termina el proceso; `GET` descarga su PDF privado.
- `GET /student/solicitudes/{id}/informe/download`: descarga el informe propio.
- `POST /student/solicitudes`, `PATCH /student/solicitudes/{id}` y `POST /student/solicitudes/{id}/enviar`: 403 para el propietario; operaciones sobre expedientes ajenos mantienen 404.
- `POST /coordinator/solicitudes/{id}/state`: 409; el avance es automático.

Los endpoints anteriores de comparación por asignatura se conservan por compatibilidad. Crear, modificar o eliminar una comparación recalcula el borrador sin aceptar créditos ni conclusiones arbitrarias. Finalizar con `/result` calcula el resultado en el servidor y registra `revisado`. La interfaz utiliza la comparación automática de mallas completas.

## Migración y compatibilidad

Nueva migración: `2026_10_05_022544_add_automatic_analysis_to_resultados_solicitud.php`.

La columna `coordinador_id` ya existía. Se agrega un índice `(coordinador_id, id)` y se preservan los responsables existentes. Solo los responsables nulos se recuperan desde un resultado académico previo o desde una única asignación del estudiante a esa carrera. Los casos ambiguos quedan intactos para asignación administrativa; no se elige un coordinador arbitrariamente.

`resultados_solicitud` recibe referencias opcionales a ambas mallas, cobertura, créditos de destino, observación y criterios con su instantánea. Se agregan los estados `revisado` y `terminado`. La reversión elimina los campos nuevos y el índice, pero conserva los estados utilizados y los responsables recuperados para no destruir el historial. No debe revertirse en producción si se necesita conservar las instantáneas nuevas.

La migración se ejecutó en la base local, sin `migrate:fresh` ni reinicio de usuarios. Había cinco solicitudes y ninguna quedó sin coordinador. No se instalaron dependencias adicionales; el PDF usa fuentes estándar Helvetica y papel A4, compatible con Windows 11/XAMPP.

## Prueba manual

1. Administrador: comprueba que no existe la opción Solicitudes y que `#/solicitudes` muestra sección no disponible. Crea dos coordinadores asignados a la misma carrera.
2. Coordinador A: configura los requisitos obligatorios del trámite, incluyendo PDF de ejemplo si corresponde.
3. Registra un estudiante con cédula válida, correo único, carrera, modalidad, procedencia, ciclo y trámite. Sin requisitos configurados debe aparecer el mensaje de configuración y no debe crearse la cuenta.
4. El estudiante ingresa con correo y cédula, cambia su contraseña y consulta su solicitud automáticamente creada. No debe ver botones para crear, editar o enviar; sí verá checklist, observaciones e historial.
5. Coordinador B: la solicitud de A no debe aparecer. Consultar su ID, documentos, resultado o informe debe devolver 404.
6. Coordinador A: registra entrega presencial y valida los requisitos obligatorios. Con un requisito pendiente no puede comparar; al completar las validaciones aparece Análisis académico.
7. En Mallas, registra origen del estudiante y destino institucional con materias y créditos. No se solicita carga horaria. Prueba nombres equivalentes, acentos y una materia sin equivalencia.
8. En la solicitud elige ambas mallas y presiona Comparar mallas automáticamente. Comprueba créditos, cobertura, conclusión e historial `revisado`, sin recarga de la página.
9. Genera el informe: debe aparecer `terminado`. Comprueba encabezado, estudiante, carreras, tabla de créditos, materias sin equivalencia, resultado, observaciones, firmas y páginas.
10. Repite la generación: mismo PDF y mismo historial. El estudiante puede descargar su informe; otro estudiante o coordinador no puede.

Para verificar automáticamente:

```powershell
cd C:\PROYECTOS\homologacion-ueb\backend-homologacion-main
php artisan migrate --no-interaction
php artisan test --compact
php vendor/bin/pint --dirty --format agent

cd ..\frontend-homologacion-ueb-main
npx.cmd tsc --noEmit
npm.cmd test
npm.cmd run build
npm.cmd run test:browser
```

Las pruebas backend usan exclusivamente `homologacion_ueb_test` en PostgreSQL. La prueba Chrome/Edge usa API simulada y no modifica datos reales.

Verificación final: 267 pruebas backend con 1869 comprobaciones, 8 pruebas frontend y una prueba de navegador de los tres roles, todas aprobadas. También pasaron TypeScript (`tsc --noEmit`), la compilación de Next.js y Laravel Pint. La migración local quedó aplicada y la segunda ejecución no encontró migraciones pendientes.

## Archivos modificados y nuevos

### Backend Laravel

- `README.md`
- `app/Http/Controllers/Api/Coordinator/ComparisonController.php`
- `app/Http/Controllers/Api/Coordinator/SolicitudStateController.php`
- `app/Http/Controllers/Api/Coordinator/StudentController.php`
- `app/Http/Controllers/Api/Student/ResolutionController.php`
- `app/Http/Controllers/Api/Student/SolicitudController.php`
- `app/Http/Requests/Api/Coordinator/CompareCurriculaRequest.php`
- `app/Http/Requests/Api/Coordinator/SaveStudentRequest.php`
- `app/Http/Requests/Api/Coordinator/StoreAnalysisResultRequest.php`
- `app/Http/Requests/Api/Student/StoreSolicitudRequest.php`
- `app/Http/Requests/Api/Student/UpdateSolicitudRequest.php`
- `app/Http/Resources/Api/AnalysisResultResource.php`
- `app/Http/Resources/Api/StudentSolicitudResource.php`
- `app/Models/ResultadoSolicitud.php`
- `app/Rules/CedulaEcuatoriana.php`
- `app/Rules/IdentificationNumber.php`
- `app/Services/AcademicAnalysisService.php`
- `app/Services/AcademicReportPdf.php`
- `app/Services/CoordinatorAccessService.php`
- `app/Services/CoordinatorStudentService.php`
- `app/Services/SolicitudWorkflowService.php`
- `app/Services/StudentSolicitudService.php`
- `app/Services/TechnicalReportService.php`
- `config/homologacion.php`
- `database/factories/UserFactory.php`
- `database/migrations/2026_10_05_022544_add_automatic_analysis_to_resultados_solicitud.php`
- `database/seeders/EstadoSolicitudSeeder.php`
- `docs/api.md`
- `docs/arquitectura-backend.md`
- `docs/flujo-academico-automatico.md`
- `docs/guia-frontend.md`
- `docs/openapi.json`
- `routes/api.php`
- `tests/Feature/Admin/UserManagementTest.php`
- `tests/Feature/AutomaticAcademicWorkflowTest.php`
- `tests/Feature/AutomaticAnalysisMigrationTest.php`
- `tests/Feature/CedulaEcuatorianaTest.php`
- `tests/Feature/Coordinator/TechnicalReportTest.php`
- `tests/Feature/Coordinator/WorkflowResolutionTest.php`
- `tests/Feature/CoordinatorRequirementsTest.php`
- `tests/Feature/CoordinatorStudentOriginTest.php`
- `tests/Feature/EmailCredentialsTest.php`
- `tests/Feature/EndToEndHomologacionTest.php`
- `tests/Feature/HomologacionDomainTest.php`
- `tests/Feature/PresentialManagementTest.php`
- `tests/Feature/RequirementCompletionTest.php`
- `tests/Feature/Student/DocumentWorkflowTest.php`
- `tests/Feature/Student/SolicitudWorkflowTest.php`
- `tests/Feature/Student/StudentWorkflowTestCase.php`

### Frontend Next.js

- `app/page.tsx`
- `components/app/shell.tsx`
- `lib/cedula.test.mjs`
- `lib/cedula.ts`
- `lib/coordinator-ui.browser.mjs`
- `lib/format.ts`
- `views/admin/solicitud-detalle.tsx` (vista eliminada)
- `views/admin/usuarios.tsx`
- `views/coordinator/estudiantes.tsx`
- `views/coordinator/solicitud-detalle.tsx`
- `views/dashboard.tsx`
- `views/student/solicitud-detalle.tsx`
- `views/student/solicitudes.tsx`

