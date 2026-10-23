# Subir homologación UEB al servidor Dokploy

Esta guía migra tu instalación de Windows, con sus usuarios, solicitudes y PDF. El panel de la imagen es una instalación de Dokploy con marca institucional. Algunas etiquetas pueden variar según su personalización.

## 1. Lo que debes pedir al administrador del servidor

Copia este mensaje y envíalo tú mismo:

> Necesito desplegar un proyecto Laravel + Next.js + PostgreSQL mediante Docker Compose en Dokploy. Por favor, habilítame un proyecto y confirma dos subdominios disponibles para frontend y API, sus registros DNS hacia este servidor, HTTPS y acceso SSH/SFTP o ayuda para restaurar mi respaldo local. También necesito conectar el repositorio GitHub CristhianMateo/homologacion-ueb y confirmar que la red Traefik se llama dokploy-network.

Ejemplos, **todavía no confirmados ni creados**:

| Uso | Ejemplo | Puerto interno |
| --- | --- | ---: |
| Panel de administración | `server.devs-ueb.tech` | Lo administra el servidor |
| Aplicación para usuarios | `homologacion.devs-ueb.tech` | 3000 |
| API Laravel | `api-homologacion.devs-ueb.tech` | 80 |

El dominio del panel no es automáticamente el dominio de tu aplicación. El administrador debe autorizar los subdominios y crear los registros DNS. No necesitas comprar otro dominio si te proporciona subdominios de `devs-ueb.tech`. HTTPS requiere DNS correcto y acceso a los puertos 80/443 del proxy, o la configuración equivalente de la institución.

Recursos orientativos para este proyecto: Linux con Docker, 2 CPU y al menos 4 GB de RAM disponibles para compilar, además del espacio para imágenes, base de datos, documentos y respaldos. Esto es una estimación; comparte el servidor con otras aplicaciones y confirma su capacidad con el administrador.

## 2. Archivos preparados

- Raíz `compose.production.yml`: PostgreSQL 18, Laravel/PHP 8.5, Next.js/Node 24, cola de correo, migraciones y restauración inicial.
- Raíz `.env.production.example`: variables que debes pegar en Dokploy.
- Dockerfile y `.dockerignore` de cada proyecto: excluyen `.env`, dependencias locales, cachés y documentos privados.
- Backend `apache-production.conf`, `php-production.ini`, `docker-entrypoint.sh`: Apache sirve únicamente `public`, acepta PDF y prepara cachés/permisos.
- Backend `config/trustedproxy.php`: Laravel reconoce HTTPS detrás de Traefik.
- Frontend `next.config.mjs`: salida standalone, con sus archivos estáticos copiados a la imagen.
- Comando `deployment:export`: respalda PostgreSQL, `storage/app` y la clave original, sin imprimir contraseñas ni cambiar los datos.

Los datos persisten en volúmenes Docker `postgres-data` y `documents`. No se monta el código desde Windows. Los puertos PostgreSQL, Apache y Next.js no se publican directamente en el servidor; el panel proporciona acceso HTTP mediante Traefik. Los documentos privados permanecen privados y se descargan por los endpoints autorizados.

## 3. Respaldo local

Ya se preparó un respaldo en:

```text
C:\Users\Edgar\AppData\Local\Temp\homologacion-ueb-migracion-20261005
```

Contiene:

- `database.dump`: usuarios, catálogos, solicitudes, historial y demás tablas PostgreSQL.
- `documents.tar`: documentos, ejemplos PDF e informes dentro de `storage/app`.
- `app-key.txt`: clave original de Laravel, para pegar exclusivamente en Environment de Dokploy.
- `manifest.json`: fecha y hashes SHA-256 de los dos archivos de datos.

Copia esa carpeta a una ubicación privada y estable fuera del repositorio: Windows puede limpiar Temp. **No subas el respaldo ni la clave a GitHub, al chat ni a una carpeta web pública.** Para el servidor solo necesitas transferir `database.dump`, `documents.tar` y `manifest.json`; la clave se pega en el panel.

Si cambias datos o documentos después de esta copia, genera un respaldo definitivo nuevo. Durante esa exportación deja de usar el sistema y detén procesos que escriban documentos/colas; `pg_dump` ofrece una instantánea consistente de la base, pero no coordina escrituras simultáneas del sistema de archivos.

