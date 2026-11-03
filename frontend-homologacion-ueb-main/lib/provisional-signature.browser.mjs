import { test } from 'node:test'
import assert from 'node:assert/strict'
import { withBrowser } from './browser-harness.mjs'
import { signaturePdfMock } from './signature-browser-helpers.mjs'

function mock(role, enabled) { return signaturePdfMock + `
 window.__provisionalCalls=[];window.__realCalls=0;window.__signed=false;
 const original=window.fetch.bind(window);window.fetch=async(url,options={})=>{
 const path=new URL(typeof url==='string'?url:url.url,location.origin).pathname.split('/api/v1')[1];if(!path)return original(url,options);
 if(path==='/me')return Response.json({user:{id:4,nombres_completos:'Responsable de prueba',roles:[${JSON.stringify(role)}],cuenta_activa:true}});
 if(path.endsWith('/demonstration')){
  if(options.method==='POST'){const body=JSON.parse(options.body);window.__provisionalCalls.push(body);if(body.current_password!=='Prueba2026!')return Response.json({message:'La contraseña de acceso no coincide.'},{status:422});window.__signed=true;return Response.json({firma_verificada:false,message:'Paso completado correctamente.'})}
  return Response.json({available:${enabled},documento:52,version:3,sha256:'a'.repeat(64)});
 }
 if(path.includes('/uploaded-certificate')){window.__realCalls++;return Response.json({data:{documento:52,version:3,sha256:'a'.repeat(64)}})}
 if(path.endsWith('/pdf')||path.endsWith('/signature-source'))return window.signaturePDFResponse();
 if(path==='/decanato/solicitudes/40')return Response.json({data:{id:2,solicitud_id:40,estado:${JSON.stringify(role === 'decano' ? 'resolucion_enviada' : 'informe_pendiente_firma')},es_demostracion:window.__signed,solicitud:{estudiante:{nombres_completos:'Estudiante prueba'},carrera:{nombre:'Administración de Empresas'}}},documentos:[{id:52,tipo:${JSON.stringify(role === 'decano' ? 'resolucion' : 'informe')},version:3,pdf_disponible:true,firmado:false,paso_firma_completado:window.__signed,contenido:{}}],decanos:[],eventos:[],firma_disponible:true});
 return Response.json({data:[],sin_leer:0});};
 ` }
for (const role of ['coordinador','decano']) {
 test(`firma provisional explícita de ${role}: confirma contraseña y conserva la firma real`,{timeout:45000},async()=>{
  await withBrowser(mock(role,true),'decanato/40',async({until,evaluate,fill,send})=>{
   if(role==='decano'){
    await until("Array.from(document.querySelectorAll('button')).some(b=>b.textContent.includes('Previsualizar resolución para firmar'))")
    await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent.includes('Previsualizar resolución para firmar')).click()")
    await until("document.querySelector('dialog iframe')")
   }
   await until("Array.from(document.querySelectorAll('button')).some(b=>b.textContent==='Firma provisional — solo pruebas')")
   assert.equal(await evaluate("Array.from(document.querySelectorAll('button')).some(b=>b.textContent.includes('Firmar y enviar')||b.textContent==='Firmar informe')"),true)
   await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent==='Firma provisional — solo pruebas').click()")
   await until("document.querySelector('[name=demonstration_password]')")
   assert.equal(await evaluate("document.body.innerText.includes('no genera una firma electrónica válida')"),true)
   await fill('[name=demonstration_password]','incorrecta')
   await evaluate("document.querySelector('[name=demonstration_password]').form.requestSubmit()")
   await until("document.body.innerText.includes('La contraseña de acceso no coincide.')")
   assert.equal(await evaluate("document.querySelector('[name=demonstration_password]').value"),'')
   await fill('[name=demonstration_password]','Prueba2026!')
   await evaluate("document.querySelector('[name=demonstration_password]').form.requestSubmit()")
   await until('window.__signed && !document.querySelector("[name=demonstration_password]")')
   assert.equal(await evaluate('window.__realCalls'),0)
   assert.deepEqual(await evaluate('window.__provisionalCalls[1]'),{sha256:'a'.repeat(64),version:3,current_password:'Prueba2026!',confirmar:true})
   await send('Emulation.setDeviceMetricsOverride',{width:390,height:900,deviceScaleFactor:1,mobile:true})
   assert.equal(await evaluate('document.documentElement.scrollWidth<=innerWidth'),true)
  })
 })
}
test('la firma provisional permanece oculta cuando no está autorizada',{timeout:30000},async()=>{
 await withBrowser(mock('coordinador',false),'decanato/40',async({until,evaluate})=>{
  await until("Array.from(document.querySelectorAll('button')).some(b=>b.textContent==='Firmar informe')")
  await until("document.querySelector('.uploaded-certificate-signature')")
  assert.equal(await evaluate("Array.from(document.querySelectorAll('button')).some(b=>b.textContent.includes('Firma provisional'))"),false)
 })
})
