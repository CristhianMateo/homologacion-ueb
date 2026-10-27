# Resumen del sistema y limpieza para pruebas

Fecha: 26 de octubre de 2026, hora de Ecuador. Instalación local, rama `feat/validacion-octubre`.

## Limpieza realizada

Se eliminaron los usuarios y sus procesos según la solicitud del usuario, conservando exclusivamente `administrador.demo@example.test` (ID 3). La cuenta completa del Administrador, incluida su contraseña almacenada, se comparó antes y después: no cambió. No se crearon usuarios nuevos.

| Dato | Antes | Después |
| --- | ---: | ---: |
| Usuarios | 14 | 1 Administrador |
| Solicitudes | 5 | 0 |
| Mallas personales de estudiantes | 2 | 0 |
| Mallas institucionales | 5 | 5 |
| Asignaturas | 13 | 7 institucionales |
| Trabajos pendientes de cola | 27 | 0 |

También quedaron vacíos los antecedentes de estudiantes, padrón e importaciones, asignaciones de Coordinación/Secretaría/Decanato, comparaciones, resultados, resoluciones, expedientes, documentos de procesos, historiales, movimientos y notificaciones. Se retiraron del almacenamiento activo los dos PDF de informes existentes. Los tokens de usuarios eliminados se borraron; se conservaron los del Administrador.

Se conservaron los catálogos: 29 carreras, 7 facultades, 3 modalidades, 5 roles, estados, tipos de trámite/proceso, 15 requisitos configurados y 6 modelos de requisitos. Las cinco mallas institucionales y sus siete asignaturas mantuvieron su contenido. Su referencia obligatoria de creador pasó al Administrador para poder eliminar los coordinadores anteriores; los autores originales quedaron registrados en el respaldo.

La eliminación de datos se ejecutó en una transacción, con las claves foráneas activas y bloqueo de escrituras concurrentes. Los archivos se apartaron a recuperación privada y se preparó su restauración si fallaba la transacción. Después se comprobaron consultas independientes: únicamente queda el Administrador; los procesos están vacíos y no hay tokens, sesiones, roles, asignaturas o mallas huérfanos en las relaciones revisadas. La aplicación salió del modo mantenimiento.

Respaldo privado previo, con hashes comprobados y archivo PostgreSQL legible:

`C:\Users\Edgar\AppData\Local\Temp\homologacion-ueb-antes-limpieza-usuarios-20261026-111108`

Contiene base, documentos, clave de aplicación y manifiesto. Se añadieron el plan, resultado y script de limpieza para auditoría, además de los PDF retirados. El respaldo conserva los datos anteriores para recuperación y no forma parte del repositorio.

Esta operación afectó únicamente a `backend_homologacion`, PostgreSQL local en `127.0.0.1:5433`. No se modificó una base de servidor ni se realizó despliegue.

## Roles

| Rol | Responsabilidad |
| --- | --- |
| Administrador | Usuarios, roles, facultades, carreras, modalidades, asignaciones, requisitos, carga del padrón y plantillas institucionales. |
| Coordinador | Estudiantes y expedientes de su coordinación, mallas, checklist de Homologación, comparación académica, informe y firma; inicia Reconocimiento y recibe el resultado final de Homologación. |
| Secretaría del Decanato | Inicia Homologación desde el padrón, recibe requisitos, remite a Coordinación, confirma recepción del informe firmado, registra la decisión del Consejo, prepara la resolución y realiza la remisión final. |
| Decano | Revisa los expedientes de sus facultades, devuelve resoluciones con observaciones o firma la versión correspondiente. |
| Estudiante | Establece su contraseña mediante invitación, consulta estado, observaciones, historial, notificaciones y documentos autorizados de su trámite. |

## Flujo para comenzar desde cero

1. Entrar con el Administrador conservado y su contraseña actual.
2. Crear Coordinador, Secretaría y Decano. Asignar carreras a Coordinador/Secretaría y facultades al Decano. Comprobar que cada carrera tenga facultad y modalidad habilitadas.
3. Revisar requisitos de Homologación, ciclos y mallas institucionales conservadas. Completar las asignaturas necesarias para la prueba.
4. Importar el padrón con la plantilla CSV: identificación, nombres, apellidos, correo, celular opcional y carrera obligatoria. Revisar el resumen antes de confirmar. El Coordinador importa únicamente sus carreras.
5. Completar el ciclo del estudiante cuando corresponda. La importación carga el padrón; al iniciar el trámite se vincula o crea su cuenta y se prepara la invitación segura para establecer contraseña.
6. En Administración → Plantillas institucionales, cargar los DOCX oficiales del informe, Formato V y resolución por carrera/procedimiento. Añadir los marcadores indicados, revisar la vista previa y confirmar su validación institucional.
7. Elegir el procedimiento y seguir su recorrido. Para completar las etapas de firma y correo deben estar configurados los servicios reales descritos más abajo.

## Homologación

