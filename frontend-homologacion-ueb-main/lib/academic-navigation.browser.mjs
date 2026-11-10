import { test } from 'node:test'
import assert from 'node:assert/strict'
import { writeFile } from 'node:fs/promises'
import { resolve } from 'node:path'
import { withBrowser } from './browser-harness.mjs'

const catalog={carreras:[{id:1,nombre:'Software',activa:true},{id:2,nombre:'Contabilidad',activa:true}],tramites:[],estados_solicitud:[],niveles_ciclo:['4','6','7','8'],transiciones:{}}
const fixture=`window.__rows=[];window.__writes=[];window.__queries=[];
const origin={id:1,nombre:'Plan de origen',tipo:'origen',activa:true,asignaturas:[{id:11,codigo_asignatura:'ORI-4',nombre_asignatura:'Programacion inicial',numero_creditos:2,nivel_ciclo:4},{id:12,codigo_asignatura:'ORI-6',nombre_asignatura:'Programacion avanzada',numero_creditos:2,nivel_ciclo:6},{id:13,codigo_asignatura:'ORI-7',nombre_asignatura:'Algoritmos',numero_creditos:4,nivel_ciclo:7}]};
const destination={id:2,nombre:'Plan 2025',tipo:'institucional',activa:true,carrera:{id:1,nombre:'Software'},asignaturas:[{id:21,codigo_asignatura:'UEB-6',nombre_asignatura:'Fundamentos de programacion',numero_creditos:4,nivel_ciclo:6},{id:22,codigo_asignatura:'UEB-8',nombre_asignatura:'Ingenieria',numero_creditos:4,nivel_ciclo:8}]};
const ref=(a,m)=>({id:a.id,codigo:a.codigo_asignatura,nombre:a.nombre_asignatura,creditos:a.numero_creditos,nivel_ciclo:a.nivel_ciclo,malla:{id:m.id,nombre:m.nombre}});
const original=window.fetch.bind(window);window.fetch=async(url,options={})=>{const parsed=new URL(typeof url==='string'?url:url.url,location.origin),path=parsed.pathname.split('/api/v1')[1];if(!path)return original(url,options);window.__queries.push(path+parsed.search);
if(path==='/me')return Response.json({user:{id:4,nombres_completos:'Coordinador de prueba',roles:['coordinador'],cuenta_activa:true,carreras_coordinadas:${JSON.stringify(catalog.carreras)}}});
if(path==='/coordinator/catalogo')return Response.json({data:${JSON.stringify(catalog)}});
if(path==='/coordinator/solicitudes/40')return Response.json({data:{id:40,ciclo_academico:4,estudiante:{id:5,nombres_completos:'Ana Perez'},carrera:{id:1,nombre:'Software'},carrera_origen:'Sistemas',tramite:{tipo_tramite:{nombre:'homologacion'},tipo_proceso:{nombre:'otra_universidad'}},estado_actual:{nombre:'en_proceso'},created_at:'2026-10-27'}});
if(path==='/coordinator/curricula'){const records=parsed.searchParams.get('tipo')==='origen'?[origin]:[destination];return Response.json({data:records,meta:{current_page:1,last_page:1,total:records.length}})}
if(path==='/coordinator/solicitudes/40/comparisons'||path==='/coordinator/comparisons/1'){
if(options.method==='POST'||options.method==='PUT'){const body=JSON.parse(options.body);window.__writes.push(body);window.__rows=[{id:1,asignatura_origen:ref(origin.asignaturas[0],origin),asignaturas_origen:origin.asignaturas.filter(a=>body.asignaturas_origen_ids.includes(a.id)).map(a=>ref(a,origin)),asignatura_destino:ref(destination.asignaturas.find(a=>a.id===body.asignatura_destino_id),destination),porcentaje_coincidencia:body.porcentaje_coincidencia,observacion:body.observacion}]}
return Response.json({data:window.__rows})}
return Response.json({data:[],meta:{current_page:1,last_page:1,total:0},sin_leer:0});};`

