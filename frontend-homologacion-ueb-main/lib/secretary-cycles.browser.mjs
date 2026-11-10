import { test } from 'node:test'
import assert from 'node:assert/strict'
import { writeFile } from 'node:fs/promises'
import { join } from 'node:path'
import { withBrowser } from './browser-harness.mjs'

async function chooseDestination({until,evaluate,fill}) {
 if (!await evaluate("!!document.querySelector('select[name=facultad_id]')")) return
 await until("document.querySelector('select[name=facultad_id] option[value=\"1\"]')")
 await fill('select[name=facultad_id]','1')
 await fill('select[name=carrera_id]','1')
 await fill('select[name=modalidad_id]','1')
}

test('Secretaría abre primero los ciclos, cuenta estudiantes y separa los que no tienen ciclo',{timeout:45000},async()=>{
 await withBrowser(`
 window.__lists=[];window.__summaries=[];
 const rows=[{id:1,nombres:'Ana',apellidos:'CicloTres',cedula:'A',carrera_id:1,ciclo_academico:3},{id:2,nombres:'Luis',apellidos:'CicloCuatro',cedula:'B',carrera_id:1,ciclo_academico:4},{id:3,nombres:'Maria',apellidos:'Pendiente',cedula:'C',carrera_id:1,ciclo_academico:null}];
 const original=window.fetch.bind(window);window.fetch=async(url,options={})=>{const parsed=new URL(typeof url==='string'?url:url.url,location.origin);const path=parsed.pathname.split('/api/v1')[1];if(!path)return original(url,options);
 if(path==='/me')return Response.json({user:{id:3,nombres_completos:'Secretaría',roles:['secretaria'],cuenta_activa:true}});
 if(path==='/secretary/catalog')return Response.json({data:{carreras:[{id:1,nombre:'Administración',numero_ciclos:8,modalidades:[]}],coordinaciones:[],carreras_origen:[],tramites:[]}});
 let filtered=rows.filter(r=>!parsed.searchParams.get('search')||(r.nombres+' '+r.apellidos).includes(parsed.searchParams.get('search')));
 if(path==='/secretary/students/cycle-summary'){window.__summaries.push(parsed.search);return Response.json({data:{total:filtered.length,sin_ciclo:filtered.filter(r=>r.ciclo_academico===null).length,ciclos:[3,4].map(c=>({ciclo:c,total:filtered.filter(r=>r.ciclo_academico===c).length}))}})}
 if(path==='/secretary/students'){window.__lists.push(parsed.search);if(parsed.searchParams.has('ciclo'))filtered=filtered.filter(r=>r.ciclo_academico===Number(parsed.searchParams.get('ciclo')));if(parsed.searchParams.get('sin_ciclo')==='1')filtered=filtered.filter(r=>r.ciclo_academico===null);return Response.json({data:filtered,total:filtered.length,current_page:1,last_page:1})}
 return Response.json({data:[],sin_leer:0});};
 `,'estudiantes',async({until,evaluate,fill,send})=>{
  await until("document.querySelector('select[aria-label=\"Carrera del estudiante\"] option[value=\"1\"]')")
  await fill('select[aria-label="Carrera del estudiante"]','1')
  await until("document.querySelector('[data-cycle=none]')")
  await until("document.querySelector('[data-cycle=\"3\"]').getAttribute('aria-label')==='Ciclo 3: 1 estudiantes'")
  assert.equal(await evaluate('window.__lists.length'),0)
  assert.equal(await evaluate("document.querySelector('.intake-students-table')"),null)
  await evaluate("document.querySelector('[data-cycle=\"3\"]').click()")
  await until("document.querySelector('.intake-students-table')?.textContent.includes('CicloTres')")
  assert.equal(await evaluate("document.querySelector('.intake-students-table').textContent.includes('CicloCuatro')"),false)
  await evaluate("document.querySelector('[data-cycle=\"4\"]').click()")
  await until("document.querySelector('.intake-students-table')?.textContent.includes('CicloCuatro')")
  assert.equal(await evaluate("document.querySelector('.intake-students-table').textContent.includes('CicloTres')"),false)
  await evaluate("document.querySelector('[data-cycle=none]').click()")
  await until("document.querySelector('.intake-students-table')?.textContent.includes('Pendiente')")
  assert.equal(await evaluate("new URLSearchParams(window.__lists.at(-1)).get('sin_ciclo')"),'1')
  await fill('input[aria-label="Buscar estudiante para iniciar trámite\"]','Ana')
  await until("document.querySelector('[data-cycle=none]').getAttribute('aria-label')==='Sin ciclo asignado: 0 estudiantes'")
  await evaluate("document.querySelector('[data-cycle=\"3\"]').click()")
  await until("document.querySelector('.intake-students-table')?.textContent.includes('CicloTres')")
  await fill('select[aria-label="Carrera del estudiante\"]','')
  await fill('select[aria-label="Carrera del estudiante\"]','1')
  await until("document.querySelector('.intake-students-table')===null")
  assert.equal(await evaluate("document.querySelector('[data-cycle=\"9\"]')"),null)
  await send('Emulation.setDeviceMetricsOverride',{width:390,height:900,deviceScaleFactor:1,mobile:true})
  assert.equal(await evaluate('document.documentElement.scrollWidth<=innerWidth'),true)
 })
})