En PowerShell, ejecuta cada línea por separado:

```powershell
cd C:\PROYECTOS\homologacion-ueb\backend-homologacion-main
php artisan config:clear
php artisan deployment:export --directory="$env:TEMP\homologacion-ueb-respaldo-definitivo" --pg-dump="C:\Program Files\PostgreSQL\18\bin\pg_dump.exe" --no-interaction
```

La carpeta debe ser nueva. Si falla, no uses una carpeta incompleta: revisa la ruta de `pg_dump`, versión y conexión y repite con otro nombre. No uses `migrate:fresh`, no regeneres APP_KEY ni reinicies usuarios.

## 4. Publicar el código en GitHub

Dokploy descargará el código de GitHub. Por eso todos los cambios deben estar en el repositorio, incluidos los archivos nuevos de despliegue. El respaldo es independiente del código y no debe añadirse.

En PowerShell:

```powershell
cd C:\PROYECTOS\homologacion-ueb
git status --short
git add .
git diff --cached --stat
git commit -m "Preparar despliegue en Dokploy y actualizar flujo academico"
git push origin main
```

Antes del commit comprueba que no aparecen archivos `.env`, `.dump`, `.tar`, `app-key.txt` ni respaldos. Los archivos `.env.example` y `.env.production.example` son plantillas públicas sin credenciales reales y sí se incluyen. Si ya se publicó este commit, no tienes que repetirlo. Si GitHub pide autenticación, utiliza el flujo autorizado de GitHub o SSH; no escribas un token en la URL del repositorio.

## 5. Crear el servicio en el panel

1. Ingresa en `https://server.devs-ueb.tech` con tu cuenta institucional.
2. Abre **Projects** y crea/abre el proyecto autorizado, por ejemplo `homologacion-ueb`.
3. Selecciona el entorno **production**.
4. Crea un servicio **Docker Compose**, por ejemplo `homologacion-produccion`. No elijas Stack: esta configuración utiliza construcción de imágenes y dependencias de Compose.
5. En **General / Provider**, conecta GitHub o Git con el repositorio `https://github.com/CristhianMateo/homologacion-ueb`.
6. Selecciona la rama `main`, ruta del repositorio `/` y archivo Compose **`./compose.production.yml`**. Ambas carpetas del proyecto deben quedar visibles en ese contexto.
7. No crees otro PostgreSQL desde el panel: este Compose ya incluye uno propio. No utilices credenciales de bases de otras aplicaciones del servidor.

## 6. Configurar Environment

Copia el contenido del archivo raíz `.env.production.example` en **Environment** del servicio Compose. Reemplaza estos valores:

| Variable | Valor que debes colocar |
| --- | --- |
| `COMPOSE_PROFILES` | `import` durante la primera restauración |
| `FRONTEND_URL` | URL real HTTPS del frontend, sin barra final ni rutas |
| `BACKEND_URL` | URL real HTTPS de la API, sin barra final y **sin `/api/v1`** |
| `APP_KEY` | Contenido de `app-key.txt`, incluido `base64:`; conservarlo en futuros despliegues |
| `DB_DATABASE` | `homologacion_ueb`, o el nombre nuevo elegido |
| `DB_USERNAME` | `homologacion`, o el usuario nuevo elegido |
| `DB_PASSWORD` | Una contraseña nueva, larga y aleatoria para esta base del servidor |
| `MAIL_MAILER` | `log` para comprobar la aplicación sin enviar correo; `smtp` para entrega real |

Las URLs de ejemplo no funcionan hasta que el administrador confirme DNS. Mantén `APP_ENV=production` y `APP_DEBUG=false`, ya configuradas en Compose. La autenticación del proyecto usa Bearer tokens; no requiere CORS con credenciales ni compartir cookies entre dominios.

Dokploy escribe estas variables en un `.env` junto al Compose; el Compose pasa explícitamente a cada contenedor lo necesario. La URL pública de la API se incorpora al frontend al compilar: si cambias `BACKEND_URL`, vuelve a compilar/desplegar el frontend. No uses localhost para conectar el navegador con la API del servidor.

## 7. Primer Deploy: solo preparar la importación

Con `COMPOSE_PROFILES=import`, presiona **Deploy**. Deben iniciarse únicamente:

- `database`, hasta aparecer saludable.
- `storage-import`, para recibir tus documentos.