for(const theme of ['light','dark'])test(`comparacion ${theme}: conserva materias entre ciclos, guarda dos por una y respeta el par de mallas`,{timeout:60000},async()=>{
 await withBrowser(`localStorage.setItem('ueb-workspace-preferences',JSON.stringify({theme:'${theme}'}));${fixture}`,'solicitudes/40',async({until,evaluate,fill,send})=>{
  await until("document.querySelector('select[aria-label=\"Ciclo de origen\"]')")
  assert.equal(await evaluate("document.querySelector('select[aria-label=\"Ciclo de origen\"]').value"),'4')
  await evaluate("document.querySelector('.curriculum-side input[type=checkbox]').click()")
  await fill('input[aria-label="Nota de origen de Programacion inicial"]','8')
  await fill('select[aria-label="Ciclo de origen"]','6')
  assert.equal(await evaluate("document.querySelectorAll('.comparison-selected-items button').length"),1)
  await evaluate("document.querySelector('.curriculum-side input[type=checkbox]').click()")
  await fill('input[aria-label="Nota de origen de Programacion avanzada"]','9')
  await fill('select[aria-label="Ciclo de origen"]','7')
  assert.equal(await evaluate("document.querySelector('.curriculum-side input[type=checkbox]').disabled"),true)
  await fill('select[aria-label="Ciclo de destino"]','6')
  await evaluate("document.querySelector('input[name=comparison-destination]').click()")
  assert.equal(await evaluate("document.querySelector('input[name=comparison-destination]:checked').closest('label').querySelector('.destination-grade-badge')?.textContent"),'8,50')
  assert.equal(await evaluate("document.querySelector('.destination-grade')"),null)
  await fill('select[aria-label="Ciclo de destino"]','8')
  await fill('input[aria-label="Buscar materias de destino"]','Sin coincidencias')
  assert.equal(await evaluate("document.querySelector('input[name=comparison-destination]:checked').value"),'21')
  assert.equal(await evaluate("!!(document.querySelector('.curriculum-side').compareDocumentPosition(document.querySelector('.percentage-field')) & Node.DOCUMENT_POSITION_FOLLOWING)"),true)
  await evaluate("document.querySelector('button[aria-label=\"90 % de similitud\"]').click()")
  assert.deepEqual(await evaluate("Array.from(document.querySelectorAll('.percentage-options button')).map(button=>button.textContent.trim())"),['80 %','85 %','90 %','95 %','100 %','Otro valor'])
  assert.equal(await evaluate("document.querySelector('button[aria-label=\"90 % de similitud\"]').getAttribute('aria-pressed')"),'true')
  await evaluate("Array.from(document.querySelectorAll('.percentage-options button')).find(button=>button.textContent.includes('Otro valor')).click()")
  await until("document.querySelector('input[aria-label=\"Otro porcentaje de similitud\"]')")
  await fill('input[aria-label="Otro porcentaje de similitud"]','79.99')
  assert.equal(await evaluate("document.querySelector('.manual-comparison-form').checkValidity()"),false)
  await fill('input[aria-label="Otro porcentaje de similitud"]','82.5')
  assert.equal(await evaluate("document.querySelector('.manual-comparison-form').checkValidity()"),true)
  if(theme==='light')await evaluate("document.querySelector('button[aria-label=\"90 % de similitud\"]').click()")
  assert.equal(await evaluate("document.querySelector('.manual-comparison-form').checkValidity()"),true)
  await evaluate("document.querySelector('.curriculum-comparison').scrollIntoView({block:'center'})")
  const screenshot=await send('Page.captureScreenshot',{format:'png'})
  await writeFile(resolve(`../backend-homologacion-main/storage/framework/cache/academic-cycles-${theme}.png`),Buffer.from(screenshot.data,'base64'))
  await evaluate("document.querySelector('.manual-comparison-form').requestSubmit()")
    await until("Array.from(document.querySelectorAll('button')).some(b=>b.textContent==='Confirmar y guardar automáticamente')")
    await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent==='Confirmar y guardar automáticamente').click()")
  await until('window.__writes.length===1')
  assert.deepEqual(await evaluate('window.__writes[0].asignaturas_origen_ids'),[11,12])
  assert.equal(await evaluate('window.__writes[0].asignatura_destino_id'),21)
  assert.equal(await evaluate('window.__writes[0].porcentaje_coincidencia'),theme==='light'?90:82.5)
  assert.deepEqual(await evaluate('window.__writes[0].calificaciones_origen'),{'11':8,'12':9})
  await until("document.querySelector('.comparison-similarity')")
  await evaluate("Array.from(document.querySelectorAll('.analysis-steps button')).find(b=>b.textContent.includes('Elegir mallas')).click()")
  await until("document.querySelector('.analysis-stage select')?.disabled")
  assert.equal(await evaluate("document.querySelectorAll('.analysis-stage select:disabled').length"),2)
  await send('Emulation.setDeviceMetricsOverride',{width:390,height:900,deviceScaleFactor:1,mobile:true})
  assert.equal(await evaluate('document.documentElement.scrollWidth<=innerWidth'),true)
 })
})

test('navegación: unifica estudiantes y conserva las mallas autorizadas',{timeout:60000},async()=>{
 await withBrowser(fixture,'mallas',async({until,evaluate,fill})=>{
  await until("document.querySelector('select[aria-label=Tipo]')")
  assert.deepEqual(await evaluate("Array.from(document.querySelectorAll('.sidebar nav a')).map(a=>a.getAttribute('href'))"),['#/','#/estudiantes','#/mallas','#/homologacion','#/registro-notas','#/reconocimiento','#/decanato'])
  assert.equal(await evaluate("document.querySelector('select[aria-label=\"Filtrar mallas por carrera\"]')"),null)
  await fill('select[aria-label=Tipo]','origen')
  await until("window.__queries.some(q=>q.includes('/coordinator/curricula')&&q.includes('tipo=origen'))")
  await evaluate("location.hash='/importar-estudiantes'")
  await until("document.querySelector('.csv-import-panel')")
  assert.equal(await evaluate("document.body.textContent.includes('Estudiantes del padrón')"),false)
  assert.equal(await evaluate("Array.from(document.querySelectorAll('a')).some(a=>a.textContent==='Consultar estudiantes registrados'&&a.getAttribute('href')==='#/estudiantes')"),true)
 })
})


