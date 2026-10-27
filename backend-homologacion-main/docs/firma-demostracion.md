# Paso de firma para demostraciones del flujo

Este modo permite ensayar en local o en un hosting de pruebas sin certificado. No produce una firma electrónica ni sustituye FirmaEC. La firma real sigue disponible por sus rutas originales cuando se desactiva esta opción.

## Habilitación

El código y la migración deben estar desplegados primero. Conservar las demás variables y ejecutar las migraciones mediante el despliegue habitual. En Environment de Dokploy:

```dotenv
SIGNATURE_DEMO_ENABLED=true
SIGNATURE_DEMO_USER_IDS=
```

Con la lista vacía, se habilita automáticamente a los roles Coordinador y Decano. Para limitar el ensayo a cuentas concretas, indicar sus ID reales separados por comas (por ejemplo, `SIGNATURE_DEMO_USER_IDS=3,7`). La lista nunca habilita otros roles. Secretaría no necesita figurar en la lista, pues no firma. Las asignaciones de carrera, facultad y expediente siguen siendo obligatorias.

Guardar y redesplegar para recrear backend y worker con esas variables. El Compose ya transmite ambas variables; sin desplegar ese Compose, añadirlas al panel no basta. Se exige HTTPS para la operación desde producción. En local, ejecutar `php artisan config:clear` tras modificar el `.env`. Nunca publicar el `.env` ni sustituir claves de la instalación.

Los formularios muestran el botón «Firmar» a las cuentas habilitadas. Requiere revisar la versión y confirmar con la contraseña de acceso al sistema; no solicita archivo .p12 ni contraseña del certificado. Si se configura una lista de ID, las cuentas fuera de ella mantienen la firma real. Con el modo desactivado, todas las cuentas mantienen la firma real.

## Requisitos que se conservan

- Cuenta activa, contraseña definitiva, rol y expediente autorizado.
- Documento vigente elaborado desde una plantilla validada y análisis académico finalizado.
- Comprobación del hash original y de la versión revisada.
- Recepciones, decisión del Consejo y controles de remisión habituales.

El permiso solo omite la verificación criptográfica; no omite plantillas, documentos, roles o etapas.

## Registro y límites

La migración `2026_10_27_183250_add_demonstration_authorization_to_expediente_documentos` añade `demostracion_autorizada_at`, `demostracion_usuario_id` y `demostracion_sha256`. Los campos de firma real (`firma_verificada_at`, `firmante_id`, `ruta_firmado`, `firma_sha256`, evidencia) permanecen vacíos. Se conserva el PDF original, sin inventar certificados ni firmas visuales.

La API mantiene `firmado=false` y añade `paso_firma_completado=true` mientras el permiso esté vigente. El historial identifica explícitamente la autorización de demostración. Se reutilizan las etapas del circuito para comprobar la navegación; su registro no acredita firma válida. Los documentos se presentan como «Paso completado» y «Resolución lista para remitir» en la vista de demostración.

Un expediente que haya recibido esta autorización no envía notificaciones de actividad ni resultados oficiales, incluso si se desactiva posteriormente el modo. Se comprueba también antes de entregar notificaciones que ya estaban en cola. Los correos de cuentas y recuperación no cambian.

Las versiones autorizadas para demostración son inmutables y no se convierten directamente en versiones firmadas. Para pasar a un procedimiento real, utilizar expedientes nuevos y sus plantillas y certificados institucionales; no borrar la trazabilidad de los ensayos. Las descargas de prueba comprueban la integridad del original y no contienen firma criptográfica.

## Desactivación

```dotenv
SIGNATURE_DEMO_ENABLED=false
SIGNATURE_DEMO_USER_IDS=
```

Redesplegar backend y worker, o limpiar configuración local. El servidor deja de aceptar autorizaciones de prueba y no permite utilizarlas para superar verificaciones de firma real. Su historial no se elimina. Se recomienda preparar una base separada para presentaciones y retirar este modo antes del uso institucional real.

## Cómo probar

1. Coordinador finaliza el análisis y prepara el informe con plantilla validada.
2. Pulsa Firmar y confirma con su contraseña de cuenta; no carga un certificado.
3. En Homologación, remite a Secretaría; esta recibe, registra la decisión de prueba y prepara la resolución con plantilla validada.
4. Secretaría remite al Decano autorizado; este repite el paso y Secretaría remite los documentos al Coordinador, que confirma recepción.
5. En Reconocimiento, la autorización del Coordinador completa el tramo de informe sin intervención de Secretaría.
6. Comprobar historial, ausencia de firmas verificadas y ausencia de avisos oficiales. Probar también flag desactivado, usuario fuera de lista, contraseña incorrecta, otra versión y PDF alterado.

Rutas nuevas: GET/POST `/api/v1/document-signatures/{id}/demonstration`. Solo Coordinador/Decano autenticados; el POST requiere `current_password`, `confirmar`, `version`, `sha256`. Se aplican límites de solicitudes y control de acceso de la firma existente.

## Verificación del paquete

La suite completa de Backend pasó con 423 pruebas y 3189 aserciones, incluidas las firmas criptográficas reales. TypeScript, compilación, Pint y 10 pruebas unitarias del frontend correctos. Las pruebas de navegador usan API simulada. En local se aplicó la migración. La configuración actual permite probar con Coordinador y Decano sin enumerar sus ID cuando la lista está vacía. La configuración privada y el hosting no se copian ni se activan mediante Git.

Resultado final del frontend: 29 recorridos de navegador, 10 pruebas unitarias, TypeScript y compilación correctos. El paso de demostración espera la comprobación del servidor antes de ofrecer el botón correspondiente; se ajustó una prueba existente para esperar esa disponibilidad.

El hosting indicado por el usuario despliega main. A la fecha de esta revisión, main sigue en b31bfb5 y no incluye la versión 07f4110 del compañero; no basta con cambiar variables: primero debe integrarse y desplegarse la versión reciente con este paquete, conservando el catálogo que ya existe en main. Esta entrega no modifica main ni la configuración del hosting.
