<!doctype html>
<html lang="es"><head><meta charset="utf-8"><style>
@page { margin: 80pt 57pt 62pt 85pt; }
body { font-family: DejaVu Sans, sans-serif; font-size: 9pt; line-height: 1.35; color: #111; }
header { position: fixed; top: -69pt; left: 0; right: 0; height: 58pt; }
footer { position: fixed; bottom: -48pt; left: 0; right: 0; height: 35pt; border-top: 1pt solid #17374d; }
.header-table, .signature { width: 100%; border: 0; }
.header-table td, .signature td { border: 0; padding: 0; vertical-align: middle; }
.ueb { width: 70pt; } .faculty { width: 88pt; } .mark { width: 26pt; } .address { width: 165pt; }
.career { text-align: center; color: #17374d; font-family: DejaVu Serif, serif; font-weight: bold; font-size: 9pt; }
p { margin: 0 0 8pt; text-align: justify; } .right { text-align: right; } .center { text-align: center; }
.spaced { margin-top: 14pt; } .page-break { page-break-before: always; }
h1 { text-align: center; font-size: 11pt; margin: 0 0 18pt; } h2 { font-size: 10pt; margin: 14pt 0 8pt; }
.signature { margin-top: 15pt; page-break-inside: avoid; }
.signature td { vertical-align: top; } .signature .rule { border-top: .5pt solid #222; padding-top: 4pt; }
table.data { width: 100%; border-collapse: collapse; font-size: 7pt; margin: 7pt 0; table-layout: fixed; }
table.data th, table.data td { border: .6pt solid #555; padding: 4pt 3pt; vertical-align: top; overflow-wrap: break-word; }
table.data th { font-weight: bold; } thead { display: table-header-group; } tr { page-break-inside: avoid; }
.origin { background: #fae6d9; } .destination { background: #e3efd8; } .note { font-size: 8pt; }
</style></head><body>
@php
  $student = $solicitud->estudiante->nombres_completos;
  $identity = $solicitud->estudiante->cedula ?: 'No registrado';
  $career = $solicitud->carrera->nombre;
  $coordinator = $result->coordinador->nombres_completos;
  $originCareer = $solicitud->carrera_origen ?: 'No registrado';
  $modality = $result->mallaDestino?->modalidad?->nombre ?: 'No registrado';
  $originModality = $result->mallaOrigen?->modalidad?->nombre ?: 'No registrado';
  $today = now('America/Guayaquil');
@endphp
<header><table class="header-table"><tr><td style="width:24%"><img class="ueb" src="{{ $assets['image3.png'] }}"></td><td style="width:48%" class="career">{{ mb_strtoupper($career) }}</td><td style="width:19%" class="career">@if(str_contains(mb_strtolower($solicitud->carrera->facultad?->nombre ?? ''), 'ciencias administrativas'))<img class="faculty" src="{{ $assets['image4.png'] }}">@else{{ mb_strtoupper($solicitud->carrera->facultad?->nombre ?: 'Facultad no registrada') }}@endif</td><td style="width:9%"><img class="mark" src="{{ $assets['image1.png'] }}"></td></tr></table></header>
<footer><img class="address" src="{{ $assets['image5.png'] }}"></footer>
<p class="right">Guaranda, {{ $today->locale('es')->translatedFormat('j \d\e F \d\e Y') }}</p>
<p class="right">Oficio No. {{ $number }}</p>
<p class="spaced">Señor/a<br>Decano/a<br>{{ $solicitud->carrera->facultad?->nombre ?: 'Facultad no registrada' }}<br>Presente. -</p>
<p class="spaced">De mi consideración:</p>
<p>Luego de expresarle un cordial saludo, en atención a la petición recibida desde el Decanato sobre la solicitud presentada por el estudiante <strong>{{ $student }}</strong>, portador de C.I. <strong>{{ $identity }}</strong>, detallo a continuación informe correspondiente:</p>
<p>Por la atención a la presente le reitero mi agradecimiento.</p>
<p class="spaced">Atentamente,</p>
<table class="signature"><tr><td style="width:50%">&nbsp;</td><td class="rule">{{ $coordinator }}<br>Coordinador/a de la Carrera<br>{{ $career }}<br>Modalidad {{ $modality }}</td></tr></table>
<div class="page-break"></div>
<h1>INFORME TÉCNICO DE HOMOLOGACIÓN</h1>
<h2>1. DATOS INFORMATIVOS</h2>
<p>1.1. <strong>Asunto:</strong> Estudio de homologación por {{ $coordinator }}<br>1.2. <strong>Facultad:</strong> {{ $solicitud->carrera->facultad?->nombre ?: 'No registrado' }}<br>1.3. <strong>Carrera:</strong> {{ $career }} modalidad {{ $modality }}<br>1.4. <strong>Estudiante:</strong> {{ $student }}<br>1.5. <strong>Fecha:</strong> {{ $today->format('d/m/Y') }}</p>
<h2>2. ANTECEDENTES</h2>
<p>El {{ $solicitud->created_at?->timezone('America/Guayaquil')->format('d/m/Y') ?: 'No registrado' }} se registra la solicitud de {{ $student }}, portador de C.I. {{ $identity }}, para el estudio de homologación en la carrera de {{ $career }}, modalidad {{ $modality }}. Los estudios de origen constan en {{ $solicitud->procedencia_estudios ?: 'No registrado' }}, carrera de {{ $originCareer }}, modalidad {{ $originModality }}. Ciclo registrado: {{ $solicitud->ciclo_academico ?: ($background?->periodo_cursado ?: 'No registrado') }}.</p>
@if(!empty($texts['antecedentes']))<p>{{ $texts['antecedentes'] }}</p>@endif
<h2>3. FUNDAMENTACIÓN LEGAL</h2>
<p>Que, la Ley Orgánica de Educación Superior en el Artículo 4, manifiesta:</p>
<p>El derecho a la educación Superior consiste en el ejercicio efectivo de la igualdad de oportunidades, en función de los méritos respectivos, a fín de acceder a una formación académica y profesional con producción de conocimiento pertinente y de excelencia.</p>
<p>El Reglamento de Régimen Académico del Consejo de Educación Superior del 9 de marzo del 2023, en el Capítulo II, Cambios de Carrera e IES, en el Artículo 79 indica:</p>
<p>Cambio de carrera y cambio de institución de educación superior. - Los cambios de carrera están sujetos a los procesos de admisión establecidos por cada institución de educación superior, observando la normativa vigente del Sistema de Educación Superior.</p>
<p>El cambio de carrera podrá realizarse en la misma o diferente institución de educación superior, según las siguientes reglas:</p>
<p>a) Cambio de carrera dentro de una misma IES pública: procede cuando se ha cursado al menos un periodo académico, de acuerdo a los mecanismos establecidos por la IES. Para efectos de gratuidad se podrá realizar el cambio por una sola vez.</p>
<p>Si el estudiante se retira antes de aprobar el primer periodo académico establecido en la carrera, deberá iniciar el proceso de admisión establecido en el sistema de educación superior. Esta regla no aplica para el caso de reingresos.</p>
<p>En todos estos casos, la IES deberá observar que el aspirante cumpla con el puntaje mínimo de admisión de cohorte de la carrera receptora en el periodo académico correspondiente en el cual solicita su movilidad.</p>
<p>El Reglamento de Régimen Académico del Consejo de Educación Superior del 9 de marzo del 2023, en el Título IX, Movilidad, Capítulo I, Reconocimiento u Homologación, en el Artículo 82 indica: “La homologación consiste en la transferencia de créditos, de asignaturas, cursos o sus equivalentes aprobados, …”</p>
<p>La IES receptora será responsable de verificar que los estudios homologados garanticen la consecución del perfil de egreso, así como los requisitos de titulación contenidos en la resolución de aprobación de la carrera o programa.</p>
<p>La IES determinará la equivalencia de los créditos, en cualquier nivel de estudios superiores, pudiendo validarse u homologarse hasta la totalidad de la carrera o programas.</p>
<p>El mismo artículo refiere sobre el posible mecanismo de homologación, citando el adecuado para este estudio:</p>
<p>“La homologación se podrá realizar mediante análisis comparativo de contenidos, el cual consiste en la transferencia de horas y/o créditos mediante la comparación de contenidos del micro currículo; siempre que el contenido, profundidad y carga horaria del curso, asignatura o su equivalente, sean al menos equivalentes al 80% de aquel de la entidad receptora. Sólo podrá realizarse hasta diez (10) años después de la aprobación de la asignatura, curso o su equivalente”</p>
<h2>4. EQUIVALENCIA DE HOMOLOGACIÓN</h2>
@if(!empty($texts['analisis']))<p>{{ $texts['analisis'] }}</p>@endif
<p><em>Tabla 1<br>Detalle de homologación</em></p>
<table class="data"><thead><tr><th class="origin" colspan="4">{{ $solicitud->procedencia_estudios ?: 'No registrado' }}<br>CARRERA {{ mb_strtoupper($originCareer) }}<br>MALLA {{ $result->mallaOrigen?->nombre ?: 'No registrado' }}</th><th class="destination" colspan="4">UNIVERSIDAD ESTATAL DE BOLÍVAR<br>CARRERA {{ mb_strtoupper($career) }}<br>MALLA {{ $result->mallaDestino?->nombre ?: 'No registrado' }}</th></tr><tr><th class="origin">No.</th><th class="origin">Ciclo</th><th class="origin">Asignatura</th><th class="origin">Calif.</th><th class="destination">Ciclo</th><th class="destination">Asignatura</th><th class="destination">Calif.</th><th class="destination">Resultado</th></tr></thead><tbody>
@forelse($comparisons as $row)<tr><td class="origin">{{ $loop->iteration }}</td><td class="origin">{{ $row['origin_cycle'] }}</td><td class="origin">{{ $row['origin'] }}<br>{{ $row['origin_credits'] }} créditos</td><td class="origin">{{ $row['origin_grade'] }}</td><td class="destination">{{ $row['destination_cycle'] }}</td><td class="destination">{{ $row['destination'] }}<br>{{ $row['destination_credits'] }} créditos</td><td class="destination">{{ $row['destination_grade'] }}</td><td class="destination">{{ $row['approved'] ? 'Homologada' : 'No homologada' }}<br>{{ $row['similarity'] }} %</td></tr>@empty<tr><td colspan="8">Sin equivalencias registradas.</td></tr>@endforelse
</tbody></table>
<p class="note">Nota: Tomado de las asignaturas registradas en el expediente.<br>Elaborado: {{ $coordinator }}</p>
<h2>5. CONCLUSIONES</h2>
@if(!empty($texts['conclusiones']))<p>{{ $texts['conclusiones'] }}</p>@endif
<p>1. {{ $student }}, portador de C.I. {{ $identity }}, presenta estudios de origen con ciclo registrado: {{ $solicitud->ciclo_academico ?: 'No registrado' }}. Período académico: No registrado.</p>
<p>2. Puntaje de admisión: No registrado. Puntaje de cohorte: No registrado. Referencia y fecha de la resolución de movilidad: No registrado.</p>
<p>3. De acuerdo al análisis de los contenidos y número de créditos de las asignaturas, se presenta el resultado de homologación en la carrera de {{ $career }}, conforme se expone en la siguiente tabla:</p>
<p><em>Tabla 2<br>Asignaturas que son Homologadas</em></p>
<table class="data"><thead><tr><th style="width:15%">Ciclo</th><th>Asignaturas Homologadas</th><th style="width:22%">No. de asignaturas</th></tr></thead><tbody>
@forelse($approved->groupBy('destination_cycle') as $cycle => $group)<tr><td>{{ $cycle }}</td><td>@foreach($group as $row){{ $loop->iteration }}. {{ $row['destination'] }}<br>@endforeach</td><td>{{ $group->count() }}</td></tr>@empty<tr><td colspan="3">No existen asignaturas homologadas registradas.</td></tr>@endforelse
</tbody></table>
<p>Asignaturas de destino sin equivalencia registrada:</p>
@forelse($pending as $cycle => $subjects)<p>Ciclo {{ $cycle }}: {{ $subjects->pluck('nombre_asignatura')->implode(', ') }}.</p>@empty<p>No se registran asignaturas pendientes en la malla seleccionada.</p>@endforelse
<h2>6. RECOMENDACIÓN</h2>
<p>Se remite el estudio de homologación para conocimiento y consideración de la autoridad competente. Período Académico Ordinario: No registrado.</p>
@if(!empty($texts['recomendaciones']))<p>{{ $texts['recomendaciones'] }}</p>@endif
<p>Particular que comunico para los fines pertinentes.</p><p>Atentamente,</p>
<table class="signature"><tr><td style="width:50%">&nbsp;</td><td class="rule">{{ $coordinator }}<br>Coordinador/a de la Carrera<br>{{ $career }}<br>Modalidad {{ $modality }}</td></tr></table>
</body></html>
