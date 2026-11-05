import { test } from 'node:test'
import assert from 'node:assert/strict'
import { withBrowser } from './browser-harness.mjs'
import { writeFile } from 'node:fs/promises'
import { resolve } from 'node:path'

function fixture(single=false, role='coordinador') {return `
 window.__queries=[];
 const careers=${single?"[{id:1,nombre:'Administración de Empresas'}]":"[{id:1,nombre:'Administración de Empresas'},{id:2,nombre:'Contabilidad y Auditoría'}]"};
 const original=window.fetch.bind(window);window.fetch=async(url,options={})=>{
 const parsed=new URL(typeof url==='string'?url:url.url,location.origin),path=parsed.pathname.split('/api/v1')[1];if(!path)return original(url,options);window.__queries.push(path+parsed.search);
 if(path==='/me')return Response.json({user:{id:4,nombres_completos:'Javier Solís',roles:['${role}'],cuenta_activa:true,carreras_coordinadas:careers}});
 if(path==='/coordinator/student-register/catalog'||path==='/coordinator/catalogo')return Response.json({data:{carreras:careers.map(c=>({...c,activa:true,numero_ciclos:8})),tramites:[],estados_solicitud:[]}});
 if(path==='/coordinator/student-register/cycle-summary')return Response.json({data:{total:0,con_ciclo:0,sin_ciclo:0,ciclos:[]}});
 if(path==='/coordinator/student-register')return Response.json({data:[],current_page:1,last_page:1,total:0});
 return Response.json({data:[],meta:{current_page:1,last_page:1,total:0},sin_leer:0});};`}

test('Coordinador con una carrera: nombre visible y consultas limitadas a su carrera',{timeout:30000},async()=>{
 await withBrowser(fixture(true),'estudiantes',async({until,evaluate})=>{
  await until("document.querySelector('.coordinator-career-context')?.textContent.includes('Administración de Empresas')")
  assert.equal(await evaluate("document.querySelector('select[aria-label=\"Carrera de trabajo del Coordinador\"]')"),null)
  await until("window.__queries.some(q=>q.includes('/coordinator/student-register?')&&new URLSearchParams(q.split('?')[1]).get('carrera_id')==='1')")
  assert.equal(await evaluate("document.querySelector('.coordinator-profile-career').textContent"),'Administración de Empresas')
 })
})

test('Carrera de trabajo sincroniza padrón y trámites, se conserva al navegar y descarta asignaciones ajenas',{timeout:45000},async()=>{
 await withBrowser(fixture(),'estudiantes',async({until,evaluate,fill,send})=>{
  await until("document.querySelector('select[aria-label=\"Carrera de trabajo del Coordinador\"]')")
  await fill('select[aria-label="Carrera de trabajo del Coordinador"]','2')
  await until("window.__queries.some(q=>q.includes('/coordinator/student-register?')&&new URLSearchParams(q.split('?')[1]).get('carrera_id')==='2')")
  await until("document.querySelector('select[aria-label=\"Filtrar padrón por carrera\"]').value==='2'")
  await evaluate("location.hash='/homologacion'")
  await until("window.__queries.some(q=>q.includes('/coordinator/solicitudes?')&&new URLSearchParams(q.split('?')[1]).get('carrera')==='2')")
  await evaluate("location.hash='/reconocimiento'")
  await until("window.__queries.some(q=>q.includes('/coordinator/student-register/cycle-summary?')&&new URLSearchParams(q.split('?')[1]).get('carrera_id')==='2')")
  await send('Page.reload')
  await until("document.querySelector('select[aria-label=\"Carrera de trabajo del Coordinador\"]')?.value==='2'")
  await send('Emulation.setDeviceMetricsOverride',{width:390,height:900,deviceScaleFactor:1,mobile:true})
  assert.equal(await evaluate('document.documentElement.scrollWidth<=innerWidth'),true)
  await until("document.querySelector('.sidebar').getBoundingClientRect().right<=0 && document.querySelector('.recognition-register')")
  const screenshot=await send('Page.captureScreenshot',{format:'png'});await writeFile(resolve('../backend-homologacion-main/storage/framework/cache/coordinador-carrera-mobile.png'),Buffer.from(screenshot.data,'base64'))
  await evaluate("sessionStorage.setItem('ueb:coordinator-career:4','999')")
  await send('Page.reload')
  await until("document.querySelector('select[aria-label=\"Carrera de trabajo del Coordinador\"]')?.value===''")
 })
})

test('La selección de carrera del Coordinador no aparece en Secretaría',{timeout:30000},async()=>{
 await withBrowser(fixture(false,'secretaria'),'notificaciones',async({until,evaluate})=>{
  await until("document.querySelector('.dashboard-shell')")
  assert.equal(await evaluate("document.querySelector('.coordinator-career-context')"),null)
 })
})

test('el padrón muestra el paralelo y permite actualizarlo',{timeout:30000},async()=>{
 const mock = fixture(true).replace("if(path==='/coordinator/student-register')return Response.json({data:[],current_page:1,last_page:1,total:0});", `
 if(path==='/coordinator/student-register')return Response.json({data:[{id:7,nombres:window.savedChanges?.nombres??'Ana',apellidos:window.savedChanges?.apellidos??'Pérez',cedula:'ABC123',email:window.savedChanges?.email??'ana@example.test',numero_celular:null,ciclo_academico:2,paralelo:window.savedChanges?.paralelo??'B',carrera:{nombre:'Administración de Empresas',numero_ciclos:8}}],current_page:1,last_page:1,total:1});
 if(path==='/coordinator/student-register/7'&&options.method==='PATCH'){window.savedChanges=JSON.parse(options.body);return Response.json({data:window.savedChanges});}`)
 await withBrowser(mock,'estudiantes',async({until,evaluate,fill})=>{
  await until("document.querySelector('.data-table tbody tr')")
  assert.match(await evaluate("document.querySelector('.data-table thead').textContent"),/Paralelo/)
  assert.equal(await evaluate("document.querySelector('.data-table tbody tr').children[5].innerText"),'B')
  await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent==='Editar datos').click()")
  await fill('input[name=nombres]','Ana María')
  await fill('input[name=apellidos]','Pérez Ríos')
  await fill('input[name=email]','corregido@example.test')
  await fill('input[name=paralelo]','C')
  await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent==='Revisar cambios').click()")
  await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent==='Confirmar actualización').click()")
  await until("window.savedChanges?.paralelo==='C'")
  assert.deepEqual(await evaluate("[window.savedChanges.nombres,window.savedChanges.apellidos,window.savedChanges.email]"),['Ana María','Pérez Ríos','corregido@example.test'])
  await until("document.querySelector('.data-table tbody tr')?.children[5].innerText==='C'")
  await until("document.querySelector('.data-table tbody tr')?.textContent.includes('Ana María Pérez Ríos')")
 })
})