test('CSV permite confirmar ciclos faltantes aunque todos los estudiantes ya existan',{timeout:30000},async()=>{
 await withBrowser(`
 window.__confirmed=false;
 const original=window.fetch.bind(window);window.fetch=async(url,options={})=>{const path=new URL(typeof url==='string'?url:url.url,location.origin).pathname.split('/api/v1')[1];if(!path)return original(url,options);
 if(path==='/me')return Response.json({user:{id:1,nombres_completos:'Administrador',roles:['administrador'],cuenta_activa:true}});
 if(path==='/admin/catalogs')return Response.json({data:{facultades:[{id:1,nombre:'Facultad',activa:true}],carreras:[{id:1,nombre:'Administración',activa:true,facultad_id:1,modalidades:[{id:1,nombre:'Presencial',activa:true}]}],modalidades:[]}});
 const batch={id:8,confirmado_at:null,filas:[{fila:2,estado:'existente',completar_ciclo:true,errores:[],datos:{nombres:'Ana',apellidos:'Prueba',cedula:'TEST1',email:'test@example.test',carrera:'Administración',ciclo_academico:2}}]};
 if(path==='/admin/student-imports/preview')return Response.json({data:batch},{status:201});
 if(path==='/admin/student-imports/8/confirm'){window.__confirmed=true;return Response.json({data:{...batch,confirmado_at:'2026-11-03T10:00:00Z',resultado:{creados:0,existentes:1,errores:0,ciclos_completados:1}}})}
 return Response.json({data:[],sin_leer:0});};
 `,'importar-estudiantes',async({until,evaluate,file,profile,send,fill})=>{
  await until("document.querySelector('input[type=file]')")
  await chooseDestination({until,evaluate,fill})
  const csv=join(profile,'ciclos.csv');await writeFile(csv,'tipo_identificacion,cedula,nombres,apellidos,email,numero_celular,carrera,ciclo_academico\npasaporte,TEST1,Ana,Prueba,test@example.test,,Administración,2\n')
  await file('input[type=file]',csv)
  await evaluate("document.querySelector('input[type=file]').form.requestSubmit()")
  await until("document.body.innerText.includes('Completar ciclo')")
  assert.equal(await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent==='Confirmar importación de 1 filas válidas').disabled"),false)
  assert.equal(await evaluate('window.__confirmed'),false)
  await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent==='Confirmar importación de 1 filas válidas').click()")
  await until("document.body.innerText.includes('Ciclos faltantes completados: 1')")
  assert.equal(await evaluate('window.__confirmed'),true)
 })
})


test('CSV permite revisar y confirmar solo cambios de paralelo',{timeout:30000},async()=>{
 await withBrowser(`
 window.__confirmed=false;
 const original=window.fetch.bind(window);window.fetch=async(url,options={})=>{const path=new URL(typeof url==='string'?url:url.url,location.origin).pathname.split('/api/v1')[1];if(!path)return original(url,options);
 if(path==='/me')return Response.json({user:{id:1,nombres_completos:'Administrador',roles:['administrador'],cuenta_activa:true}});
 if(path==='/admin/catalogs')return Response.json({data:{facultades:[{id:1,nombre:'Facultad',activa:true}],carreras:[{id:1,nombre:'Administración',activa:true,facultad_id:1,modalidades:[{id:1,nombre:'Presencial',activa:true}]}]}});
 const batch={id:8,confirmado_at:null,filas:[{fila:2,estado:'existente',actualizar_paralelo:true,paralelo_actual:'A',errores:[],datos:{nombres:'Ana',apellidos:'Prueba',cedula:'TEST1',email:'test@example.test',carrera:'Administración',paralelo:'B'}}]};
 if(path==='/admin/student-imports/preview')return Response.json({data:batch},{status:201});
 if(path==='/admin/student-imports/8/confirm'){window.__confirmed=true;return Response.json({data:{...batch,confirmado_at:'2026-11-03T10:00:00Z',resultado:{creados:0,existentes:1,errores:0,paralelos_actualizados:1}}})}
 return Response.json({data:[],sin_leer:0});};
 `,'importar-estudiantes',async({until,evaluate,file,profile,fill})=>{
  await until("document.querySelector('input[type=file]')")
  await chooseDestination({until,evaluate,fill})
  const csv=join(profile,'paralelos.csv');await writeFile(csv,'tipo_identificacion,cedula,nombres,apellidos,carrera,paralelo\npasaporte,TEST1,Ana,Prueba,Administración,B\n')
  await file('input[type=file]',csv)
  await evaluate("document.querySelector('input[type=file]').form.requestSubmit()")
  await until("document.querySelector('.import-preview')?.textContent.includes('A -> B')")
  assert.equal(await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent==='Confirmar importación de 1 filas válidas').disabled"),false)
  await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent==='Confirmar importación de 1 filas válidas').click()")
  await until("document.body.innerText.includes('Paralelos actualizados: 1')")
  assert.equal(await evaluate('window.__confirmed'),true)
 })
})

