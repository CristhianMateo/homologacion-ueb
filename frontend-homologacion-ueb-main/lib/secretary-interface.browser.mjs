import { test } from 'node:test'
import assert from 'node:assert/strict'
import { writeFile } from 'node:fs/promises'
import { resolve } from 'node:path'
import { withBrowser } from './browser-harness.mjs'

const mock = `window.__requests=[];window.__newReport=false;
const original=window.fetch.bind(window);
window.fetch=async(url,options={})=>{
  const parsed=new URL(typeof url==='string'?url:url.url,location.origin),path=parsed.pathname.split('/api/v1')[1];
  if(!path)return original(url,options);
  window.__requests.push(path+parsed.search);
  if(path==='/me')return Response.json({user:{id:3,nombres_completos:'María Dolores López Vargas',roles:['secretaria'],cuenta_activa:true}});
  if(path==='/secretary/solicitudes')return Response.json({data:[{id:40,estudiante:{nombres_completos:'Ana Pérez',cedula:'ADMIN001'},carrera:{nombre:'Contabilidad'},ultimo_historial_estado:{estado_solicitud:{nombre:'en_recepcion'}}}],current_page:1,last_page:1,total:parsed.searchParams.get('estado')==='en_recepcion'?4:23});
  if(path==='/decanato/expedientes'){const available=parsed.searchParams.get('search')||window.__newReport;return Response.json({data:available?[{id:7,solicitud_id:40,estado:'informe_enviado',solicitud:{estudiante:{nombres_completos:'Ana Pérez',cedula:'ADMIN001'},carrera:{nombre:'Contabilidad'}}}]:[],current_page:1,last_page:1,total:available?1:0})};
  if(path==='/decanato/solicitudes/40')return Response.json({data:{id:7,solicitud_id:40,estado:'informe_enviado',consejo_resultado:null,solicitud:{estudiante:{nombres_completos:'Ana Pérez',cedula:'ADMIN001'},carrera:{nombre:'Contabilidad'}}},documentos:[{id:1,tipo:'informe',version:1,firmado:true,pdf_disponible:true}],eventos:[],decanos:[],firma_disponible:true});
  if(path==='/secretary/catalog')return Response.json({data:{facultades:[{id:1,nombre:'Administración'}],carreras:[{id:1,facultad_id:1,nombre:'Contabilidad',modalidades:[]}],coordinaciones:[],carreras_origen:[],tramites:[]}});
  return Response.json({data:[],sin_leer:0});
};`

const intakeMock = `window.__created=null;
const original=window.fetch.bind(window);
window.fetch=async(url,options={})=>{
  const path=new URL(typeof url==='string'?url:url.url,location.origin).pathname.split('/api/v1')[1];
  if(!path)return original(url,options);
  if(path==='/me')return Response.json({user:{id:3,nombres_completos:'Secretaría UEB',roles:['secretaria'],cuenta_activa:true}});
  if(path==='/secretary/catalog')return Response.json({data:{facultades:[{id:1,nombre:'Administración'}],carreras:[{id:1,facultad_id:1,nombre:'Contabilidad',modalidades:[{id:1,nombre:'Presencial',activa:true}]}],coordinaciones:[{id:1,carrera_id:1,coordinador:'Coordinador'}],carreras_origen:[{id:2,nombre:'Economía'}],tramites:[{id:1,tipo_tramite:'homologacion',tipo_proceso:'carreras_facultad'},{id:2,tipo_tramite:'homologacion',tipo_proceso:'otra_universidad'}]}});
  if(path==='/secretary/students')return Response.json({data:[{id:7,nombres:'Mateo',apellidos:'Pérez',cedula:'TEST007',email:'mateo@example.test',carrera_id:1,ciclo_academico:4}],current_page:1,last_page:1,total:1});
  if(path==='/secretary/solicitudes'&&options.method==='POST'){window.__created=JSON.parse(options.body);return Response.json({data:{id:40}},{status:201})}
  if(path==='/secretary/solicitudes/40')return Response.json({data:{id:40,secretaria_id:3,estudiante:{nombres_completos:'Mateo Pérez',cedula:'TEST007'},carrera:{nombre:'Contabilidad'},coordinador:{nombres_completos:'Coordinador'},estado_actual:{nombre:'en_recepcion'},documentos:[],resultado:null,resolucion:null,historial_estados:[]},movimientos:[]});
  return Response.json({data:[],sin_leer:0});
};`