La aplicación y las migraciones todavía no deben arrancar. Así restauramos primero tus tablas existentes. Si ves Laravel iniciándose en esta fase, detén el despliegue y revisa el perfil.

## 8. Restaurar los datos y PDF

Esta parte necesita acceso SSH/SFTP al servidor. Si solo puedes abrir el panel, pide al administrador que haga este paso contigo. No necesitas compartir tu contraseña del panel por chat.

1. Con WinSCP/SFTP o `scp`, transfiere `database.dump`, `documents.tar` y `manifest.json` a una carpeta privada del servidor, por ejemplo `/tmp/homologacion-import`. El administrador debe crearla con permisos restringidos (`700`). No transfieras los archivos a `public`.
2. En Dokploy, identifica los nombres/IDs exactos de los contenedores `database` y `storage-import` de **tu servicio**. Hay otras aplicaciones en el servidor: no selecciones una base ajena. El administrador también puede verlos con `docker ps`.
3. En una terminal **SSH del servidor Linux**, reemplaza los dos nombres siguientes. No ejecutes estos comandos en PowerShell local:

```bash
DB_CONTAINER='REEMPLAZAR_NOMBRE_EXACTO_DATABASE'
FILES_CONTAINER='REEMPLAZAR_NOMBRE_EXACTO_STORAGE_IMPORT'
docker inspect "$DB_CONTAINER" --format '{{json .Config.Labels}}'
docker inspect "$FILES_CONTAINER" --format '{{json .Config.Labels}}'
```

Comprueba que ambas etiquetas `com.docker.compose.project` pertenecen al mismo servicio nuevo de homologación. Verifica los archivos con `sha256sum /tmp/homologacion-import/database.dump /tmp/homologacion-import/documents.tar` y compara con `manifest.json`.

4. Copia el dump y verifica que la base nueva esté vacía:

```bash
docker cp /tmp/homologacion-import/database.dump "$DB_CONTAINER":/tmp/database.dump
docker exec "$DB_CONTAINER" sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -Atc "SELECT count(*) FROM pg_tables WHERE schemaname = '\''public'\''"'
```

El resultado debe ser `0`. Si hay tablas, **no restaures encima ni borres datos**: revisa si el servicio es el correcto o si ya hiciste la importación. Esta operación se realiza una sola vez, sobre la base nueva de este proyecto.

5. Restaura las tablas, registros, secuencias y documentos:

```bash
docker exec "$DB_CONTAINER" sh -c 'pg_restore --exit-on-error --single-transaction --no-owner --no-acl -U "$POSTGRES_USER" -d "$POSTGRES_DB" /tmp/database.dump'
docker cp /tmp/homologacion-import/documents.tar "$FILES_CONTAINER":/tmp/documents.tar
docker exec "$FILES_CONTAINER" sh -c 'tar -xf /tmp/documents.tar -C /restore && chown -R 33:33 /restore/app'
docker exec "$DB_CONTAINER" sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -c "SELECT count(*) AS usuarios FROM users; SELECT count(*) AS solicitudes FROM solicitudes;"'
docker exec "$FILES_CONTAINER" sh -c 'find /restore/app -type f | wc -l'
```

No uses `--clean` ni `migrate:fresh`. `--no-owner --no-acl` evita depender del usuario PostgreSQL de Windows. Las contraseñas hasheadas, permisos, carreras, responsables y rutas relativas de documentos se conservan. También se importan tokens y trabajos pendientes existentes: trátalo como un respaldo privado y revisa los correos pendientes antes de habilitar SMTP.

## 9. Segundo Deploy: iniciar la aplicación

1. En **Environment**, cambia solamente `COMPOSE_PROFILES=import` a **`COMPOSE_PROFILES=application`** y guarda.
2. Presiona **Deploy** nuevamente.
3. El contenedor `migrate` debe aplicar únicamente migraciones pendientes y terminar con código `0`; verlo detenido/exited con éxito es normal.
4. Después deben quedar saludables `backend`, `frontend` y `database`, y ejecutándose `worker`.
5. El contenedor auxiliar `storage-import` puede detenerse; el volumen conserva sus archivos. No borres los volúmenes.

No ejecutes seeders de desarrollo. Al migrar tu base ya tienes usuarios y roles; inicia sesión con el administrador que usabas localmente. Se mantienen las contraseñas actuales y el cambio forzado pendiente de quienes aún no lo completaron.

