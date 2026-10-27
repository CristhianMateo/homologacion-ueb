import { test } from 'node:test'
import assert from 'node:assert/strict'
import { writeFile } from 'node:fs/promises'
import { resolve } from 'node:path'
import { withBrowser } from './browser-harness.mjs'

const batch = { id: 17, confirmado_at: '2026-10-27T12:00:00Z', resultado: { creados: 250, existentes: 2, errores: 3 } }
const dashboard = {
  usuarios: { total: 18, activos: 16, inactivos: 2, por_rol: [] },
  estudiantes: { total: 1250 }, carreras: { activas: 12 },
  importaciones: { total: 8, recientes: [batch] },
  usuarios_recientes: [{ id: 9, nombres_completos: 'Ana Torres', email: 'ana@example.test', roles: ['decano'], created_at: '2026-10-27T12:00:00Z' }],
}

function mock(data) {
  return `window.__requests=[];
    const original=window.fetch.bind(window);
    window.fetch=async(url,options={})=>{
      const parsed=new URL(typeof url==='string'?url:url.url,location.origin);
      const path=parsed.pathname.split('/api/v1')[1];
      if(!path)return original(url,options);
      window.__requests.push(path+parsed.search);
      if(path==='/me')return Response.json({user:{id:1,nombres_completos:'Administrador UEB',roles:['administrador'],cuenta_activa:true}});
      if(path==='/admin/dashboard')return Response.json({data:${JSON.stringify(data)}});
      if(path==='/admin/student-register/template')return new Response('tipo_identificacion,cedula,nombres,apellidos,email,numero_celular,carrera,ciclo_academico',{headers:{'Content-Type':'text/csv'}});
      if(path==='/admin/student-register')return Response.json({data:[{id:1,nombres:'Ana',apellidos:'Pérez Ríos',cedula:'ADMIN001',email:'ana@example.test',ciclo_academico:3,carrera:{nombre:'Contabilidad',numero_ciclos:8}}],current_page:1,last_page:1,total:1});
      if(path==='/admin/student-imports')return Response.json({data:[${JSON.stringify(batch)}],current_page:1,last_page:1,total:1});
      if(path==='/roles')return Response.json({data:[{id:5,nombre:'decano'}]});
      if(path==='/admin/users')return Response.json({data:[],meta:{current_page:1,last_page:1,total:0}});
      if(path==='/admin/catalogs')return Response.json({data:{facultades:[],carreras:[]}});
      return Response.json({data:[],sin_leer:0});
    };`
}

test('admin muestra el resumen en Inicio y las operaciones dentro de su sección', { timeout: 60000 }, async () => {
  await withBrowser(mock(dashboard), '', async ({ until, evaluate, fill, send }) => {
    await until("document.querySelectorAll('.admin-stat strong')[0]?.textContent==='18'")
    assert.deepEqual(await evaluate("Array.from(document.querySelectorAll('.sidebar nav a')).map(a=>a.textContent.trim())"), ['Inicio', 'Gestión de usuarios', 'Gestión de estudiantes', 'Información académica', 'Mallas curriculares'])
    assert.deepEqual(await evaluate("Array.from(document.querySelectorAll('.admin-stat strong')).map(a=>a.textContent.replace(/\\D/g,''))"), ['18', '1250', '12', '8'])
    assert.equal(await evaluate("document.querySelector('.admin-users-table').textContent.includes('Decano')"), true)
    assert.equal(await evaluate("document.querySelector('.admin-import-table').textContent.includes('Con errores')"), true)
    assert.equal(await evaluate("window.__requests.some(p=>p.includes('solicitudes'))"), false)
    const screenshot = await send('Page.captureScreenshot', { format: 'png' })
    await writeFile(resolve('../backend-homologacion-main/storage/framework/cache/admin-dashboard-desktop.png'), Buffer.from(screenshot.data, 'base64'))
    assert.equal(await evaluate("document.body.textContent.includes('Acciones rápidas')"), false)
    assert.equal(await evaluate("document.querySelector('.admin-overview a[href=\"#/importar-estudiantes\"]')"), null)
    await evaluate("document.querySelector('.sidebar nav a[href=\"#/usuarios\"]').click()")
    await until("Array.from(document.querySelectorAll('button')).some(b=>b.textContent.includes('Nuevo usuario'))")
    await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent.includes('Nuevo usuario')).click()")
    await until("document.querySelector('.admin-user-form')")
    assert.equal(await evaluate("Array.from(document.querySelectorAll('.admin-user-form select option')).some(o=>o.textContent==='Decano')"), true)
    await evaluate("location.hash='/estudiantes'")
    await until("document.querySelector('input[type=search]')")
    assert.equal(await evaluate("document.querySelector('.page-actions a[href=\"#/importar-estudiantes\"]')!==null"), true)
    await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent.includes('Descargar plantilla')).click()")
    await until("window.__requests.includes('/admin/student-register/template')")
    await fill('input[type=search]', 'Pérez Ríos')
    await until("window.__requests.some(p=>decodeURIComponent(p).includes('search=Pérez'))")
    assert.equal(await evaluate("document.querySelector('.data-table tbody').textContent.includes('Contabilidad')"), true)
    await evaluate("location.hash='/informacion-academica'")
    await until("document.querySelector('h2')?.textContent.includes('Información académica')")
    assert.equal(await evaluate("Array.from(document.querySelectorAll('button')).some(b=>b.textContent.includes('Editar celular'))"), false)
    await evaluate("location.hash='/importaciones'")
    await until("document.querySelector('.admin-import-table')")
    assert.equal(await evaluate("document.body.textContent.includes('Lote #17')"), true)
    await evaluate("location.hash='/solicitudes'")
    await until("document.body.textContent.includes('Sección no disponible')")
    await evaluate("location.hash='/'")
    await until("document.querySelector('.admin-overview')")
    for (const width of [768, 390]) {
      await send('Emulation.setDeviceMetricsOverride', { width, height: 900, deviceScaleFactor: 1, mobile: true })
      assert.equal(await evaluate('document.documentElement.scrollWidth<=innerWidth'), true)
    }
    await evaluate("document.querySelector('.menu-button').click()")
    await until("document.querySelector('.sidebar.open')")
    await evaluate("document.querySelector('.sidebar nav a[href=\"#/usuarios\"]').click()")
    await until("!document.querySelector('.sidebar.open') && location.hash==='#/usuarios'")
  })
})

test('admin muestra ceros y estados vacíos sin inventar registros', { timeout: 60000 }, async () => {
  await withBrowser(mock({ usuarios: { total: 0 }, estudiantes: { total: 0 }, carreras: { activas: 0 }, importaciones: { total: 0, recientes: [] }, usuarios_recientes: [] }), '', async ({ until, evaluate }) => {
    await until("document.querySelectorAll('.admin-stat strong')[0]?.textContent==='0'")
    assert.deepEqual(await evaluate("Array.from(document.querySelectorAll('.admin-stat strong')).map(e=>e.textContent)"), ['0', '0', '0', '0'])
    assert.equal(await evaluate("document.body.textContent.includes('Aún no hay usuarios registrados.')"), true)
    assert.equal(await evaluate("document.body.textContent.includes('Aún no se han confirmado importaciones')"), true)
  })
})
