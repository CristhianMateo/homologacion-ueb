# Integración del frontend con el backend

El frontend Next.js consume `/api/v1` mediante `NEXT_PUBLIC_API_URL`. El backend usa `FRONTEND_URL` para CORS y enlaces de correo. En local, los valores habituales son `http://127.0.0.1:8000/api/v1` y `http://127.0.0.1:3000`, respectivamente; usa los puertos reales de tu instalación.

## Sesión y permisos

Envía `Accept: application/json` y `Authorization: Bearer {token}`. No uses cookies de sesión como sustituto del contrato Bearer actual. Tras login revisa los indicadores de cambio de contraseña de la respuesta. Si se requiere el cambio, muestra ese formulario y sustituye el token con el que devuelve `/change-password`. Consulta `/me` después de completar el cambio; antes, esta ruta responde 403.

Un 401 requiere renovar la sesión; un 403 indica una operación no permitida o un requisito de acceso pendiente; 404 incluye recursos ajenos. El servidor es la autoridad de permisos. No mostrar un botón no reemplaza la autorización del endpoint.

## Registro y requisitos

Primero muestra homologación o reconocimiento. Solo para homologación despliega las dos modalidades. Envía el ID de la combinación como `tramite_proceso_id`, no nombres inventados.

Antes de avanzar desde identidad, usa `POST /coordinator/students/validate-identity`; la validación final se repite al guardar. Presenta los errores de `errors` debajo del campo correspondiente. Los mensajes transitorios no deben persistir tras recargar.

La biblioteca administrativa distingue `tipo_tramite`. Para asignar requiere proceso, al menos una carrera y al menos un requisito activo clasificado para ese tipo. La selección conjunta de documentos del checklist usa `documentos_ids` y no debe incluir observados.

## Checklist y análisis

La entrega es presencial. El estudiante tiene una vista de consulta y no controles de subida o envío. El coordinador usa una casilla para validar y una acción de observación. No añadas una segunda verificación ni botones manuales de cambio de estado.

Tras cada escritura, invalida las lecturas afectadas y recarga el detalle. La aparición de análisis depende del estado devuelto por la API. Registra equivalencias manuales con similitud mayor al 75 %; muestra el error junto al porcentaje y el aviso de créditos insuficientes junto al resumen de materias.

Los resultados y créditos se calculan en el servidor. Para reconocimiento sin créditos válidos utiliza «Sin asignaturas reconocidas», sin confundir la conclusión interna con el estado del proceso.

## Descargas y correo

Las descargas requieren Bearer y devuelven binarios; usa una petición autenticada y un Blob. No conviertas las rutas internas de almacenamiento en enlaces públicos.

Para el estudiante, exige estado `terminado`, `listo` o `cerrado` y `resultado.informe_download_url` no nulo antes de mostrar descarga. El endpoint también exige finalización. La resolución institucional externa aparece en `listo` o `cerrado` cuando existe.

El correo de seguimiento apunta a `FRONTEND_URL/#/solicitudes/{id}`. Conserva ese destino al iniciar sesión como estudiante. La recuperación apunta a `/restablecer-contrasena` con sus parámetros; después requiere login nuevo.

Los PDF emitidos conservan su archivo. Descargar un expediente antiguo no lo convierte al formato nuevo.

Consulta [API](api.md) y [OpenAPI](openapi.json) para los cuerpos y rutas. Consulta el [flujo académico](flujo-academico-automatico.md) para las decisiones de negocio.

## Secretaría y cargas masivas

Distingue el rol `secretaria` y sus carreras de la coordinación. Su menú permite buscar estudiantes, iniciar trámites y consultar expedientes. Los alcances se verifican en la API y los expedientes anteriores sin Secretaría no se muestran como propios de este módulo.

El administrador importa estudiantes: `/admin/student-imports/preview` recibe `archivo` y `carrera_id`, y devuelve `data.id` y filas; confirmar usa `/admin/student-imports/{id}/confirm`. Estos listados usan paginación nativa con `current_page`, `last_page` y `total` al mismo nivel de `data`, a diferencia de los Resources con `meta`. El padrón no equivale a cuentas activas.

El coordinador importa materias mediante `/coordinator/curricula/{id}/subjects/import`, multipart con `archivo` y `confirmar=0` para vista previa o `1` para guardar. Confirmar reenvía el archivo y lo revalida. Ambas cargas admiten CSV UTF-8, máximo 1000 filas/2 MB; no admiten XLSX. Estudiantes permite importar filas válidas de un archivo mixto; asignaturas exige corregir todos los errores antes de guardar el archivo.

Las barras de pasos permanecen bajo el encabezado y se compactan en móvil. La recepción masiva de Secretaría y la validación masiva del coordinador piden confirmación, conservando la diferencia entre recibir y aprobar. El análisis usa tres pasos; el cierre administrativo presenta un resumen antes de confirmar. Los selectores CSV son verdes y los otros documentos usan azul.
