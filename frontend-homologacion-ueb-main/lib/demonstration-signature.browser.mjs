import { test } from 'node:test'
import assert from 'node:assert/strict'
import { withBrowser } from './browser-harness.mjs'

test('demostración: botón Firmar confirma con contraseña sin certificado y completa el paso', {timeout:60000},async()=>{
 await withBrowser(`window.__completed=false;window.__body=null;const original=window.fetch.bind(window);window.fetch=async(url,options={})=>{const path=new URL(typeof url==='string'?url:url.url,location.origin).pathname.split('/api/v1')[1];if(!path)return original(url,options);
 if(path==='/me')return Response.json({user:{id:8,nombres_completos:'Decano de prueba',roles:['decano'],cuenta_activa:true}});
 if(path==='/decanato/solicitudes/40')return Response.json({data:{id:2,solicitud_id:40,es_demostracion:window.__completed,estado:window.__completed?'resolucion_firmada':'resolucion_enviada',solicitud:{estudiante:{nombres_completos:'Ana de prueba'},carrera:{nombre:'Software'}}},documentos:[{id:52,tipo:'resolucion',version:2,plantilla_id:4,firmado:false,paso_firma_completado:window.__completed,demostracion_autorizada_at:window.__completed?'2026-10-27T12:00:00Z':null,pdf_disponible:true,contenido:{numero:'TEST',plantilla_provisional:false}}],decanos:[],eventos:[],firma_disponible:true});
 if(path==='/document-signatures/52/demonstration'){if(options.method==='POST'){window.__body=JSON.parse(options.body);window.__completed=true;return Response.json({message:'Paso completado',firma_verificada:false})}return Response.json({available:true,version:2,sha256:'abc'})}
 return Response.json({data:[],sin_leer:0});};`,'decanato/40',async({until,evaluate,fill})=>{
 await until("Array.from(document.querySelectorAll('button')).some(b=>b.textContent==='Firmar')")
 await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent==='Firmar').click()")
 assert.equal(await evaluate('window.__completed'),false)
 await until("document.querySelector('input[name=demonstration_password]')")
 assert.equal(await evaluate("Boolean(document.querySelector('.document-signature input[type=file]'))"),false)
 await fill('input[name=demonstration_password]','CuentaPrueba2026!')
 await evaluate("document.querySelector('.document-signature form').requestSubmit()")
 await until("window.__completed&&document.body.textContent.includes('Resolución lista para remitir')")
 assert.equal(await evaluate('window.__body.confirmar'),true)
 assert.equal(await evaluate('window.__body.version'),2)
 assert.equal(await evaluate("document.body.textContent.includes('Firma verificada')"),false)
 await until("!document.querySelector('input[name=demonstration_password]')")
 })
})
