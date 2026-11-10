import { test } from 'node:test'
import assert from 'node:assert/strict'
import { withBrowser } from './browser-harness.mjs'

const account = { id: 4, nombres_completos: 'Coordinador de prueba', roles: ['coordinador'], cuenta_activa: true, carreras_coordinadas: [{ id: 1, nombre: 'Software' }] }

test('registra notas, retira completados de pendientes y permite consultar correcciones', { timeout: 60000 }, async () => {
  await withBrowser(`
    window.__writes=[];window.__completed=false;
    const student={id:5,nombres:'Ana',apellidos:'Perez',cedula:'GRADE001',paralelo:'A'};
    const original=window.fetch.bind(window);
    window.fetch=async(url,options={})=>{
      const parsed=new URL(typeof url==='string'?url:url.url,location.origin), path=parsed.pathname.split('/api/v1')[1]; if(!path)return original(url,options);
      if(path==='/me')return Response.json({user:${JSON.stringify(account)}});
      if(path==='/coordinator/student-register/cycle-summary')return Response.json({data:{total:1,ciclos:[{ciclo:1,total:1}]}});
      if(path==='/coordinator/student-register/catalog')return Response.json({data:{carreras:[{id:1,nombre:'Software',numero_ciclos:8}]}});
      if(path==='/coordinator/academic-grades/curricula')return Response.json({data:[{id:10,nombre:'Malla antigua',carrera:{id:1},tipo:'institucional',activa:true}],meta:{last_page:1}});
      if(path==='/coordinator/academic-grades/5'){
        if(options.method==='PUT'){window.__writes.push(JSON.parse(options.body));window.__completed=true;return Response.json({message:'Notas guardadas'});}
        return Response.json({data:{estudiante:student,asignaturas:[{id:11,nombre_asignatura:'Programación',codigo_asignatura:'PROG'},{id:12,nombre_asignatura:'Matemáticas',codigo_asignatura:'MAT'}],registro:window.__completed?{version:1,notas:{11:8.5,12:9},completado_at:'2026-11-09'}:null,historial:[]}});
      }
      if(path==='/coordinator/academic-grades'){
        const visible=parsed.searchParams.get('estado')==='completados'?window.__completed:!window.__completed;
        return Response.json({data:visible?[student]:[],current_page:1,last_page:1,total:visible?1:0});
      }
      return Response.json({data:[],sin_leer:0});
    };
  `, 'registro-notas', async ({ until, evaluate, fill, send }) => {
    await until("document.querySelector('button[data-cycle=\"1\"]')");
    assert.equal(await evaluate("!!document.querySelector('select[aria-label=\"Carrera para notas\"]')"), false);
    await evaluate("document.querySelector('button[data-cycle=\"1\"]').click()");
    await until("document.querySelector('select[aria-label=\"Malla antigua para notas\"] option[value=\"10\"]')");
    await fill('select[aria-label="Malla antigua para notas"]', '10');
    await until("document.querySelector('tbody')?.textContent.includes('Perez Ana')");
    await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent.includes('Registrar notas')).click()");
    await until("document.querySelector('input[aria-label=\"Nota de Programación\"]')");
    await fill('input[aria-label="Nota de Programación"]', '8.5');
    await fill('input[aria-label="Nota de Matemáticas"]', '9');
    await evaluate("document.querySelector('form').requestSubmit()");
    await until("window.__writes.length===1 && document.body.textContent.includes('No hay estudiantes pendientes')");
    assert.deepEqual(await evaluate('window.__writes[0].notas'), {11:8.5,12:9});
    await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent==='Registros completados').click()");
    await until("document.querySelector('tbody')?.textContent.includes('Perez Ana')");
    await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent.includes('Consultar o corregir')).click()");
    await until("document.querySelector('textarea[required]')");
    assert.equal(await evaluate("document.querySelector('input[aria-label=\"Nota de Programación\"]').value"), '8.5');
    await send('Emulation.setDeviceMetricsOverride', { width:390,height:844,deviceScaleFactor:1,mobile:true });
    assert.equal(await evaluate('document.documentElement.scrollWidth<=innerWidth'), true);
  });
});