for (const origin of ['interna', 'externa']) {
  test(`el tipo de homologación determina la procedencia ${origin} sin selector ni datos del otro origen`, { timeout: 60000 }, async () => {
    await withBrowser(intakeMock, 'estudiantes', async ({ until, evaluate, fill }) => {
      await until("document.querySelector('select[aria-label=\"Carrera del estudiante\"] option[value=\"1\"]')")
      await fill('select[aria-label="Carrera del estudiante"]', '1')
      await fill('select[aria-label="Ciclo del estudiante"]', '4')
      await until("Array.from(document.querySelectorAll('button')).some(b=>b.textContent.includes('Iniciar trámite'))")
      await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent.includes('Iniciar trámite')).click()")
      await until("document.querySelector('.secretary-start-form')")
      assert.equal(await evaluate("document.querySelector('#intake-student-heading').textContent"), 'Mateo Pérez')
      assert.deepEqual(await evaluate("Array.from(document.querySelectorAll('.intake-form-section h3')).map(heading=>heading.textContent)"), ['Datos del trámite', 'Estudios de origen'])
      assert.equal(await evaluate("document.querySelector('.intake-start-footer').textContent.includes('recepción de los documentos')"), true)
      assert.equal(await evaluate("document.body.textContent.includes('Procedencia de los estudios')"), false)
      assert.equal(await evaluate("document.querySelector('select[name=coordinador_carrera_id]')"), null)
      await fill('select[name=modalidad_id]', '1')
      await fill('select[name=tramite_proceso_id]', '2')
      await fill('input[name=universidad_origen]', '')
      assert.equal(await evaluate("document.querySelector('input[name=universidad_origen]').closest('label').querySelector('.field-error') !== null"), true)
      await fill('input[name=universidad_origen]', 'Universidad de Cuenca')
      assert.equal(await evaluate("document.querySelector('input[name=universidad_origen]').closest('label').querySelector('.field-error')"), null)
      await fill('input[name=carrera_origen]', 'Administración')
      await fill('select[name=tipo_institucion]', 'privada')
      assert.equal(await evaluate("document.querySelector('select[name=carrera_origen_id]')"), null)
      await fill('select[name=tramite_proceso_id]', '1')
      await fill('select[name=carrera_origen_id]', '2')
      assert.equal(await evaluate("document.querySelector('input[name=universidad_origen]')"), null)
      assert.equal(await evaluate("document.querySelector('select[name=tipo_institucion]')"), null)
      if (origin === 'externa') {
        await fill('select[name=tramite_proceso_id]', '2')
        assert.equal(await evaluate("document.querySelector('input[name=universidad_origen]').value"), '')
        assert.equal(await evaluate("document.querySelector('input[name=carrera_origen]').value"), '')
        assert.equal(await evaluate("document.querySelector('select[name=tipo_institucion]').value"), 'publica')
        assert.equal(await evaluate("document.querySelector('select[name=carrera_origen_id]')"), null)
        await fill('input[name=universidad_origen]', 'Universidad de Cuenca')
        await fill('input[name=carrera_origen]', 'Administración')
      }
      assert.equal(await evaluate("document.querySelector('.secretary-start-form').checkValidity()"), true)
      await evaluate("document.querySelector('.secretary-start-form').requestSubmit()")
      await until('window.__created!==null')
      assert.equal(await evaluate('window.__created.procedencia'), origin)
      assert.equal(await evaluate('window.__created.tramite_proceso_id'), origin === 'interna' ? 1 : 2)
      assert.equal(await evaluate('window.__created.periodo_cursado'), '4')
      assert.equal(await evaluate('window.__created.coordinador_carrera_id'), 1)
      if (origin === 'interna') {
        assert.equal(await evaluate('window.__created.carrera_origen_id'), 2)
        assert.equal(await evaluate("'universidad_origen' in window.__created || 'carrera_origen' in window.__created || 'tipo_institucion' in window.__created"), false)
      } else {
        assert.equal(await evaluate('window.__created.universidad_origen'), 'Universidad de Cuenca')
        assert.equal(await evaluate("'carrera_origen_id' in window.__created"), false)
      }
    })
  })
}