test('Estudiantes reúne padrón, filtros, importación y registro manual con regreso al listado',{timeout:60000},async()=>{
 const directoryMock=fixture+`
 const previousDirectoryFetch=window.fetch.bind(window);
 window.__directory=[{id:9,nombres:'Ana',apellidos:'Importada',cedula:'TEST009',email:'ana@example.test',numero_celular:null,carrera_id:1,ciclo_academico:3,carrera:{id:1,nombre:'Software',numero_ciclos:8}}];window.__directoryQueries=[];
 const registerCatalog={facultades:[{id:1,nombre:'Facultad',activa:true}],carreras:[{id:1,nombre:'Software',activa:true,facultad_id:1,numero_ciclos:8}]};
 window.fetch=async(url,options={})=>{const parsed=new URL(typeof url==='string'?url:url.url,location.origin);const path=parsed.pathname.split('/api/v1')[1];
 if(path==='/coordinator/student-register/catalog'||path==='/coordinator/catalogo')return Response.json({data:{...registerCatalog,tramites:[],carreras_origen:[]}});
 if(path==='/coordinator/student-register'){
  if(options.method==='POST'){const body=JSON.parse(options.body);window.__directory.push({id:10,...body,carrera:{id:1,nombre:'Software'}});return Response.json({message:'Estudiante añadido'},{status:201})}
  window.__directoryQueries.push(parsed.search);let rows=window.__directory;if(parsed.searchParams.has('ciclo'))rows=rows.filter(r=>r.ciclo_academico===Number(parsed.searchParams.get('ciclo')));if(parsed.searchParams.has('search'))rows=rows.filter(r=>(r.nombres+' '+r.apellidos).includes(parsed.searchParams.get('search')));return Response.json({data:rows,current_page:1,last_page:1,total:rows.length});
 }
 if(path==='/coordinator/students')return Response.json({data:[],meta:{current_page:1,last_page:1,total:0}});
 return previousDirectoryFetch(url,options);};`;
 await withBrowser(directoryMock,'estudiantes',async({until,evaluate,fill,send})=>{
  await until("document.querySelector('.student-directory-filters')")
  await until("document.body.innerText.includes('Ana Importada')")
  const desktopShot=await send('Page.captureScreenshot',{format:'png'});await writeFile(resolve('../backend-homologacion-main/storage/framework/cache/coordinador-estudiantes-unificado.png'),Buffer.from(desktopShot.data,'base64'))
  assert.equal(await evaluate("Array.from(document.querySelectorAll('.sidebar nav a')).filter(a=>a.textContent.includes('Estudiantes')).length"),1)
  assert.equal(await evaluate("document.querySelector('.sidebar a[href=\"#/importar-estudiantes\"]')"),null)
  await fill('select[aria-label="Filtrar padrón por ciclo"]','3')
  await until("new URLSearchParams(window.__directoryQueries.at(-1)).get('ciclo')==='3'")
  await evaluate("document.querySelector('a[href=\"#/estudiantes/importar\"]').click()")
  await until("document.querySelector('.csv-import-panel')")
  assert.equal(await evaluate("document.querySelector('.sidebar a[aria-current=page]').textContent.trim()"),'Estudiantes')
  await evaluate("Array.from(document.querySelectorAll('a')).find(a=>a.textContent==='Consultar estudiantes registrados').click()")
  await until("document.querySelector('.student-directory-filters')")
  await evaluate("document.querySelector('a[href=\"#/estudiantes/registrar\"]').click()")
  await until("document.querySelector('.manual-student-register')")
  await fill('select[name=facultad_id]','1');await fill('select[name=carrera_id]','1');await fill('select[name=tipo_identificacion]','pasaporte')
  await fill('input[name=cedula]','NEW001');await fill('input[name=nombres]','Luis');await fill('input[name=apellidos]','Nuevo');await fill('input[name=email]','nuevo@example.test');await fill('select[name=ciclo_academico]','4')
  await evaluate("document.querySelector('.manual-student-register').requestSubmit()")
  await until("document.body.innerText.includes('Confirmar registro manual')")
  await evaluate("document.querySelector('.manual-student-register').requestSubmit()")
  await until("document.querySelector('.student-directory-filters') && document.body.innerText.includes('Luis Nuevo')")
  await evaluate("document.querySelector('a[href=\"#/estudiantes/cuentas\"]').click()")
  await until("document.body.innerText.includes('Cuentas y procesos de estudiantes')")
  await send('Emulation.setDeviceMetricsOverride',{width:390,height:900,deviceScaleFactor:1,mobile:true})
  await evaluate("location.hash='/estudiantes'")
  await until("document.querySelector('.student-directory-filters')")
  assert.equal(await evaluate('document.documentElement.scrollWidth<=innerWidth'),true)
 })
})
