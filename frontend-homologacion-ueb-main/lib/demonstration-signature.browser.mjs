import { test } from 'node:test'
import assert from 'node:assert/strict'
import { withBrowser } from './browser-harness.mjs'
import { writeFile } from 'node:fs/promises'
import { resolve } from 'node:path'

test('demostración: botón Firmar confirma con contraseña sin certificado y completa el paso', {timeout:60000},async()=>{
 await withBrowser(`window.__completed=false;window.__body=null;const original=window.fetch.bind(window);window.fetch=async(url,options={})=>{const path=new URL(typeof url==='string'?url:url.url,location.origin).pathname.split('/api/v1')[1];if(!path)return original(url,options);
 if(path==='/me')return Response.json({user:{id:8,nombres_completos:'Decano de prueba',roles:['decano'],cuenta_activa:true}});
 if(path.endsWith('/pdf'))return new Response('%PDF-1.4 preview',{headers:{'Content-Type':'application/pdf'}});
 if(path==='/decanato/solicitudes/40')return Response.json({data:{id:2,solicitud_id:40,es_demostracion:window.__completed,estado:window.__completed?'resolucion_firmada':'resolucion_enviada',solicitud:{estudiante:{nombres_completos:'Ana de prueba'},carrera:{nombre:'Software'}}},documentos:[{id:52,tipo:'resolucion',version:2,plantilla_id:4,firmado:false,paso_firma_completado:window.__completed,demostracion_autorizada_at:window.__completed?'2026-10-27T12:00:00Z':null,pdf_disponible:true,contenido:{numero:'TEST',plantilla_provisional:false}}],decanos:[],eventos:[],firma_disponible:true});
 if(path==='/document-signatures/52/demonstration'){if(options.method==='POST'){window.__body=JSON.parse(options.body);window.__completed=true;return Response.json({message:'Paso completado',firma_verificada:false})}return Response.json({available:true,version:2,sha256:'abc'})}
 return Response.json({data:[],sin_leer:0});};`,'decanato/40',async({until,evaluate,fill})=>{
 await until("Array.from(document.querySelectorAll('button')).some(b=>b.textContent==='Previsualizar resolución para firmar')")
 await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent==='Previsualizar resolución para firmar').click()")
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

test('resolución automática recorre Secretaría, Decano, Coordinador y panel del estudiante', {timeout:60000},async()=>{
 await withBrowser(`
 let state=JSON.parse(sessionStorage.getItem('resolution-flow')||'null')||{role:'secretaria',stage:'informe_recibido',generated:false,signed:false,finished:false};
 const save=()=>sessionStorage.setItem('resolution-flow',JSON.stringify(state));
 window.changeRole=role=>{state.role=role;save()};window.currentFlow=()=>state;
 const original=window.fetch.bind(window);window.fetch=async(url,options={})=>{const path=new URL(typeof url==='string'?url:url.url,location.origin).pathname.split('/api/v1')[1];if(!path)return original(url,options);
 if(path==='/me')return Response.json({user:{id:{secretaria:8,decano:9,coordinador:4,estudiante:5}[state.role],nombres_completos:'Usuario de prueba',roles:[state.role],cuenta_activa:true}});
 if(path.endsWith('/pdf'))return new Response('%PDF-1.4 preview',{headers:{'Content-Type':'application/pdf'}});
 const base='/decanato/solicitudes/40';
 if(path===base+'/generar-resolucion'){state.generated=true;state.stage='resolucion_borrador';save();return Response.json({success:true})}
 if(path===base+'/remitir-decano'){if(options.body&&JSON.parse(options.body).decano_id)throw Error('El Decano debe resolverse por facultad');state.stage='resolucion_enviada';save();return Response.json({success:true})}
 if(path===base+'/remitir-final'){state.stage='documentos_remitidos';save();return Response.json({success:true})}
 if(path===base+'/recibir-final'){state.finished=true;save();return Response.json({success:true})}
 if(path==='/document-signatures/52/demonstration'){if(options.method==='POST'){state.signed=true;state.stage='resolucion_firmada';save();return Response.json({firma_verificada:false})}return Response.json({available:true,sha256:'abc',version:1})}
 if(path===base)return Response.json({data:{id:2,solicitud_id:40,estado:state.stage,es_demostracion:true,coordinador_recibido_at:state.finished?'2026-10-27T14:00:00Z':null,solicitud:{estudiante:{nombres_completos:'Ana de prueba',cedula:'TEST001'},carrera:{nombre:'Contabilidad y Auditoría'}}},documentos:[{id:51,tipo:'informe',version:1,firmado:true,pdf_disponible:true,updated_at:'2026-10-27T12:00:00Z'},...(state.generated?[{id:52,tipo:'resolucion',version:1,plantilla_id:null,contenido:{generada_automaticamente:true,plantilla_provisional:true},firmado:false,paso_firma_completado:state.signed,pdf_disponible:true,updated_at:'2026-10-27T13:00:00Z'}]:[])],decanos:state.role==='secretaria'?[{id:9,nombres_completos:'Decano de Ciencias Administrativas'}]:[],eventos:[],firma_disponible:true});
 if(path==='/student/solicitudes/40')return Response.json({data:{id:40,estado_actual:state.finished?'terminado':'decanato_documentos_remitidos',tramite:{tipo_tramite:'homologacion',tipo_proceso:'otra_universidad'},carrera:{nombre:'Contabilidad y Auditoría'},documentos:[],historial_estados:[],resultado:{conclusion_general:'total',total_creditos_reconocidos:4,informe_download_url:'/student/report'},resolucion:state.finished?{numero_resolucion:'RES-40',fecha_aprobacion:'2026-10-27',download_url:'/student/resolution'}:null}});
 return Response.json({data:[],sin_leer:0});};
 `,'decanato/40',async({until,evaluate,send})=>{
 const click=async text=>{await until('Array.from(document.querySelectorAll("button")).some(b=>b.textContent.includes('+JSON.stringify(text)+'))');await evaluate('Array.from(document.querySelectorAll("button")).find(b=>b.textContent.includes('+JSON.stringify(text)+')).click()')}
 const confirm=()=>click('Confirmar operación')
 const role=async value=>{await evaluate('window.changeRole('+JSON.stringify(value)+')');await send('Page.reload');await until('document.querySelector(".role-chip")?.textContent.includes('+JSON.stringify({secretaria:'Secretaría',decano:'Decano',coordinador:'Coordinador',estudiante:'Estudiante'}[value])+')')}
 await until("document.body.textContent.includes('Generar resolución automáticamente')")
 assert.equal(await evaluate("document.querySelectorAll('.decanato-workspace select,.decanato-workspace textarea').length"),0)
 await click('Generar resolución automáticamente');await confirm()
 await until("document.body.textContent.includes('Enviar resolución al Decano')")
 assert.equal(await evaluate("document.querySelector('.workspace-design')!==null"),true)
 const shot=await send('Page.captureScreenshot',{format:'png'});await writeFile(resolve('../backend-homologacion-main/storage/framework/cache/automatic-resolution-desktop.png'),Buffer.from(shot.data,'base64'))
 await evaluate("Array.from(document.querySelectorAll('.data-table tbody tr')).find(row=>row.textContent.includes('Resolución')).querySelector('button').click()")
 await until("document.querySelector('iframe')")
 await click('Enviar resolución al Decano');await confirm()
 await until("window.currentFlow().stage==='resolucion_enviada'")
 await role('decano');await click('Previsualizar resolución para firmar');await click('Firmar')
 await evaluate("(()=>{const field=document.querySelector('input[name=demonstration_password]');Object.getOwnPropertyDescriptor(HTMLInputElement.prototype,'value').set.call(field,'CuentaPrueba2026!');field.dispatchEvent(new Event('input',{bubbles:true}))})()")
 await evaluate("document.querySelector('.document-signature form').requestSubmit()")
 await until("window.currentFlow().signed")
 await role('secretaria');await click('Revisar remisión final');await confirm()
 await until("window.currentFlow().stage==='documentos_remitidos'")
 assert.equal(await evaluate('window.currentFlow().finished'),false)
 await role('coordinador');await click('Confirmar recepción final y terminar proceso');await confirm()
 await until("document.body.textContent.includes('Proceso terminado')")
 await evaluate("window.changeRole('estudiante');location.hash='#/solicitudes/40'");await send('Page.reload')
 await until("document.body.textContent.includes('Proceso terminado correctamente')")
 assert.equal(await evaluate("document.body.textContent.includes('RES-40')"),true)
 await send('Emulation.setDeviceMetricsOverride',{width:390,height:1000,deviceScaleFactor:1,mobile:true})
 assert.equal(await evaluate('document.documentElement.scrollWidth<=innerWidth'),true)
 })
})

test('informe generado: exige vista previa válida, firma sin plantilla y continúa a Secretaría', {timeout:60000},async()=>{
 await withBrowser(`window.__completed=false;window.__pdfError=true;window.__sent=false;window.__previewed=[];const original=window.fetch.bind(window);window.fetch=async(url,options={})=>{const path=new URL(typeof url==='string'?url:url.url,location.origin).pathname.split('/api/v1')[1];if(!path)return original(url,options);
 if(path==='/me')return Response.json({user:{id:4,nombres_completos:'Coordinador de prueba',roles:['coordinador'],cuenta_activa:true}});
 if(path==='/coordinator/solicitudes/40')return Response.json({data:{id:40,circuito_electronico:true,estudiante:{id:5,nombres_completos:'Ana de prueba'},carrera:{id:1,nombre:'Software'},tramite:{tipo_tramite:{nombre:'homologacion'},tipo_proceso:{nombre:'otra_universidad'}},estado_actual:{nombre:'decanato_informe_pendiente_firma'},resultado:{conclusion_general:'parcial',total_creditos_reconocidos:4,informe_tecnico_disponible:true}}});
 const doc={id:52,tipo:'informe',version:2,plantilla_id:null,firmado:false,paso_firma_completado:window.__completed,demostracion_autorizada_at:window.__completed?'2026-10-27T12:00:00Z':null,pdf_disponible:true};
 if(path==='/coordinator/solicitudes/40/academic-documents')return Response.json({data:[{...doc,id:51,version:1},doc],plantillas:[],editable:true,firma_disponible:true});
 if(path==='/coordinator/solicitudes/40/academic-documents/52/pdf'){if(window.__pdfError)return Response.json({message:'No se pudo abrir el informe.'},{status:409});window.__previewed.push(52);return new Response('%PDF-1.4 vista previa',{headers:{'Content-Type':'application/pdf'}})}
 if(path==='/document-signatures/52/demonstration'){if(options.method==='POST'){window.__body=JSON.parse(options.body);window.__completed=true;return Response.json({firma_verificada:false})}return Response.json({available:true,version:2,sha256:'abc'})}
 if(path==='/decanato/solicitudes/40/remitir-informe'){window.__sent=true;return Response.json({success:true})}
 if(path==='/decanato/solicitudes/40')return Response.json({data:{id:2,solicitud_id:40,estado:window.__sent?'informe_enviado':'informe_pendiente_firma',es_demostracion:window.__completed,solicitud:{estudiante:{nombres_completos:'Ana de prueba'},carrera:{nombre:'Software'}}},documentos:[doc],decanos:[],eventos:[],firma_disponible:true});
 return Response.json({data:[],sin_leer:0});};`,'solicitudes/40',async({until,evaluate,fill,send})=>{
 await until("document.querySelector('.technical-report-review button')")
 assert.equal(await evaluate("document.querySelectorAll('.technical-report-review select,.technical-report-review textarea').length"),0)
 assert.equal(await evaluate("document.querySelector('.technical-report-review .document-signature')"),null)
 await evaluate("document.querySelector('.technical-report-review button').click()")
 await until("document.body.textContent.includes('No se pudo abrir el informe.')")
 assert.equal(await evaluate("document.querySelector('.technical-report-review .document-signature')"),null)
 await evaluate("window.__pdfError=false;document.querySelector('.technical-report-review .panel-actions button').click()")
 await until("Array.from(document.querySelectorAll('.technical-report-review button')).some(b=>b.textContent==='Firmar')")
 assert.deepEqual(await evaluate('window.__previewed'),[52])
 await evaluate("Array.from(document.querySelectorAll('.technical-report-review button')).find(b=>b.textContent==='Firmar').click()")
 await fill('input[name=demonstration_password]','CuentaPrueba2026!')
 await evaluate("document.querySelector('.technical-report-review form').requestSubmit()")
 await until("document.querySelector('.technical-report-review a')")
 assert.equal(await evaluate('window.__body.version'),2)
 assert.equal(await evaluate("document.querySelector('.technical-report-review a').textContent"),'Continuar con el proceso')
 await evaluate("document.querySelector('.technical-report-review a').click()")
 await until("Array.from(document.querySelectorAll('button')).some(b=>b.textContent.includes('Enviar informe firmado'))")
 await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent.includes('Enviar informe firmado')).click()")
 assert.equal(await evaluate('window.__sent'),false)
 await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent==='Confirmar operación').click()")
 await until('window.__sent')
 await send('Emulation.setDeviceMetricsOverride',{width:390,height:1000,deviceScaleFactor:1,mobile:true})
 assert.equal(await evaluate('document.documentElement.scrollWidth<=innerWidth'),true)
 })
})
