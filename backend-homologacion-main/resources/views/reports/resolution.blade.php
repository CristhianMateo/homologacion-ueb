<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Resolución {{ $content['numero'] }}</title>
<style>
@page { margin: 107pt 49pt 57pt; }
body { font-family: "DejaVu Sans", sans-serif; font-size: 9.3pt; line-height: 1.45; color: #20252a; }
header { position: fixed; top: -73pt; left: 0; right: 0; height: 58pt; border-bottom: .6pt solid #b6bec7; }
table { width: 100%; border-collapse: collapse; table-layout: fixed; }
header td { vertical-align: middle; }
.brand { width: 36%; } .brand img { width: 133pt; }
.office { width: 25%; text-align: center; font-size: 10pt; font-weight: bold; letter-spacing: 1pt; }
.faculty { width: 39%; text-align: right; font-size: 6.4pt; line-height: 1.35; font-weight: bold; text-transform: uppercase; }
.reference { font-size: 8pt; font-weight: bold; margin-top: 2pt; overflow-wrap: break-word; }
.recipient { margin: 17pt 0 13pt; line-height: 1.45; }
.recipient strong { font-size: 9pt; }
p { text-align: justify; margin: 0 0 8pt; overflow-wrap: break-word; }
.subject { font-size: 9pt; margin: 0 0 12pt; }
h1 { font-size: 10pt; letter-spacing: 1.1pt; text-align: center; margin: 15pt 0 10pt; page-break-after: avoid; }
.section-label { font-weight: bold; font-size: 8.2pt; margin: 11pt 0 5pt; page-break-after: avoid; }
.signature { page-break-inside: avoid; margin-top: 15pt; }
.signature-space { height: 65pt; }
.signer { font-weight: bold; margin-bottom: 0; }
.role { font-size: 8pt; font-weight: bold; margin: 0; }
.signature-faculty { font-size: 7.2pt; color: #555; margin-top: 3pt; }
.archive { margin-top: 14pt; font-size: 7pt; }
footer { position: fixed; bottom: -35pt; left: 0; right: 0; border-top: .5pt solid #c9ced4; padding-top: 6pt; font-size: 6.4pt; color: #626a73; }
footer .notice { width: 77%; line-height: 1.3; }
</style>
</head>
<body>
<header><table><tr>
<td class="brand"><img src="{{ $logo }}" alt="Universidad Estatal de Bolívar"></td>
<td class="office">DECANATO</td>
<td class="faculty">{{ $solicitud->carrera->facultad->nombre }}</td>
</tr></table></header>
<footer><div class="notice">Expediente #{{ $solicitud->id }} · Modelo basado en referencia visual; pendiente de validación institucional. La firma electrónica se verifica en el PDF firmado.</div></footer>
<div>Guaranda, {{ $date }}</div>
<div class="reference">{{ $content['numero'] }}</div>
<div class="recipient">Señor/a<br><strong>COORDINADOR/A ACADÉMICO/A DE CARRERA</strong><br>{{ $solicitud->carrera->nombre }}<br>Presente. –</div>
<p class="subject"><strong>Asunto:</strong> Resolución de {{ $procedure }} de estudios.</p>
<p>De mi consideración:</p>
@if ($council)
<p>Para su conocimiento y fines pertinentes, se comunica la decisión del Consejo registrada con referencia <strong>{{ $expediente->consejo_referencia }}</strong>, de fecha {{ $expediente->consejo_fecha->locale('es')->isoFormat('D [de] MMMM [de] YYYY') }}, correspondiente al proceso de {{ $procedure }} del expediente señalado.</p>
@else
<p>En atención al informe técnico académico que consta en el expediente, se presenta la resolución correspondiente al proceso de {{ $procedure }} de <strong>{{ $solicitud->estudiante->nombres_completos }}</strong>, con identificación <strong>{{ $solicitud->estudiante->cedula }}</strong>, de la carrera de {{ $solicitud->carrera->nombre }}.</p>
@endif
@foreach (['antecedentes' => 'ANTECEDENTES', 'fundamentos' => 'FUNDAMENTOS'] as $key => $label)
@if (filled($content[$key] ?? null))
<div class="section-label">{{ $label }}</div>
@foreach (preg_split('/\R+/u', trim($content[$key])) as $paragraph)
<p>{{ $paragraph }}</p>
@endforeach
@endif
@endforeach
<h1>RESUELVE</h1>
@foreach (preg_split('/\R+/u', trim($content['disposiciones'] ?? '')) as $paragraph)
<p>{{ $paragraph }}</p>
@endforeach
<div class="signature">
<p>Atentamente,</p>
<div class="signature-space"></div>
@if ($dean)<p class="signer">{{ $dean }}</p>@endif
<p class="role">DECANO/A</p>
<p class="signature-faculty">{{ $solicitud->carrera->facultad->nombre }}</p>
<div class="archive">c.c. Archivo · Expediente de {{ $procedure }} #{{ $solicitud->id }}</div>
</div>
</body>
</html>
