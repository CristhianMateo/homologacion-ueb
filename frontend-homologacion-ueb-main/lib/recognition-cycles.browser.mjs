import { test } from 'node:test'
import assert from 'node:assert/strict'
import { writeFile } from 'node:fs/promises'
import { resolve } from 'node:path'
import { withBrowser } from './browser-harness.mjs'

const fixture = `
  window.__writes=0;window.__requests=[];window.__delayCycle2=false;
  window.__students=[
    {id:5,nombres:'Ana',apellidos:'Pérez',cedula:'STUDENT001',email:'ana@example.test',ciclo_academico:3,carrera_id:5,carrera:{id:5,nombre:'Contabilidad y Auditoría',numero_ciclos:8},reconocimiento_activo_id:40},
    {id:6,nombres:'Bruno',apellidos:'Ríos',cedula:'STUDENT002',email:'bruno@example.test',ciclo_academico:null,carrera_id:5,carrera:{id:5,nombre:'Contabilidad y Auditoría',numero_ciclos:8},reconocimiento_activo_id:null}
  ];
  const original=window.fetch.bind(window);
  window.fetch=async(url,options={})=>{
    const parsed=new URL(typeof url==='string'?url:url.url,location.origin);const path=parsed.pathname.split('/api/v1')[1];if(!path)return original(url,options);
    if(path==='/me')return Response.json({user:{id:4,nombres_completos:'Coordinador de prueba',roles:['coordinador'],cuenta_activa:true,carreras_coordinadas:[{id:5,nombre:'Contabilidad y Auditoría'}]}});
    if(path==='/coordinator/student-register/catalog')return Response.json({data:{carreras:[{id:5,nombre:'Contabilidad y Auditoría',numero_ciclos:8,modalidades:[{id:2,nombre:'Presencial',activa:true}]}],coordinaciones:[{id:7,carrera_id:5,coordinador:'Coordinador de prueba'}],carreras_origen:[{id:5,nombre:'Contabilidad y Auditoría'}],tramites:[{id:1,tipo_tramite:'reconocimiento',tipo_proceso:'malla_a_malla'}]}});
    if(path==='/coordinator/student-register/cycle-summary'){
      const items=window.__students.filter(s=>(s.nombres+' '+s.apellidos+' '+s.cedula+' '+s.email).toLowerCase().includes((parsed.searchParams.get('search')||'').toLowerCase()));
      return Response.json({data:{total:items.length,con_ciclo:items.filter(s=>s.ciclo_academico).length,sin_ciclo:items.filter(s=>!s.ciclo_academico).length,ciclos:Array.from({length:8},(_,i)=>({ciclo:i+1,total:items.filter(s=>s.ciclo_academico===i+1).length}))}});
    }
    if(path==='/coordinator/student-register/cycles' && options.method==='PATCH'){
      window.__body=JSON.parse(options.body);window.__writes++;
      window.__students=window.__students.map(s=>window.__body.registros.some(r=>r.id===s.id)?{...s,ciclo_academico:window.__body.ciclo_academico}:s);
      return Response.json({data:{actualizados:window.__body.registros.length},message:'Ciclo actualizado correctamente.'});
    }
    if(path==='/coordinator/student-register'){
      window.__requests.push(parsed.search);
      if(window.__delayCycle2&&parsed.searchParams.get('ciclo')==='2')return new Promise(resolve=>{window.__resolveCycle2=()=>resolve(Response.json({data:[{...window.__students[1],nombres:'Respuesta anterior',ciclo_academico:2}],current_page:1,last_page:1,total:1}))});
      let rows=window.__students;
      if(parsed.searchParams.has('registro'))rows=rows.filter(s=>s.id===Number(parsed.searchParams.get('registro')));
      if(parsed.searchParams.has('ciclo'))rows=rows.filter(s=>s.ciclo_academico===Number(parsed.searchParams.get('ciclo')));
      if(parsed.searchParams.get('sin_ciclo')==='1')rows=rows.filter(s=>s.ciclo_academico===null);
      const search=(parsed.searchParams.get('search')||'').toLowerCase();rows=rows.filter(s=>(s.nombres+' '+s.apellidos+' '+s.cedula+' '+s.email).toLowerCase().includes(search));
      return Response.json({data:rows,current_page:1,last_page:1,total:rows.length});
    }
    return Response.json({data:[],sin_leer:0,meta:{current_page:1,last_page:1,total:0}});
  };
`