test('Secretaría muestra resumen real y navegación institucional con sus cuatro secciones', { timeout: 60000 }, async () => {
  await withBrowser(mock, '', async ({ until, evaluate, send }) => {
    await until("document.querySelectorAll('.secretary-metrics strong')[0]?.textContent==='23'")
    assert.deepEqual(await evaluate("Array.from(document.querySelectorAll('.sidebar nav a')).map(a=>a.textContent.trim())"), ['Inicio', 'Registrar homologación', 'Recepción y seguimiento', 'Informes y resoluciones'])
    assert.deepEqual(await evaluate("Array.from(document.querySelectorAll('.secretary-metrics strong')).map(a=>a.textContent)"), ['23', '4', '0'])
    assert.equal(await evaluate("document.body.textContent.includes('Ana Pérez')"), true)
    assert.equal(await evaluate("document.querySelectorAll('.secretary-workspace .page-head').length"), 0)
    assert.equal(await evaluate("document.querySelector('.admin-header-account').textContent.includes('Secretaría del Decanato')"), true)
    await evaluate("document.querySelector('.sidebar a[href=\"#/solicitudes\"]').click()")
    await until("document.querySelector('input[aria-label=\"Buscar expediente\"]')")
    assert.equal(await evaluate("document.querySelectorAll('.secretary-workspace .page-head').length"), 1)
    assert.equal(await evaluate("document.querySelector('.sidebar a[aria-current=page]').getAttribute('href')"), '#/solicitudes')
    await send('Emulation.setDeviceMetricsOverride', { width: 390, height: 900, deviceScaleFactor: 1, mobile: true })
    await until("document.querySelector('.sidebar').getBoundingClientRect().right<=0")
    assert.equal(await evaluate('document.documentElement.scrollWidth<=innerWidth'), true)
  })
})

test('la bandeja explica el estado vacío, busca informes y abre la recepción autorizada', { timeout: 60000 }, async () => {
  await withBrowser(mock, 'decanato', async ({ until, evaluate, fill, send }) => {
    await until("document.querySelector('.secretary-inbox-empty')")
    assert.equal(await evaluate("document.body.textContent.includes('Aún no tienes informes remitidos')"), true)
    assert.equal(await evaluate("document.querySelectorAll('.secretary-electronic-steps li').length"), 4)
    assert.equal(await evaluate("document.querySelectorAll('.secretary-workspace .page-head').length"), 1)
    const desktop = await send('Page.captureScreenshot', { format: 'png' })
    await writeFile(resolve('../backend-homologacion-main/storage/framework/cache/secretary-inbox-desktop.png'), Buffer.from(desktop.data, 'base64'))
    await fill('.secretary-inbox-search input', 'Ana')
    await evaluate("document.querySelector('.secretary-inbox-search').requestSubmit()")
    await until("document.querySelector('.secretary-electronic-table')")
    assert.equal(await evaluate("document.querySelector('.secretary-stage').textContent"), 'Informe por recibir')
    assert.equal(await evaluate("document.querySelector('.secretary-electronic-table').textContent.includes('Confirmar recepción del informe firmado')"), true)
    await send('Emulation.setDeviceMetricsOverride', { width: 390, height: 900, deviceScaleFactor: 1, mobile: true })
    await until("document.querySelector('.sidebar').getBoundingClientRect().right<=0")
    assert.equal(await evaluate('document.documentElement.scrollWidth<=innerWidth'), true)
    const mobile = await send('Page.captureScreenshot', { format: 'png' })
    await writeFile(resolve('../backend-homologacion-main/storage/framework/cache/secretary-inbox-mobile.png'), Buffer.from(mobile.data, 'base64'))
    await evaluate("document.querySelector('.secretary-electronic-table a').click()")
    await until("Array.from(document.querySelectorAll('button')).some(b=>b.textContent==='Confirmar recepción del informe')")
    assert.equal(await evaluate("document.querySelector('.page-head').textContent.includes('Informe por recibir')"), true)
    assert.equal(await evaluate("document.body.textContent.includes('Siguiente paso: revisa el informe y confirma su recepción.')"), true)
    assert.equal(await evaluate("document.querySelector('.sidebar a[aria-current=page]').getAttribute('href')"), '#/decanato')
    assert.equal(await evaluate("Array.from(document.querySelectorAll('button')).some(b=>b.textContent==='Firmar resolución')"), false)
    assert.equal(await evaluate('document.documentElement.scrollWidth<=innerWidth'), true)
    await evaluate("location.hash='/decanato'")
    await until("document.querySelector('.secretary-inbox-empty')")
    await evaluate("document.querySelector('.secretary-inbox-empty a').click()")
    await until("location.hash==='#/solicitudes'&&document.querySelector('input[aria-label=\"Buscar expediente\"]')")
  })
})

test('la bandeja consulta informes nuevos al volver a la ventana', { timeout: 60000 }, async () => {
  await withBrowser(mock, 'decanato', async ({ until, evaluate }) => {
    await until("document.querySelector('.secretary-inbox-empty')")
    await evaluate("window.__newReport=true;window.dispatchEvent(new Event('focus'))")
    await until("document.querySelector('.secretary-electronic-table')")
    assert.equal(await evaluate("document.querySelector('.secretary-stage').textContent"), 'Informe por recibir')
  })
})