test('reconocimiento recupera notas y confirma una equivalencia sin duplicar envíos', { timeout: 60000 }, async () => {
  await withBrowser(`
    window.__writes=0;window.__rows=[];
    const source={id:11,codigo_asignatura:'O1',nombre_asignatura:'Origen',numero_creditos:4,nivel_ciclo:1};
    const target={id:21,codigo_asignatura:'D1',nombre_asignatura:'Destino',numero_creditos:4,nivel_ciclo:1};
    const origin={id:10,nombre:'Antigua',tipo:'institucional',activa:true,asignaturas:[source]},destination={id:20,nombre:'Nueva',tipo:'institucional',activa:true,asignaturas:[target]};
    const original=window.fetch.bind(window);
    window.fetch=async(url,options={})=>{
      const parsed=new URL(typeof url==='string'?url:url.url,location.origin),path=parsed.pathname.split('/api/v1')[1];if(!path)return original(url,options);
      if(path==='/me')return Response.json({user:${JSON.stringify(account)}});
      if(path==='/coordinator/solicitudes/40')return Response.json({data:{id:40,circuito_electronico:true,ciclo_academico:1,estudiante:{id:5,nombres_completos:'Ana Perez'},carrera:{id:1,nombre:'Software'},procedencia_origen:'interna',carrera_origen:'Software',tramite:{id:1,tipo_tramite:{nombre:'reconocimiento'},tipo_proceso:{nombre:'malla_a_malla'}},estado_actual:{nombre:'en_proceso'},created_at:'2026-11-09T12:00:00Z'}});
      if(path==='/coordinator/solicitudes/40/origin-curricula')return Response.json({data:[origin]});
      if(path==='/coordinator/curricula')return Response.json({data:parsed.searchParams.get('tipo')==='origen'?[]:[destination],meta:{current_page:1,last_page:1,total:1}});
      if(path==='/coordinator/solicitudes/40/academic-grades')return Response.json({data:{11:8.5}});
      if(path==='/coordinator/solicitudes/40/comparisons'){
        if(options.method==='POST'){window.__writes++;window.__body=JSON.parse(options.body);window.__rows=[{id:1,asignaturas_origen:[{id:11,codigo:'O1',nombre:'Origen',creditos:4,nivel_ciclo:1,malla:{id:10,nombre:'Antigua'}}],asignatura_origen:{id:11,codigo:'O1',nombre:'Origen',creditos:4,malla:{id:10,nombre:'Antigua'}},asignatura_destino:{id:21,codigo:'D1',nombre:'Destino',creditos:4,malla:{id:20,nombre:'Nueva'}},porcentaje_coincidencia:90,calificaciones_origen:{11:8.5},calificacion_destino:8.5}]}
        return Response.json({data:window.__rows});
      }
      return Response.json({data:[],sin_leer:0});
    };
  `, 'solicitudes/40', async ({until,evaluate}) => {
    await until("document.querySelector('.manual-comparison-form')");
    assert.equal(await evaluate("!!document.querySelector('.percentage-field')"),false);
    await evaluate("document.querySelector('.curriculum-subject-list input[type=checkbox]').click()");
    await evaluate("document.querySelector('.curriculum-subject-list input[type=radio]').click()");
    await until("document.querySelector('input[aria-label=\"Nota de origen de Origen\"]')?.value==='8.5'");
    assert.equal(await evaluate("document.querySelector('input[aria-label=\"Nota de origen de Origen\"]').readOnly"), true);
    await until("Array.from(document.querySelectorAll('button')).some(b=>b.textContent==='Confirmar y guardar automáticamente')");
    await evaluate("(()=>{const b=Array.from(document.querySelectorAll('button')).find(b=>b.textContent==='Confirmar y guardar automáticamente');b.click();b.click()})()");
    await until("document.querySelector('.correspondence-table')?.textContent.includes('Destino')");
    assert.equal(await evaluate('window.__writes'),1);
    assert.deepEqual(await evaluate('window.__body.calificaciones_origen'),{11:8.5});
    assert.equal(await evaluate("Object.hasOwn(window.__body,'porcentaje_coincidencia')"),false);
    assert.equal(await evaluate("document.querySelector('.correspondence-table').textContent.includes('Similitud')"),false);
  });
});


test('abre estudiantes por ciclo antes de elegir entre varias mallas', { timeout:60000 }, async()=>{
 await withBrowser(`
 const original=window.fetch.bind(window);window.__queries=[];
 window.fetch=async(url,options={})=>{
  const parsed=new URL(typeof url==='string'?url:url.url,location.origin),path=parsed.pathname.split('/api/v1')[1];if(!path)return original(url,options);
  if(path==='/me')return Response.json({user:${JSON.stringify(account)}});
  if(path==='/coordinator/student-register/catalog')return Response.json({data:{carreras:[{id:1,nombre:'Software',numero_ciclos:8}]}});
  if(path==='/coordinator/student-register/cycle-summary')return Response.json({data:{total:2,ciclos:[{ciclo:1,total:1},{ciclo:2,total:1}]}});
  if(path==='/coordinator/academic-grades/curricula')return Response.json({data:[{id:10,nombre:'Malla 2020',carrera:{id:1}},{id:20,nombre:'Malla 2024',carrera:{id:1}}]});
  if(path==='/coordinator/student-register'){const cycle=parsed.searchParams.get('ciclo');window.__queries.push(cycle);return Response.json({data:[{id:Number(cycle),nombres:'Alumno',apellidos:'Ciclo '+cycle,cedula:'ID'+cycle}],current_page:1,last_page:1,total:1});}
  return Response.json({data:[],sin_leer:0});
 };
 `,'registro-notas',async({until,evaluate,send})=>{
  await until("document.querySelector('button[data-cycle=\"1\"]')");
  assert.equal(await evaluate("document.querySelectorAll('tbody tr').length"),0);
  await evaluate("document.querySelector('button[data-cycle=\"1\"]').click()");
  await until("document.querySelector('tbody')?.textContent.includes('Ciclo 1 Alumno')");
  assert.equal(await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent.includes('Registrar notas')).disabled"),true);
  await evaluate("document.querySelector('button[data-cycle=\"2\"]').click()");
  await until("document.querySelector('tbody')?.textContent.includes('Ciclo 2 Alumno')");
  assert.equal(await evaluate("document.querySelector('button[data-cycle=\"2\"]').getAttribute('aria-pressed')"),'true');
  assert.equal(await evaluate("window.__queries.includes('2')"),true);
  await send('Emulation.setDeviceMetricsOverride',{width:390,height:844,deviceScaleFactor:1,mobile:true});
  assert.equal(await evaluate('document.documentElement.scrollWidth<=innerWidth'),true);
 });
});
