import { test } from 'node:test'
import assert from 'node:assert/strict'
import { writeFile } from 'node:fs/promises'
import { join, resolve } from 'node:path'
import { withBrowser } from './browser-harness.mjs'

const catalog = {
  facultades: [{ id: 1, nombre: 'Administración', activa: true }, { id: 2, nombre: 'Ingeniería', activa: true }],
  carreras: [
    { id: 11, facultad_id: 1, nombre: 'Contabilidad', activa: true, modalidades: [{ id: 21, nombre: 'Presencial', activa: true }] },
    { id: 12, facultad_id: 2, nombre: 'Software', activa: true, modalidades: [{ id: 22, nombre: 'En línea', activa: true }] },
    { id: 13, facultad_id: 2, nombre: 'Industrial', activa: true, modalidades: [] },
  ],
}

const mock = `window.__requests=[];window.__created=null;window.__imported=false;
  const original=window.fetch.bind(window);
  window.fetch=async(url,options={})=>{
    const parsed=new URL(typeof url==='string'?url:url.url,location.origin),path=parsed.pathname.split('/api/v1')[1];
    if(!path)return original(url,options);
    window.__requests.push(path+parsed.search);
    if(path==='/me')return Response.json({user:{id:1,nombres_completos:'Administradora UEB',roles:['administrador'],cuenta_activa:true}});
    if(path==='/admin/catalogs')return Response.json({data:${JSON.stringify(catalog)}});
    if(path==='/admin/curricula'&&options.method==='POST'){
      window.__created=JSON.parse(options.body);return Response.json({data:{id:30}},{status:201});
    }
    if(path==='/admin/curricula')return Response.json({data:[{id:30,nombre:'Malla 2026 Software',tipo:'institucional',activa:true,carrera:{id:12,nombre:'Software',facultad:{id:2,nombre:'Ingeniería'}},modalidad:{id:22,nombre:'En línea'}}],meta:{current_page:1,last_page:1,total:1}});
    if(path==='/admin/curricula/30')return Response.json({data:{id:30,nombre:'Malla 2026 Software',tipo:'institucional',activa:true,carrera:{id:12,nombre:'Software',numero_ciclos:8,facultad:{id:2,nombre:'Ingeniería'}},modalidad:{id:22,nombre:'En línea'},asignaturas:window.__imported?[{id:1,codigo_asignatura:'ADM-1',nombre_asignatura:'Matemática',numero_creditos:4,nivel_ciclo:1}]:[]}});
    if(path==='/admin/curricula/subjects-template')return new Response('codigo_asignatura;nombre_asignatura;numero_creditos;nivel_ciclo',{headers:{'Content-Type':'text/csv'}});
    if(path==='/admin/curricula/30/subjects/import'){
      const confirmed=options.body.get('confirmar')==='1';window.__imported=confirmed;
      return Response.json({data:{filas:[{fila:2,codigo:'ADM-1',nombre:'Matemática',estado:'nuevo',detalle:'Datos válidos'}],nuevos:1,existentes:0,errores:0,confirmado:confirmed},message:confirmed?'Importación completada':'Archivo validado'});
    }
    return Response.json({data:[],sin_leer:0});
  };`

