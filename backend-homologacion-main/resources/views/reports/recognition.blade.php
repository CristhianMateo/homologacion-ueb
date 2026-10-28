<!doctype html>
<html lang="es"><head><meta charset="utf-8"><style>
@page { margin: 92pt 71pt 57pt 71pt; }
body { font-family: 'Times New Roman', serif; font-size: 12pt; line-height: 1.15; color: #000; }
header { position: fixed; top: -64pt; left: 0; right: 0; height: 49pt; }
header table { width: 100%; border-collapse: collapse; } header td { vertical-align: middle; border: 0; padding: 0; }
.faculty-logo { width: 195pt; } .institution-mark { width: 31pt; } .header-career { text-align: center; font-weight: bold; font-size: 10pt; }
p { margin: 0 0 11pt; text-align: justify; } .right { text-align: right; } .no-gap { margin-bottom: 0; } .spaced { margin-top: 19pt; }
.quote { margin-left: 35pt; font-style: italic; } .caption { font-style: italic; }
table.data { width: 100%; table-layout: fixed; border-collapse: collapse; font-family: Arial, sans-serif; font-size: 8pt; margin: 5pt 0 10pt; }
table.data th, table.data td { border: .7pt solid #222; padding: 4pt 3pt; text-align: center; vertical-align: middle; overflow-wrap: break-word; }
table.data .subject { text-align: left; } .origin { background: #fae8dc; } .destination { background: #e4efdb; }
thead { display: table-header-group; } tr { page-break-inside: avoid; } .note { font-size: 10pt; }
.signature { width: 100%; border-collapse: collapse; page-break-inside: avoid; margin-top: 30pt; }
.signature td { width: 50%; vertical-align: top; } .signature .signer { border-top: .5pt solid #222; padding-top: 3pt; }
</style></head><body>
@php
  $student = $solicitud->estudiante->nombres_completos;
  $identity = $solicitud->estudiante->cedula ?: 'No registrado';
  $career = $solicitud->carrera->nombre;
  $faculty = $solicitud->carrera->facultad?->nombre ?: 'No registrada';
  $coordinator = $result->coordinador?->nombres_completos ?: 'No registrado';
  $modality = $result->mallaDestino?->modalidad?->nombre ?: 'No registrada';
  $date = now('America/Guayaquil')->locale('es')->translatedFormat('j \\d\\e F \\d\\e Y');
@endphp
<header><table><tr><td style="width:54%">@if(str_contains(mb_strtolower($faculty), 'ciencias administrativas'))<img class="faculty-logo" src="{{ $assets['image3.png'] }}">@else<strong>UNIVERSIDAD ESTATAL DE BOLÍVAR<br>{{ mb_strtoupper($faculty) }}</strong>@endif</td><td class="header-career" style="width:35%">COORDINACIÓN<br>{{ mb_strtoupper($career) }}</td><td style="width:11%;text-align:right"><img class="institution-mark" src="{{ $assets['image2.png'] }}"></td></tr></table></header>
<p class="right no-gap"><strong>Oficio No. {{ $number }}</strong></p>
<p class="right">Guaranda, {{ $date }}</p>
<p class="spaced no-gap">{{ $dean }}<br><strong>DECANO/A DE {{ mb_strtoupper($faculty) }}</strong><br>En su despacho. _</p>
<p class="spaced"><strong>ASUNTO:</strong> Estudio de Reconocimiento por cambio de malla de {{ $student }}.</p>
<p>De mi consideración:</p>
<p>Reciba un cordial saludo y éxitos en su gestión, en atención a la solicitud registrada en el expediente No. {{ $solicitud->id }} y, considerando que:</p>
<p>El Reglamento de Régimen Académico del Consejo de Educación Superior, del 2023, Título IX, Movilidad, Capítulo I, Reconocimiento u Homologación, en el artículo 81 indica:</p>
<p class="quote">“Las IES podrán diseñar e implementar mecanismos de reconocimiento de horas o créditos entre carreras o programas, para facilitar la movilidad interna, cambios de carrera, estudios avanzados de estudiantes de grado, y transiciones en procesos de rediseño curricular. En este último caso, las IES podrán acreditar los avances de un estudiante en la nueva carrera o programa rediseñado, buscando que el tiempo de titulación del estudiante no se incremente. A su vez, buscarán evitar que existan dos o más mallas vigentes de la misma carrera o programa…”.</p>
<p>Referencias de aprobación de cambios curriculares y del plan de transición de la carrera de {{ $career }}: No registrado.</p>
<p>Remito el informe sobre el estudio de reconocimiento de {{ $student }}, con identificación No. {{ $identity }}, estudiante de la carrera de {{ $career }}, de la malla {{ $result->mallaOrigen?->nombre ?: 'No registrada' }} a la malla {{ $result->mallaDestino?->nombre ?: 'No registrada' }}.</p>
<p>En la siguiente tabla se detalla la equivalencia del reconocimiento por cada asignatura:</p>
<p class="caption no-gap">Tabla 1<br>Equivalencia del reconocimiento por asignatura</p>
<table class="data"><thead><tr><th class="origin" colspan="4">Universidad Estatal de Bolívar<br>CARRERA {{ mb_strtoupper($solicitud->carrera_origen ?: $career) }}<br>Malla Antigua</th><th class="destination" colspan="3">Universidad Estatal de Bolívar<br>CARRERA {{ mb_strtoupper($career) }}<br>Malla Vigente</th><th class="destination">Informe Final</th></tr><tr><th class="origin" style="width:5%">No.</th><th class="origin" style="width:8%">Ciclo</th><th class="origin" style="width:24%">Asignatura</th><th class="origin" style="width:8%">Calif.</th><th class="destination" style="width:8%">Ciclo</th><th class="destination" style="width:24%">Asignatura</th><th class="destination" style="width:8%">Calif.</th><th class="destination" style="width:15%">Resultado</th></tr></thead><tbody>
@forelse($comparisons as $row)<tr><td class="origin">{{ $loop->iteration }}</td><td class="origin">{{ $row['origin_cycle'] ?: 'N/R' }}</td><td class="origin subject">{{ $row['origin'] ?: 'No registrada' }}</td><td class="origin">{{ $row['origin_grade'] ?? 'N/R' }}</td><td class="destination">{{ $row['destination_cycle'] }}</td><td class="destination subject">{{ $row['destination'] }}</td><td class="destination">{{ $row['destination_grade'] ?? 'N/R' }}</td><td class="destination">{{ $row['approved'] ? 'Aprueba' : 'No aprueba' }}</td></tr>@empty<tr><td colspan="8">No se registraron equivalencias.</td></tr>@endforelse
</tbody></table>
<p class="note">Nota: Tomado de las asignaturas y calificaciones registradas en el expediente. N/R: no registrado.</p>
<p><strong>CONCLUSIONES Y RECOMENDACIONES:</strong></p>
<p>De acuerdo con las equivalencias registradas para {{ $student }}, con identificación No. {{ $identity }}, se sugiere, salvo mejor criterio, el reconocimiento de {{ $approved->count() }} asignatura(s) en la malla vigente de la Carrera de {{ $career }}, conforme a la tabla de equivalencia de reconocimiento.</p>
<p>Se sugiere revisar, según la programación académica y los prerrequisitos, las siguientes asignaturas de la malla vigente sin equivalencia aprobada:</p>
<table class="data"><thead><tr><th style="width:20%">CICLO</th><th>ASIGNATURAS A MATRICULARSE</th></tr></thead><tbody>@forelse($pending as $cycle => $subjects)<tr><td>{{ $cycle }}</td><td class="subject">@foreach($subjects as $subject){{ $subject->nombre_asignatura }}@if(!$loop->last)<br>@endif @endforeach</td></tr>@empty<tr><td colspan="2">{{ $result->mallaDestino ? 'No se registran asignaturas pendientes en la malla de destino.' : 'No hay malla de destino registrada.' }}</td></tr>@endforelse</tbody></table>
<p>La aplicación del plan de transición y las condiciones de matrícula deberán verificarse con la documentación institucional correspondiente. Referencia de aprobación del plan: No registrado.</p>
<p>Particular que comunico para los trámites legales correspondientes.</p><p>Atentamente,</p>
<table class="signature"><tr><td></td><td class="signer">{{ $coordinator }}<br>Coordinador/a de la Carrera<br>{{ $career }}<br>Modalidad {{ $modality }}</td></tr></table>
<p class="note spaced">Adj: Documentación disponible en el expediente.</p>
</body></html>