## 10. Domains y HTTPS

En **Domains** del servicio Compose, agrega dos entradas con los nombres reales autorizados:

| Campo | Frontend | API |
| --- | --- | --- |
| Service Name | `frontend` | `backend` |
| Container Port | `3000` | `80` |
| Host | Subdominio real del frontend | Subdominio real de la API |
| Path | `/` | `/` |
| HTTPS | Activado | Activado |
| Certificate | Let's Encrypt, o certificado institucional | Let's Encrypt, o certificado institucional |

En Host escribe solo el nombre, sin `https://`. No configures Strip Path ni un prefijo `/api`: Laravel ya tiene `/api/v1`. Si el panel solicita guardar y redesplegar para aplicar los dominios, hazlo. La red externa del Compose es `dokploy-network`; si la instalación institucional usa otra, el administrador debe cambiar ese nombre en la configuración.

El backend confía en el proxy porque sus puertos no se publican directamente. No añadas `ports: 80:80` ni expongas PostgreSQL a Internet. Si se necesita acceso directo, debe revisarse la configuración de proxies.

## 11. Correo real

El despliegue inicial con `MAIL_MAILER=log` permite validar el sistema sin depender del correo, pero **no envía mensajes**. Para entregar correo, pide los datos SMTP institucionales o usa un proveedor autorizado y configura:

```dotenv
MAIL_MAILER=smtp
MAIL_SCHEME=smtp
MAIL_HOST=HOST_REAL_DEL_PROVEEDOR
MAIL_PORT=587
MAIL_USERNAME=USUARIO_REAL
MAIL_PASSWORD=CONTRASENA_SMTP_O_DE_APLICACION
MAIL_FROM_ADDRESS=CORREO_REMITENTE_AUTORIZADO
MAIL_TEST_TO=TU_CORREO_PARA_PROBAR
STUDENT_MAIL_NOTIFICATIONS=true
```

Para puerto 465 utiliza `MAIL_SCHEME=smtps`. En Gmail necesitas contraseña de aplicación y los requisitos de seguridad de esa cuenta; no uses su contraseña normal. Confirma que el servidor permite conexiones SMTP salientes.

Guarda Environment y vuelve a desplegar para que backend y worker obtengan la configuración. En **Terminal** del contenedor `backend` ejecuta:

```bash
php artisan send-mail --no-interaction
php artisan queue:failed --no-interaction
```

Comprueba recepción y spam. Revisa trabajos fallidos antes de reintentarlos para evitar enviar avisos antiguos indiscriminadamente. El servicio `worker` procesa las notificaciones en segundo plano y se reinicia automáticamente; actualmente no hay tareas programadas definidas que exijan otro contenedor scheduler.

## 12. Pruebas antes de entregar

1. Abre `https://TU_API/api/v1/health` y `https://TU_API/up`; ambas deben responder correctamente.
2. Abre el dominio del frontend; la consola del navegador no debe mostrar CORS, mixed content, llamadas a localhost ni errores 500.
3. Ingresa con tu administrador existente y comprueba facultades, carreras, coordinadores y ausencia del menú Solicitudes.
4. Comprueba que existen los mismos usuarios, solicitudes e historial de la copia local.
5. Descarga un PDF antiguo de ejemplo o expediente y un informe antiguo. Si falla, revisa la restauración de `storage/app`, no solo PostgreSQL.
6. Prueba registro de estudiante, cambio obligatorio de contraseña, solicitud automática y separación entre coordinadores de la misma carrera.
7. Completa revisión documental, compara mallas, genera informe nuevo y descárgalo como estudiante.
8. Despliega una segunda vez y confirma que los datos y PDF siguen allí.
9. Configura respaldos programados de PostgreSQL y del volumen de documentos con el administrador. Prueba su restauración en un entorno separado; tener un volumen persistente no equivale a tener una copia de seguridad.

Si algo falla, utiliza **Logs** del servicio correspondiente. No actives APP_DEBUG públicamente para investigar.