test('admin filtra facultad, carrera y modalidad, crea una malla y confirma su carga CSV', { timeout: 60000 }, async () => {
  await withBrowser(mock, 'mallas', async ({ until, evaluate, fill, file, profile, send }) => {
    await until("document.querySelector('.admin-curriculum-filters')")
    assert.equal(await evaluate("document.querySelector('.admin-curriculum-filters select[name=carrera_id]').disabled"), true)
    assert.equal(await evaluate("document.querySelector('.admin-curriculum-filters select[name=modalidad_id]').disabled"), true)
    await fill('.admin-curriculum-filters select[name=facultad_id]', '1')
    assert.deepEqual(await evaluate("Array.from(document.querySelector('.admin-curriculum-filters select[name=carrera_id]').options).map(o=>o.value)"), ['', '11'])
    await fill('.admin-curriculum-filters select[name=carrera_id]', '11')
    await fill('.admin-curriculum-filters select[name=modalidad_id]', '21')
    await until("window.__requests.some(p=>p.includes('carrera=11')&&p.includes('modalidad_id=21')&&p.includes('facultad_id=1'))")
    await fill('.admin-curriculum-filters select[name=facultad_id]', '2')
    assert.equal(await evaluate("document.querySelector('.admin-curriculum-filters select[name=carrera_id]').value"), '')
    assert.equal(await evaluate("document.querySelector('.admin-curriculum-filters select[name=modalidad_id]').value"), '')
    await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent.includes('Nueva malla')).click()")
    await until("document.querySelector('.admin-curriculum-form')")
    assert.equal(await evaluate("(()=>{const academic=document.querySelector('.admin-curriculum-form .curriculum-academic-fields').getBoundingClientRect();const plan=document.querySelector('.curriculum-plan-section').getBoundingClientRect();return plan.top>academic.bottom})()"), true)
    const desktop = await send('Page.captureScreenshot', { format: 'png' })
    await writeFile(resolve('../backend-homologacion-main/storage/framework/cache/admin-curricula-desktop.png'), Buffer.from(desktop.data, 'base64'))
    await send('Emulation.setDeviceMetricsOverride', { width: 390, height: 900, deviceScaleFactor: 1, mobile: true })
    await until("document.querySelector('.sidebar').getBoundingClientRect().right<=0")
    assert.equal(await evaluate('document.documentElement.scrollWidth<=innerWidth'), true)
    assert.equal(await evaluate("(()=>{const fields=document.querySelectorAll('.admin-curriculum-form .curriculum-academic-fields>.field');return fields[1].getBoundingClientRect().top>=fields[0].getBoundingClientRect().bottom})()"), true)
    const mobile = await send('Page.captureScreenshot', { format: 'png' })
    await writeFile(resolve('../backend-homologacion-main/storage/framework/cache/admin-curricula-mobile.png'), Buffer.from(mobile.data, 'base64'))
    await send('Emulation.setDeviceMetricsOverride', { width: 1440, height: 1000, deviceScaleFactor: 1, mobile: false })
    await fill('.admin-curriculum-form select[name=facultad_id]', '2')
    await fill('.admin-curriculum-form select[name=carrera_id]', '13')
    assert.equal(await evaluate("document.querySelector('.admin-curriculum-form button[type=submit],.admin-curriculum-form button:not([type])').disabled"), true)
    assert.equal(await evaluate("document.querySelector('.admin-curriculum-form').textContent.includes('no tiene modalidades disponibles')"), true)
    await fill('.admin-curriculum-form select[name=carrera_id]', '12')
    assert.deepEqual(await evaluate("Array.from(document.querySelector('.admin-curriculum-form select[name=modalidad_id]').options).map(o=>o.textContent)"), ['Selecciona una modalidad', 'En línea'])
    await fill('.admin-curriculum-form select[name=modalidad_id]', '22')
    await fill('.admin-curriculum-form input[name=nombre]', 'Malla 2026 Software')
    await evaluate("document.querySelector('.admin-curriculum-form').requestSubmit()")
    await until("document.querySelector('.subject-entry-form')")
    assert.deepEqual(await evaluate('window.__created'), { nombre: 'Malla 2026 Software', tipo: 'institucional', activa: true, facultad_id: 2, carrera_id: 12, modalidad_id: 22 })
    assert.equal(await evaluate("document.body.textContent.includes('En línea')"), true)
    assert.equal(await evaluate("document.querySelectorAll('.subject-entry-form select option').length"), 8)
    await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent==='Descargar plantilla CSV').click()")
    await until("window.__requests.includes('/admin/curricula/subjects-template')")
    const csv = join(profile, 'asignaturas.csv')
    await writeFile(csv, 'codigo_asignatura;nombre_asignatura;numero_creditos;nivel_ciclo\nADM-1;Matemática;4;1\n')
    await file('.curriculum-csv-entry input[type=file]', csv)
    await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent==='1. Validar archivo').click()")
    await until("document.querySelector('.subject-import-preview')")
    assert.equal(await evaluate('window.__imported'), false)
    await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent.includes('2. Confirmar importación')).click()")
    await until("window.__imported&&document.querySelector('.curriculum-subject-list').textContent.includes('Matemática')")
    assert.equal(await evaluate("window.__requests.some(p=>p.startsWith('/coordinator'))"), false)
    await evaluate("location.hash='/mallas'")
    await until("document.querySelector('.admin-curriculum-filters')")
    for (const width of [768, 390]) {
      await send('Emulation.setDeviceMetricsOverride', { width, height: 900, deviceScaleFactor: 1, mobile: true })
      assert.equal(await evaluate('document.documentElement.scrollWidth<=innerWidth'), true)
    }
  })
})
