<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>Verificación de firma electrónica · UEB</title>
    <style>
        *{box-sizing:border-box}body{margin:0;background:#f2f6fc;color:#193858;font:16px/1.6 system-ui,sans-serif}header{background:#123765;color:white;padding:22px max(20px,calc((100% - 820px)/2))}header strong{font-size:28px;letter-spacing:-1px}header p{margin:0;color:#d5e4f8;font-size:14px}main{max-width:860px;margin:30px auto;padding:0 20px}section{background:white;border:1px solid #dae5f2;border-radius:16px;padding:28px;box-shadow:0 6px 22px #1938580a}h1{font-size:25px;line-height:1.3;margin:0 0 18px}.status{padding:16px;border-radius:10px;background:#e9f7f0;color:#225c42;font-weight:700}.status.bad{background:#fff0ef;color:#922e29}.status.pending{background:#fff7e6;color:#73531d}.note{background:#fff7e6;color:#73531d;padding:16px;border-radius:10px;font-size:14px;margin-top:20px}dl{display:grid;grid-template-columns:170px minmax(0,1fr);gap:12px 20px;margin:24px 0}dt{color:#61738a}dd{margin:0;font-weight:600;overflow-wrap:anywhere}details{border-top:1px solid #e4ebf4;padding-top:18px}summary{cursor:pointer}code{display:block;overflow-wrap:anywhere;margin-top:12px;font-size:13px}footer{font-size:13px;color:#657890;margin-top:20px}@media(max-width:550px){section{padding:20px}dl{grid-template-columns:1fr;gap:3px}dd{margin-bottom:12px}}
    </style>
</head>
<body>
<header><strong>UEB</strong><p>Universidad Estatal de Bolívar</p></header>
<main><section>
    <h1>Verificación de firma electrónica</h1>
    <div class="status{{ ! $intact ? ' bad' : ($record->estado === 'valida' ? '' : ' pending') }}">{{ ! $intact ? 'No se pudo comprobar la integridad del archivo firmado.' : ($record->estado === 'valida' ? 'Archivo firmado y sin alteraciones.' : 'Archivo firmado y sin alteraciones; emisor sin verificar.') }}</div>
    <dl>
        <dt>Documento</dt><dd>{{ $document->tipo === 'informe' ? 'Informe técnico' : 'Resolución' }} · versión {{ $document->version }}</dd>
        <dt>Firmante</dt><dd>{{ $record->titular }}</dd>
        <dt>Entidad emisora</dt><dd>{{ $record->emisor }}</dd>
        <dt>Fecha de firma</dt><dd>{{ $record->firmado_at->timezone('America/Guayaquil')->format('d/m/Y H:i:s') }} (Ecuador)</dd>
        <dt>Confianza del emisor</dt><dd>{{ $record->estado === 'valida' ? 'Verificada' : 'Sin verificar' }}</dd>
    </dl>
    <p class="note">La firma se comprobó al generarse. {{ $record->estado === 'valida' ? 'Se confirmó la confianza en la entidad emisora.' : 'No se pudo confirmar la confianza en la entidad emisora del certificado.' }} No se comprobó si el certificado fue revocado. El resultado corresponde al archivo conservado en el servidor.</p>
    <details><summary>Ver huella de integridad del PDF (SHA-256)</summary><code>{{ $record->hash_sha256 }}</code></details>
</section><footer>La consulta no permite descargar documentos académicos ni acceder al expediente del estudiante.</footer></main>
</body></html>
