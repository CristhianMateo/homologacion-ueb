# Backend de homologación y reconocimiento — UEB

Laravel 13, Sanctum y PostgreSQL implementan la API REST del sistema. Next.js consume `/api/v1` mediante tokens Bearer. El backend controla usuarios, requisitos, expedientes, equivalencias, estados, documentos privados y notificaciones.

## Documentación

Empieza por el [índice de documentación](docs/README.md). Para explicar el sistema, consulta [arquitectura](docs/arquitectura-backend.md) y [flujo académico](docs/flujo-academico-automatico.md). Para integrarlo, consulta [API](docs/api.md) y [OpenAPI](docs/openapi.json).

## Instalación local

Usa PHP compatible con `composer.lock` (la instalación local utilizada es PHP 8.4; la imagen de producción usa PHP 8.5), Composer y PostgreSQL con `pdo_pgsql` y `pgsql`. Comprueba los requisitos con `composer check-platform-reqs`.

Desde esta carpeta:

```sh
composer install --no-interaction --prefer-dist
```

Copia `.env.example` a `.env` (PowerShell: `Copy-Item .env.example .env`). Configura una base local exclusiva y el origen del frontend antes de ejecutar:

```sh
php artisan key:generate
php artisan migrate --seed --no-interaction
php artisan serve --host=127.0.0.1 --port=8000
```

Valores orientativos sin credenciales reales:

```dotenv
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=backend_homologacion
FRONTEND_URL=http://127.0.0.1:3000
QUEUE_CONNECTION=database
STUDENT_MAIL_NOTIFICATIONS=false
```

Configura también `DB_USERNAME` y `DB_PASSWORD`. El administrador inicial se crea con todas las variables `INITIAL_ADMIN_*`; no hay una contraseña administrativa predeterminada. Consulta [autenticación](docs/autenticacion.md) para cuentas ficticias locales y [correo](docs/correo.md) para credenciales y recuperación.

## Funcionalidad por rol

- Administración: usuarios y activación, facultades/carreras, coordinadores y biblioteca de requisitos separada por proceso, con asignación conjunta.
- Coordinación: registra estudiantes y expedientes propios, valida requisitos presenciales, observa incidencias, revisa equivalencias manuales y genera el informe.
- Estudiante: consulta su expediente, checklist, observaciones y avisos; modifica su celular y descarga el informe únicamente al finalizar.

```text
registro → en_revision → en_proceso → revisado → terminado
                  ↕ observado
```

Cada equivalencia exige similitud mayor al 75 %. Los créditos y la cobertura se calculan en el servidor. El PDF utiliza formato de homologación o reconocimiento y se conserva una vez emitido. Los expedientes antiguos en Consejo mantienen su resolución externa y cierre a `listo`.

Las cuentas con historial se desactivan en lugar de eliminarse. Los archivos permanecen privados; no necesitan un enlace público de almacenamiento.

## Verificación y mantenimiento

Las pruebas fuerzan `homologacion_ueb_test` en PostgreSQL; créala separada de la base de trabajo con el usuario de conexión como propietario. No ejecutes pruebas simultáneas contra esa misma base.

```sh
php artisan test --compact
php artisan route:list --path=api --except-vendor
php vendor/bin/pint --dirty --format agent
git diff --check
```

Consulta [convenciones](docs/convenciones.md) para actualizar los contratos. En una actualización existente conserva `.env`, `APP_KEY`, la base y los archivos; ejecuta solo las migraciones pendientes. `migrate:fresh` no es un procedimiento de actualización.

Producción utiliza el [Compose de la raíz](../compose.production.yml); sigue la [guía de Dokploy](docs/despliegue-dokploy.md) para despliegue, variables y respaldo. Los formatos todavía tienen número de memorando provisional y campos institucionales pendientes de configuración, descritos en el flujo académico.