1. Secretaría selecciona al estudiante del padrón y registra carrera, modalidad, Coordinador, procedencia y datos académicos.
2. Recibe los requisitos obligatorios y remite el expediente al Coordinador.
3. El Coordinador revisa el checklist conjunto. Puede observar requisitos y solicitar correcciones; la revisión se guarda de manera conjunta.
4. Se seleccionan malla de origen y destino y se guardan las equivalencias una por una o dos por una, sus créditos y resultados. La comparativa permite revisar el análisis y generar el Formato V con plantilla validada.
5. El Coordinador prepara el informe institucional, edita los apartados autorizados, revisa el PDF y firma la versión definitiva.
6. Envía el informe firmado a Secretaría. Esta confirma su recepción sin duplicar registros y puede devolverlo para una nueva versión antes de registrar el Consejo.
7. Secretaría registra el resultado real del Consejo Directivo, su fecha y referencia. El sistema registra esa decisión; no la toma automáticamente por el Consejo.
8. Secretaría elabora y previsualiza la resolución y la remite, junto con el informe firmado, al Decano de la facultad.
9. El Decano revisa y devuelve con observaciones o firma la resolución. Una corrección genera otra versión y requiere nueva firma.
10. Secretaría remite los documentos firmados al Coordinador y cierra el circuito. El estudiante recibe el resultado oficial según la decisión registrada; solo se comunica aprobación cuando existe una aprobación del Consejo.

## Reconocimiento

1. El Coordinador abre Reconocimiento, selecciona un ciclo y el estudiante del padrón. Puede continuar un expediente activo existente.
2. Registra los datos del procedimiento y pasa directamente al análisis académico, sin checklist documental ni circuito de Secretaría/Decanato.
3. Selecciona mallas y guarda equivalencias una por una o dos por una y el resultado académico.
4. Elabora la comparativa y el informe desde plantillas validadas, revisa la vista previa y firma el informe.
5. El expediente finaliza y el estudiante consulta o descarga el informe firmado. Una nueva versión necesita otra firma para estar disponible como documento verificado.

## Implementado

- Separación de ambos procedimientos, navegación por rol y permisos por carrera/facultad.
- Padrón e importación con carrera, celular opcional, validaciones, detección de duplicados, vista previa y resumen de errores.
- Búsqueda de estudiantes, ciclos numéricos configurables y panel de Reconocimiento por ciclos.
- Checklist conjunto de Homologación, correcciones y cambio de procedimiento con restricciones e historial.
- Mallas, asignaturas, equivalencias 1:1 y 2:1, créditos y persistencia del análisis.
- Bandejas de Secretaría y Decano, recepción idempotente, devoluciones, decisión del Consejo y remisión final.
- Carga DOCX institucional, marcadores, datos automáticos, edición autorizada, vista previa PDF, validación y versiones.
- Firma PAdES mediante certificado PKCS#12 para Coordinador y Decano, con controles de identidad, vigencia, confianza, revocación e integridad. Claves y contraseñas privadas no se archivan.
- Invitaciones para establecer contraseña, avisos internos, correo por cola con reintentos y registro del resultado del transporte.
- Historial de actuaciones, borradores y versiones firmadas protegidas contra modificación directa.

La verificación de implementación anterior a esta limpieza aprobó 346 pruebas del backend (2.559 aserciones), 10 criptográficas, 10 unitarias del frontend y 6 recorridos de navegador, además de TypeScript y compilación. Los recorridos de navegador usan API simulada; las pruebas HTTP de firma ejecutan criptografía con certificados exclusivos de prueba. Esta limpieza no modificó el código funcional ni volvió a ejecutar toda esa suite: verificó directamente la base local, las relaciones y los archivos afectados.

## Pendientes para completar la aceptación real

| Pendiente | Situación |
| --- | --- |
| Formatos institucionales | La carga está habilitada, pero hay cero plantillas institucionales cargadas. Administración debe subir y validar los DOCX oficiales y revisar su conversión visual a PDF. |
| Certificados reales | El motor está implementado y probado con certificados de prueba. Faltan autoridades de confianza, CRL vigentes y validación con certificados institucionales. La firma local permanece deshabilitada hasta configurarlas. |
| Correo real | Falta configurar/probar SMTP, el procesamiento de la cola y la recepción de invitaciones y avisos en buzones reales. |
| Servidor | Falta comprobar permisos, almacenamiento, dependencias, cola, correo, firmas y recorridos completos en el entorno de destino. El despliegue sigue cancelado por instrucción del usuario. |

La firma actual usa archivos `.p12/.pfx`. FirmaEC, dispositivos USB y sello de tiempo acreditado no están integrados. Una exigencia institucional de esos mecanismos necesita ampliar el adaptador existente.

El detalle por OBS-01 a OBS-33, comandos y decisiones está en [cumplimiento-observaciones-2026-10-26.md](cumplimiento-observaciones-2026-10-26.md): 25 completadas y 8 parciales por aceptación externa.
