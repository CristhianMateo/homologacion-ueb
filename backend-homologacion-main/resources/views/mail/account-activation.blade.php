<!DOCTYPE html>
<html lang="es">
<body style="font-family:Arial,sans-serif;color:#18352c;background:#f5f7f6;padding:24px">
<main style="max-width:560px;margin:auto;background:white;padding:32px;border-radius:12px">
    <h1>Tu cuenta UEB está creada</h1>
    <p>Hola, {{ $nombre }}:</p>
    <p>Se ha creado tu cuenta en el Sistema de Homologación y Reconocimiento de la UEB con el correo {{ $email }}.</p>
    <p>Establece tu contraseña personal antes de ingresar al sistema.</p>
    <p><a href="{{ $url }}" style="display:inline-block;background:#136847;color:white;padding:12px 20px;border-radius:6px">Establecer mi contraseña</a></p>
    <p>@if ($firstAccess) Este enlace no tiene fecha de caducidad y se puede utilizar una sola vez. @else Este enlace caduca en {{ $minutos }} minutos y se puede utilizar una sola vez. @endif</p>
    <p>Si el botón no funciona, copia este enlace en tu navegador: <a href="{{ $url }}">{{ $url }}</a></p>
    <p>Sistema de Homologación y Reconocimiento — UEB</p>
</main>
</body>
</html>