test('organiza estudiantes sin ciclo, confirma la asignación y abre el reconocimiento correcto', { timeout: 60000 }, async () => {
  await withBrowser(fixture, 'reconocimiento', async ({ until, evaluate, fill, send }) => {
    await until("document.querySelectorAll('.recognition-register-table tbody tr').length===2")
    assert.deepEqual(await evaluate("Array.from(document.querySelectorAll('.recognition-register-table thead th')).slice(1).map(th=>th.textContent.trim())"), ['Nombre del estudiante', 'Identificación', 'Ciclo', 'Acción'])
    assert.equal(await evaluate("document.querySelector('.recognition-register-table tbody tr td:nth-child(3)').textContent.includes('STUDENT001')"), true)
    assert.equal(await evaluate("document.querySelector('select[aria-label=\"Facultad del padrón\"]')"), null)
    assert.equal(await evaluate("document.querySelector('select[aria-label=\"Carrera del padrón\"]')"), null)
    assert.equal(await evaluate("window.__requests.some(query => new URLSearchParams(query).has('facultad_id'))"), false)
    assert.equal(await evaluate("window.__requests.some(query => new URLSearchParams(query).get('carrera_id') === '5')"), true)
    assert.equal(await evaluate("document.querySelector('button[data-cycle=\"9\"]')"), null)
    await evaluate("document.querySelector('button[data-cycle=\"none\"]').click()")
    await until("document.querySelectorAll('.recognition-register-table tbody tr').length===1 && document.querySelector('.recognition-register-table').textContent.includes('Bruno')")
    await evaluate("document.querySelector('input[aria-label=\"Seleccionar a Bruno Ríos\"]').click()")
    await fill('select[aria-label="Ciclo a asignar"]', '3')
    await evaluate("document.querySelector('.recognition-cycle-assignment').requestSubmit()")
    await until("document.querySelector('.recognition-assignment-review')?.textContent.includes('Ciclo 3')")
    assert.equal(await evaluate('window.__writes'), 0)
    await evaluate("document.querySelector('.recognition-cycle-assignment').requestSubmit()")
    await until("window.__writes===1 && document.body.textContent.includes('Todos los estudiantes tienen un ciclo confirmado')")
    assert.deepEqual(await evaluate('window.__body'), { registros: [{ id: 6, ciclo_actual: null }], ciclo_academico: 3, confirmar: true })
    await evaluate("document.querySelector('button[data-cycle=\"3\"]').click()")
    await until("document.querySelectorAll('.recognition-register-table tbody tr').length===2")
    assert.equal(await evaluate("Array.from(document.querySelectorAll('.recognition-register-table a')).find(a=>a.textContent.includes('Continuar reconocimiento')).getAttribute('href')"), '#/solicitudes/40')
    const desktop = await send('Page.captureScreenshot', { format: 'png' })
    await writeFile(resolve('../backend-homologacion-main/storage/framework/cache/recognition-cycles-desktop.png'), Buffer.from(desktop.data, 'base64'))
    await send('Emulation.setDeviceMetricsOverride', { width: 390, height: 844, deviceScaleFactor: 1, mobile: true })
    await evaluate('new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve)))')
    await evaluate('Promise.all(document.getAnimations().filter(animation=>animation.effect?.getComputedTiming().iterations!==Infinity).map(animation=>animation.finished.catch(()=>{})))')
    assert.equal(await evaluate('document.documentElement.scrollWidth <= window.innerWidth + 1'), true)
    assert.equal(await evaluate("document.querySelector('.dashboard-header').getBoundingClientRect().height <= 180"), true)
    const mobile = await send('Page.captureScreenshot', { format: 'png' })
    await writeFile(resolve('../backend-homologacion-main/storage/framework/cache/recognition-cycles-mobile.png'), Buffer.from(mobile.data, 'base64'))
    await evaluate("Array.from(document.querySelectorAll('.recognition-register-table a')).find(a=>a.textContent.includes('Iniciar reconocimiento')).click()")
    await until("document.querySelector('form.secretary-start-form') && document.body.textContent.includes('Bruno Ríos')")
    assert.deepEqual(await evaluate("Array.from(document.querySelectorAll('.intake-form-section h3')).map(heading=>heading.textContent)"), ['Datos del trámite', 'Estudios de origen'])
    assert.equal(await evaluate("document.querySelector('.intake-start-footer').textContent.includes('comparación de materias')"), true)
    assert.equal(await evaluate('document.documentElement.scrollWidth <= window.innerWidth + 1'), true)
    assert.equal(await evaluate("new URLSearchParams(location.hash.split('?')[1]).get('registro')"), '6')
    assert.equal(await evaluate("document.querySelector('select[name=periodo_cursado]')"), null)
    assert.equal(await evaluate("document.querySelector('select[name=coordinador_carrera_id]')"), null)
    assert.equal(await evaluate("document.querySelector('.intake-student-summary').textContent.includes('Ciclo 3')"), true)
    await evaluate("Array.from(document.querySelectorAll('button')).find(button=>button.textContent.trim()==='Volver a estudiantes').click()")
    await until("document.querySelector('button[data-cycle=\"3\"]')?.getAttribute('aria-pressed')==='true' && document.querySelectorAll('.recognition-register-table tbody tr').length===2")
  })
})

