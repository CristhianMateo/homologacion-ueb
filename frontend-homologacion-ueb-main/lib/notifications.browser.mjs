import { test } from 'node:test'
import assert from 'node:assert/strict'
import { withBrowser } from './browser-harness.mjs'

function mock(role, failing = false) {
 return `const original=window.fetch.bind(window);window.noticeRead=false;window.patchPaths=[];window.extraNotice=false;
 window.fetch=async(url,options={})=>{
 const parsed=new URL(typeof url==='string'?url:url.url,location.origin);const path=parsed.pathname.split('/api/v1')[1];if(!path)return original(url,options);
 if(path==='/me')return Response.json({user:{id:1,nombres_completos:'Cuenta de prueba',roles:['${role}'],cuenta_activa:true}});
 if(options.method==='PATCH') {window.patchPaths.push(path);if(${failing})return Response.json({message:'No se pudo marcar el aviso.'},{status:500});window.noticeRead=true;return Response.json({success:true});}
 if(path==='/notifications'||path==='/student/notificaciones')return Response.json({success:true,data:[{id:'notice-1',data:{solicitud_id:42,evento:'estado_actualizado',mensaje:'Revisa el expediente de prueba.',url:'decanato/42'},read_at:window.noticeRead?'2026-11-02T20:00:00Z':null,created_at:'2026-11-02T19:00:00Z'}],sin_leer:(window.noticeRead?0:1)+(window.extraNotice?1:0),meta:{current_page:1,last_page:1,per_page:15,total:1},links:{}});
 return Response.json({data:[],sin_leer:0,meta:{current_page:1,last_page:1,total:0}});
 };`
}

for (const role of ['estudiante','coordinador','secretaria','decano','administrador']) {
 test(`notificaciones ${role}: lectura privada, contador actualizado y refresco al volver`,{timeout:60000},async()=>{
  await withBrowser(mock(role),'notificaciones',async({until,evaluate})=>{
   await until("document.querySelector('.notice-list .btn') && document.querySelector('.notification').getAttribute('aria-label').includes('1 notificaciones')")
   assert.equal(await evaluate("!!document.querySelector('.sidebar nav a[href=\"#/notificaciones\"]')"),false)
   assert.equal(await evaluate("document.querySelector('.notification').getAttribute('href')"),'#/notificaciones')
   assert.equal(await evaluate("document.querySelector('.notification-count')?.textContent"),'1')
   assert.equal(await evaluate("getComputedStyle(document.querySelector('.notification-count')).backgroundColor"),'rgb(220, 38, 38)')
   await evaluate("document.querySelector('.notice-list .btn').click()")
   await until("window.noticeRead && !document.querySelector('.notice-list .btn') && document.querySelector('.notification').getAttribute('aria-label')==='Notificaciones'")
   assert.equal(await evaluate("document.querySelector('.notification-count')"),null)
   assert.equal(await evaluate('window.patchPaths[0]'),role==='estudiante'?'/student/notificaciones/notice-1/leer':'/notifications/notice-1/leer')
   await evaluate("window.extraNotice=true;window.dispatchEvent(new Event('focus'))")
   await until("document.querySelector('.notification').getAttribute('aria-label').includes('1 notificaciones')")
   assert.equal(await evaluate("document.querySelector('.notification-count')?.textContent"),'1')
   await evaluate("window.noticeRead=false;window.dispatchEvent(new Event('focus'))")
   await until("document.querySelector('.notification-count')?.textContent==='2'")
   assert.equal(await evaluate('location.hash'),'#/notificaciones')
  })
 })
}

test('si falla marcar leída se conserva el aviso y no se abre el expediente',{timeout:60000},async()=>{
 await withBrowser(mock('coordinador',true),'notificaciones',async({until,evaluate})=>{
  await until("document.querySelector('.notice-main')")
  await evaluate("document.querySelector('.notice-main').click()")
  await until("document.body.innerText.includes('No se pudo marcar el aviso.')")
  assert.equal(await evaluate('location.hash'),'#/notificaciones')
  assert.equal(await evaluate('window.noticeRead'),false)
 })
})
