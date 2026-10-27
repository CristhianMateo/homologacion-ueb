# Documentación del backend

Esta documentación describe el sistema actual, no un historial de modificaciones. El punto de entrada para instalarlo es el [README del backend](../README.md).

| Guía | Qué explica |
| --- | --- |
| [Relevo actualizado de validación de octubre](relevo-validacion-octubre-2026-10-26.md) | Estado conjunto más reciente, flujo, integración FirmaEC, ocho migraciones, pendientes y continuación por el compañero |
| [Correcciones de la última revisión](correcciones-revision-2026-10-26.md) | Los 14 puntos acordados, archivos modificados y cómo probar cada corrección |
| [Implementación y relevo de la revisión de octubre](implementacion-y-relevo-2026-10-25.md) | Acuerdos nuevos, primer paquete implementado, contratos y reparto de pendientes entre ambos desarrolladores; trabajo en curso |
| [Guía de roles y pruebas](guia-roles-y-pruebas.md) | Responsabilidades, recorrido por pantallas, ejemplos y resultados esperados para validar en equipo |
| [Arquitectura](arquitectura-backend.md) | Responsabilidades, archivos principales, seguridad y recorrido de una petición |
| [Flujo académico](flujo-academico-automatico.md) | Procesos, requisitos, registro, checklist, equivalencias, estados e informes |
| [API](api.md) | Contratos funcionales e inventario de rutas con sus controladores |
| [OpenAPI](openapi.json) | Especificación generada para importar en herramientas de API |
| [Base de datos](base-de-datos.md) | Entidades, relaciones, migraciones, integridad y respaldo |
| [Autenticación](autenticacion.md) | Acceso, contraseña temporal, recuperación y pruebas locales |
| [Integración frontend](guia-frontend.md) | Cómo consumir la API y reflejar sus permisos y validaciones |
| [Correo](correo.md) | SMTP, colas, credenciales, notificaciones y comprobación del envío |
| [Despliegue](despliegue-dokploy.md) | Docker Compose, variables, migraciones y operación en Dokploy |
| [Convenciones](convenciones.md) | Desarrollo, pruebas y mantenimiento de esta documentación |

Para explicar el sistema: empieza por arquitectura, sigue el flujo académico y muestra los archivos indicados. Para integrarlo: consulta API y OpenAPI. Para operarlo: utiliza las guías de instalación, base de datos, correo y despliegue.


Para ensayos temporales del paso de firma, consultar [Firma de demostración](firma-demostracion.md). Es una autorización de avance separada de las firmas verificadas y requiere habilitación explícita por cuenta.