test('al cambiar de ciclo oculta los estudiantes anteriores y descarta respuestas atrasadas', { timeout: 60000 }, async () => {
  await withBrowser(fixture, 'reconocimiento', async ({ until, evaluate }) => {
    await until("document.querySelectorAll('.recognition-register-table tbody tr').length===2")
    await evaluate("window.__delayCycle2=true;document.querySelector('button[data-cycle=\"2\"]').click()")
    await until("typeof window.__resolveCycle2==='function'")
    assert.equal(await evaluate("document.querySelectorAll('.recognition-register-table tbody tr').length"), 0)
    await evaluate("document.querySelector('button[data-cycle=\"3\"]').click()")
    await until("document.querySelectorAll('.recognition-register-table tbody tr').length===1 && document.querySelector('.recognition-register-table').textContent.includes('Ana')")
    await evaluate('window.__resolveCycle2();new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve)))')
    assert.equal(await evaluate("document.querySelector('.recognition-register-table').textContent.includes('Respuesta anterior')"), false)
    assert.equal(await evaluate("document.querySelector('button[data-cycle=\"3\"]').getAttribute('aria-pressed')"), 'true')
  })
})

test('solicita asignar un ciclo antes de iniciar reconocimiento', { timeout: 60000 }, async () => {
  await withBrowser(fixture, 'iniciar-reconocimiento?registro=6', async ({ until, evaluate }) => {
    await until("document.querySelector('.intake-start-form') && document.querySelector('.intake-student-summary').textContent.includes('Bruno')")
    assert.equal(await evaluate("document.querySelector('[role=alert]').textContent.includes('Asígnale un ciclo')"), true)
    assert.equal(await evaluate("document.querySelector('.intake-start-footer button').disabled"), true)
    assert.equal(await evaluate("document.querySelector('[role=alert] a').getAttribute('href')"), '#/reconocimiento')
  })
})

test('la fila se abre con teclado y la casilla sigue seleccionando sin navegar', { timeout: 60000 }, async () => {
  await withBrowser(fixture, 'reconocimiento', async ({ until, evaluate }) => {
    await until("document.querySelectorAll('.recognition-register-table tbody tr').length===2")
    await evaluate("document.querySelector('input[aria-label=\"Seleccionar a Bruno Ríos\"]').click()")
    assert.equal(await evaluate("location.hash"), '#/reconocimiento')
    assert.equal(await evaluate("document.querySelector('input[aria-label=\"Seleccionar a Bruno Ríos\"]').checked"), true)
    await evaluate("(()=>{const row=document.querySelectorAll('.recognition-register-table tbody tr')[1];row.focus();row.dispatchEvent(new KeyboardEvent('keydown',{key:'Enter',bubbles:true}))})()")
    await until("new URLSearchParams(location.hash.split('?')[1]).get('registro')==='6'")
  })
})