test('la carga masiva revisa y confirma cambios de estudiantes existentes',{timeout:30000},async()=>{
 await withBrowser(`
 window.__importMode=null;window.__confirmed=false;
 const original=window.fetch.bind(window);window.fetch=async(url,options={})=>{const path=new URL(typeof url==='string'?url:url.url,location.origin).pathname.split('/api/v1')[1];if(!path)return original(url,options);
 if(path==='/me')return Response.json({user:{id:4,nombres_completos:'Coordinador',roles:['coordinador'],cuenta_activa:true}});
 if(path==='/coordinator/catalogo'||path==='/coordinator/student-register/catalog')return Response.json({data:{carreras:[{id:1,nombre:'Administración',activa:true}],tramites:[]}});
 const batch={id:8,confirmado_at:null,filas:[{fila:2,estado:'existente',actualizar_paralelo:true,paralelo_actual:'A',cambios:{paralelo:{antes:'A',despues:'B'},apellidos:{antes:'Prueba',despues:'Corregido'}},errores:[],datos:{nombres:'Ana',apellidos:'Corregido',cedula:'TEST1',email:null,carrera:'Administración',paralelo:'B'}}]};
 if(path==='/coordinator/student-imports/preview'){window.__importMode=options.body.get('modo');return Response.json({data:batch},{status:201})}
 if(path==='/coordinator/student-imports/8/confirm'){window.__confirmed=true;return Response.json({data:{...batch,confirmado_at:'2026-11-03T10:00:00Z',resultado:{creados:0,existentes:1,errores:0,paralelos_actualizados:1}}})}
 return Response.json({data:[],sin_leer:0});};
 `,'estudiantes/importar',async({until,evaluate,file,profile,fill})=>{
  await until("document.querySelector('input[type=file]')")
  assert.equal(await evaluate("Array.from(document.querySelectorAll('button')).some(b=>b.textContent==='Actualizar solo paralelos')"),false)
  await chooseDestination({until,evaluate,fill})
  const csv=join(profile,'paralelos.csv');await writeFile(csv,'tipo_identificacion,cedula,nombres,apellidos,carrera,paralelo\npasaporte,TEST1,Ana,Corregido,Administración,B\n')
  await file('input[type=file]',csv)
  await evaluate("document.querySelector('input[type=file]').form.requestSubmit()")
  await until("document.querySelector('.import-preview')?.textContent.includes('A -> B')")
  assert.equal(await evaluate('window.__importMode'),null)
  assert.equal(await evaluate("document.querySelector('.import-preview').textContent.includes('Apellidos: Prueba -> Corregido')"),true)
  await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent==='Confirmar importación de 1 filas válidas').click()")
  await until("document.body.innerText.includes('Paralelos actualizados: 1')")
  assert.equal(await evaluate('window.__confirmed'),true)
 })
})