| Síntoma | Revisar |
| --- | --- |
| 502 / Bad Gateway | Servicios saludables, nombre de servicio y puerto del dominio |
| Error CORS | `FRONTEND_URL` coincide exactamente con el origen HTTPS del navegador |
| Llamadas a localhost / API antigua | `BACKEND_URL`, argumento de compilación y rebuild del frontend |
| Descarga HTTP desde página HTTPS | `APP_URL`, proxy Traefik, cabeceras forwarded y red |
| Fallo de PostgreSQL | `database` saludable, host `database`, puerto 5432 y contraseña original de ese volumen |
| PDF antiguo 404 | Restauración de `documents.tar`, ruta `app/private` y permisos |
| `migrate` falló | Logs de migrate; no inicies backend hasta resolverlo |
| SMTP autenticación fallida | Usuario, contraseña SMTP/aplicación, puerto/esquema y salida de red |
| Build detenido / memoria | RAM y capacidad de compilación del servidor compartido |

Cambiar `DB_PASSWORD` en Environment después de inicializar PostgreSQL **no cambia automáticamente** la contraseña de la base existente. Debe rotarse mediante PostgreSQL y luego actualizar los servicios de forma coordinada.

## 13. Actualizaciones posteriores

- Respalda la base y los documentos antes de cambios con migraciones.
- Publica el nuevo código en GitHub y despliega conservando proyecto, volúmenes, APP_KEY y `COMPOSE_PROFILES=application`.
- Mantén desactivado AutoDeploy hasta completar la migración inicial; si lo activas posteriormente, cada cambio de `main` podrá desplegarse automáticamente.
- Las migraciones futuras deben ser compatibles con la versión anterior en ejecución. Este esquema con migración previa no garantiza cero interrupciones para cambios incompatibles; usa mantenimiento planificado cuando corresponda.
- No pulses Delete Volumes ni ejecutes `docker compose down -v`. Volver a una imagen antigua no revierte cambios en base de datos: evalúa la migración y restaura respaldos solo si procede.
- Conserva la instalación local como copia de consulta hasta aceptar la entrega. La copia inicial preparada debe repetirse si hubo nuevas escrituras antes del cambio definitivo.

## Comprobación de cada despliegue

En General, comprueba repositorio `CristhianMateo/homologacion-ueb`, rama `main` y Compose Path `./compose.production.yml`. Guarda Environment y usa Deploy si no existe un despliegue automático confirmado. En Deployments exige `Done` y el SHA del commit que quieres publicar; un despliegue anterior en verde no confirma la versión nueva.

Comprueba que database y backend estén saludables, que migrate termine sin errores y que worker y frontend estén iniciados. Prueba login, revisión documental, informe final y correo. El informe del estudiante solo se descarga en `terminado` o `listo`; los PDF antiguos conservan su contenido guardado.

El webhook debe estar configurado en el proveedor Git para que AutoDeploy publique cambios sin intervención. Activar el interruptor por sí solo no acredita la conexión. Este procedimiento actualiza el servicio Compose seleccionado; no modifica por intención los demás proyectos del servidor.

Conserva los volúmenes y la APP_KEY. Para volver a una versión anterior utiliza un commit conocido y evalúa la compatibilidad de sus migraciones; el rollback del código no restaura por sí mismo datos o PDF.

## Actualizar una instalación existente para Secretaría

Publicar `main` puede iniciar un despliegue si el webhook y Autodeploy están habilitados en Dokploy; el repositorio no demuestra por sí solo el estado de ese panel. Mantén `COMPOSE_PROFILES=application` en una instalación ya operativa. El servicio `migrate` ejecuta las migraciones pendientes antes de iniciar backend/worker/frontend.

Esta entrega requiere `2026_10_23_031944_add_secretary_workflow`: añade tablas, referencias, rol y estados, conservando expedientes existentes. Antes de desplegar conserva un respaldo válido de PostgreSQL y documentos privados. No uses Fresh Volumes ni `migrate:fresh` para actualizar. La reversión de código no elimina las tablas nuevas ni sustituye un respaldo.

Después de un despliegue correcto verifica la salud, crea desde Administración una cuenta real de Secretaría con carreras, y ejecuta una prueba con datos identificados como prueba. No se publican automáticamente las cuentas, contraseñas ni registros locales de demostración. Conserva APP_KEY y las variables SMTP y URL existentes; estos cambios no requieren nuevas variables de producción. Para probar multipart en Windows, `serve-local.cmd` configura la carpeta temporal de subidas dentro de storage sin modificar php.ini global.
