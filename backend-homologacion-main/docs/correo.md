# Correo y notificaciones

## Tipos de envío

El sistema envía credenciales temporales, recuperación de contraseña y avisos de seguimiento. Los avisos internos se guardan en base de datos; los avisos académicos por correo requieren `STUDENT_MAIL_NOTIFICATIONS=true` y se procesan con cola. La recuperación y el envío de credenciales tienen sus propios flujos: ese indicador no debe interpretarse como un interruptor de todos los correos.

La respuesta de registro incluye `credentials_email_sent`. Si el envío falla, la cuenta registrada se conserva y el mensaje informa cómo ingresar; el indicador confirma el resultado del envío de la aplicación, no garantiza que el proveedor haya entregado el mensaje a la bandeja.

## Configuración SMTP

Configura las variables en `.env` local o en Environment de Dokploy. No publiques contraseñas reales.

```dotenv
MAIL_MAILER=smtp
MAIL_SCHEME=smtps
MAIL_HOST=mail.tu-dominio.example
MAIL_PORT=465
MAIL_USERNAME=cuenta@tu-dominio.example
MAIL_PASSWORD=REEMPLAZAR_EN_EL_SERVIDOR
MAIL_FROM_ADDRESS=cuenta@tu-dominio.example
MAIL_FROM_NAME="Homologación UEB"
STUDENT_MAIL_NOTIFICATIONS=true
QUEUE_CONNECTION=database
FRONTEND_URL=https://tu-aplicacion.example
```

El ejemplo usa SMTPS 465. Si el proveedor utiliza otro puerto o esquema, aplica sus valores. Para una prueba sin envío externo usa `MAIL_MAILER=log`; no equivale a tener SMTP operativo. El transporte Mailtrap también existe como alternativa, pero no es necesario para un servidor SMTP convencional; sus variables están descritas en `.env.example` y `config/mail.php`.

En local, después de cambiar variables ejecuta `php artisan config:clear` y mantén un worker con `php artisan queue:work`. En Dokploy, guarda Environment y despliega para recrear backend y worker con la misma configuración. Conserva las demás variables, en particular `APP_KEY` y la base de datos.

## Archivos y enlaces

- `config/mail.php`: transportes y remitente.
- `app/Observers/StudentActivityObserver.php`: mensajes de eventos académicos.
- `app/Notifications/SolicitudActivityNotification.php`: aviso encolado después de la transacción.
- `resources/views/mail/solicitud-activity.blade.php`: plantilla de seguimiento.

El botón de seguimiento usa `FRONTEND_URL/#/solicitudes/{id}`. La recuperación usa `/restablecer-contrasena`; un token vencido o ya utilizado no permite restablecer la contraseña. Cambiarla revoca los accesos anteriores.

## Comprobación

1. Solicita recuperación de una cuenta activa y verifica recepción y URL.
2. Registra una cuenta de prueba y comprueba `credentials_email_sent`, el correo y el cambio obligatorio.
3. Valida u observa un requisito y comprueba notificación interna y correo de seguimiento.
4. Abre su botón: al iniciar sesión como estudiante debe conservar la solicitud de destino.
5. Ante fallos, revisa el worker, `php artisan queue:failed` y los logs. No reenvíes ni reintentes todos los trabajos sin identificar los afectados.

Nunca incluyas credenciales SMTP, tokens de recuperación ni contraseñas reales en documentación, capturas públicas o commits.

## Padrón y entrega administrativa

Importar un padrón no crea cuentas ni correos. Al iniciar Secretaría una solicitud, si se crea una cuenta nueva, se intenta enviar su contraseña temporal después de confirmar la transacción; reutilizar una cuenta no cambia su contraseña. Las cuentas con correo `.test` sirven para pruebas locales, no para verificar entrega real.

Los nuevos estados de recepción, pendiente de entrega y cierre pueden producir notificaciones de seguimiento. Registrar medio `correo` en el cierre solo deja constancia de una entrega externa ya realizada; no envía el PDF adjunto. El funcionamiento real de SMTP, worker y enlaces debe comprobarse en el servidor después del despliegue.