test('Carga flexible muestra instrucciones breves y exige aceptar advertencias antes de guardar',{timeout:30000},async()=>{
 await withBrowser(`
 window.__warningAccepted=null;
 const original=window.fetch.bind(window);window.fetch=async(url,options={})=>{const path=new URL(typeof url==='string'?url:url.url,location.origin).pathname.split('/api/v1')[1];if(!path)return original(url,options);
 if(path==='/me')return Response.json({user:{id:1,nombres_completos:'Administrador',roles:['administrador'],cuenta_activa:true}});
 if(path==='/admin/catalogs')return Response.json({data:{facultades:[{id:1,nombre:'Facultad',activa:true}],carreras:[{id:1,nombre:'Administración',activa:true,facultad_id:1,modalidades:[{id:1,nombre:'Presencial',activa:true}]}]}});
 const batch={id:9,confirmado_at:null,filas:[{fila:2,estado:'nuevo',errores:[],advertencias:['Correo no válido: se importará sin correo.'],datos:{nombres:'Ana',apellidos:'Prueba',cedula:'TEST1',email:null,carrera:'Administración',ciclo_academico:2}}]};
 if(path==='/admin/student-imports/preview')return Response.json({data:batch},{status:201});
 if(path==='/admin/student-imports/9/confirm'){window.__warningAccepted=JSON.parse(options.body).aceptar_advertencias;return Response.json({data:{...batch,confirmado_at:'2026-11-03T10:00:00Z',resultado:{creados:1,existentes:0,errores:0}}})}
 return Response.json({data:[],sin_leer:0});};
 `,'importar-estudiantes',async({until,evaluate,file,profile,send,fill})=>{
  await until("document.querySelector('input[type=file]')")
  assert.equal(await evaluate("document.querySelector('.csv-student-help').open"),false)
  assert.equal(await evaluate("document.querySelectorAll('.csv-student-steps li').length"),3)
  const screenshot=await send('Page.captureScreenshot',{format:'png'});await writeFile(join('../backend-homologacion-main/storage/framework/cache/carga-estudiantes-simplificada.png'),Buffer.from(screenshot.data,'base64'))
  await chooseDestination({until,evaluate,fill})
  const csv=join(profile,'pendientes.csv');await writeFile(csv,'tipo_identificacion,cedula,nombres,apellidos,email,numero_celular,carrera\npasaporte,TEST1,Ana,Prueba,incorrecto,,Administración\n')
  await file('input[type=file]',csv);await evaluate("document.querySelector('input[type=file]').form.requestSubmit()")
  await until("document.querySelector('input[name=aceptar_advertencias]')")
  assert.equal(await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent==='Confirmar importación de 1 filas válidas').disabled"),true)
  assert.equal(await evaluate("document.body.innerText.includes('Correo no válido')"),true)
  await evaluate("document.querySelector('input[name=aceptar_advertencias]').click()")
  await until("Array.from(document.querySelectorAll('button')).some(b=>b.textContent==='Confirmar importación de 1 filas válidas'&&!b.disabled)")
  await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent==='Confirmar importación de 1 filas válidas').click()")
  await until('window.__warningAccepted===true')
 })
})

test('Secretaría solicita el correo faltante al iniciar un trámite y lo envía junto a los datos',{timeout:30000},async()=>{
 await withBrowser(`
 window.__intake=null;const original=window.fetch.bind(window);window.fetch=async(url,options={})=>{const path=new URL(typeof url==='string'?url:url.url,location.origin).pathname.split('/api/v1')[1];if(!path)return original(url,options);
 if(path==='/me')return Response.json({user:{id:3,nombres_completos:'Secretaría',roles:['secretaria'],cuenta_activa:true}});
 if(path==='/secretary/catalog')return Response.json({data:{carreras:[{id:1,nombre:'Administración',activa:true,facultad_id:1,numero_ciclos:8,modalidades:[{id:1,nombre:'Presencial',activa:true}]}],coordinaciones:[{id:1,carrera_id:1,coordinador:'Coordinador'}],carreras_origen:[{id:1,nombre:'Administración'}],tramites:[{id:1,tipo_tramite:'homologacion',tipo_proceso:'carreras_facultad'}]}});
 if(path==='/secretary/students/cycle-summary')return Response.json({data:{total:1,sin_ciclo:0,ciclos:[{ciclo:2,total:1}]}});
 if(path==='/secretary/students')return Response.json({data:[{id:7,nombres:'Ana',apellidos:'Prueba',cedula:'TEST1',email:null,carrera_id:1,ciclo_academico:2}],current_page:1,last_page:1,total:1});
 if(path==='/secretary/solicitudes'&&options.method==='POST'){window.__intake=JSON.parse(options.body);return Response.json({data:{id:40}},{status:201})}
 return Response.json({data:[],sin_leer:0});};
 `,'estudiantes',async({until,evaluate,fill})=>{
  await until("document.querySelector('select[aria-label=\"Carrera del estudiante\"] option[value=\"1\"]')")
  await fill('select[aria-label="Carrera del estudiante"]','1')
  await until("document.querySelector('[data-cycle=none]')")
  await fill('select[aria-label="Ciclo del estudiante"]','2')
  await until("document.querySelector('.intake-students-table')")
  await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent.includes('Iniciar trámite')).click()")
  await until("document.querySelector('input[name=email]')")
  assert.equal(await evaluate("document.querySelector('input[name=email]').required"),true)
  await fill('input[name=email]','ana@example.test')
  await until("document.querySelector('select[name=carrera_origen_id]')")
  await fill('select[name=modalidad_id]','1');await fill('select[name=carrera_origen_id]','1')
  await evaluate("document.querySelector('.secretary-start-form').requestSubmit()")
  await until('window.__intake!==null')
  assert.equal(await evaluate('window.__intake.email'),'ana@example.test')
 })
})
