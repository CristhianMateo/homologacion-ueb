import { test } from 'node:test'
import assert from 'node:assert/strict'
import { writeFile } from 'node:fs/promises'
import { join, resolve } from 'node:path'
import { withBrowser } from './browser-harness.mjs'
import { signaturePdfMock, openSignature, placeSignature, signWithUploadedCertificate } from './signature-browser-helpers.mjs'

const mock = signaturePdfMock + `
window.__signed=false;window.__sent=false;window.__legacyDemo=false;window.__prepared=0;window.__signature=null;window.__storageCalls=0;window.__version=2;window.__documentId=52;window.__edited=null;
const original=window.fetch.bind(window);window.fetch=async(url,options={})=>{const path=new URL(typeof url==='string'?url:url.url,location.origin).pathname.split('/api/v1')[1];if(!path)return original(url,options);
if(path==='/me')return Response.json({user:{id:4,nombres_completos:'Coordinador de prueba',roles:['coordinador'],cuenta_activa:true}});
if(path==='/signing-certificate'){window.__storageCalls++;return Response.json({}, {status:404})}
if(path==='/coordinator/solicitudes/40')return Response.json({data:{id:40,estudiante:{id:5,nombres_completos:'Ana de prueba'},carrera:{id:1,nombre:'Software'},tramite:{tipo_tramite:{nombre:'reconocimiento'},tipo_proceso:{nombre:'malla_a_malla'}},estado_actual:{nombre:window.__signed?'terminado':'informe_pendiente_firma'},resultado:{conclusion_general:'total',total_creditos_reconocidos:4,informe_tecnico_disponible:true}}});
if(path==='/coordinator/solicitudes/40/academic-documents')return Response.json({data:[{id:window.__documentId,tipo:'informe',version:window.__version,plantilla_id:null,paso_firma_completado:window.__legacyDemo,puede_preparar_firma_real:window.__legacyDemo,firmado:window.__signed,firma_estado:window.__signed?'certificado_no_reconocido':null,firma_revocacion_verificada:false,firma_verificada_at:window.__signed?'2026-10-27T12:00:00Z':null}],firma_disponible:true});
if(path==='/decanato/solicitudes/40')return Response.json({data:{id:2,solicitud_id:40,estado:window.__legacyDemo?'informe_recibido':window.__sent?'informe_enviado':'informe_pendiente_firma',solicitud:{estudiante:{nombres_completos:'Ana de prueba'},carrera:{nombre:'Software'}}},documentos:[{id:window.__documentId,tipo:'informe',version:window.__version,paso_firma_completado:window.__legacyDemo,puede_preparar_firma_real:window.__legacyDemo,firmado:window.__signed,firma_estado:window.__signed?'certificado_no_reconocido':null,firma_revocacion_verificada:false,pdf_disponible:true}],eventos:[],decanos:[],firma_disponible:false});
if(path.startsWith('/document-signatures/')&&path.endsWith('/uploaded-certificate')){
 if(options.method==='POST'){const body=options.body;window.__secondSignature={page:body.get('segunda_posicion[pagina]'),y1:body.get('segunda_posicion[y1]')};window.__signature={enviar:body.get('enviar'),file:body.get('certificado').name,version:body.get('version'),accountPassword:body.has('current_password'),page:body.get('posicion[pagina]'),x1:Number(body.get('posicion[x1]')),y1:Number(body.get('posicion[y1]'))};if(body.get('certificado_password')!=='TestPassword!')return Response.json({message:'Contraseña incorrecta del certificado.',code:'SIGN_CERTIFICATE_OPEN_FAILED'},{status:422});window.__signed=true;window.__sent=body.get('enviar')==='1';return Response.json({data:{firma_estado:'certificado_no_reconocido',revocacion_verificada:false}})}
 return Response.json({data:{documento:window.__documentId,version:window.__version,sha256:'a'.repeat(64)}})
}
if(path.endsWith('/prepare-real-signature')){window.__legacyDemo=false;window.__prepared++;window.__documentId=53;window.__version=3;return Response.json({data:{id:53,version:3}},{status:201})}
if(path.endsWith('/edit')){if(options.method==='POST'){window.__edited=JSON.parse(options.body);window.__documentId=53;window.__version=3;return Response.json({data:{id:53,version:3}},{status:201})}return Response.json({data:{documento:window.__documentId,version:window.__version,sha256:'a'.repeat(64),textos:{numero:'UEB-123',antecedentes:'Antecedentes originales',analisis:'Analisis original',conclusiones:'Conclusiones originales',recomendaciones:''}}})}
if(path.endsWith('/pdf')||path.endsWith('/signature-source'))return window.signaturePDFResponse();
return Response.json({data:[],sin_leer:0});};
`

async function review(browser) {
  await browser.until("document.querySelector('.technical-report-review .panel-actions button')")
  await browser.evaluate("document.querySelector('.technical-report-review .panel-actions button').click()")
}

for (const role of ['coordinador', 'secretaria', 'decano']) test(`documentos disponibles para ${role}`, {timeout:60000}, async()=>{
 const roleMock = mock.replace("roles:['coordinador']", `roles:['${role}']`) + 'window.__signed=true;'
 await withBrowser(roleMock,'decanato/40',async({until,evaluate})=>{
  await until("document.querySelector('.signature-status')")
  assert.equal(await evaluate("document.querySelector('.signature-status').textContent"),'Disponible')
  assert.deepEqual(await evaluate("Array.from(document.querySelectorAll('.data-table thead th')).map(th=>th.textContent)"),['Documento','Disponibilidad','Última actualización','Acciones'])
  assert.equal(await evaluate("document.querySelector('.signature-status').classList.contains('verified')"),true)
 })
})

test('un documento sin archivo se muestra como no disponible', {timeout:60000}, async()=>{
 await withBrowser(mock.replace('pdf_disponible:true','pdf_disponible:false'),'decanato/40',async({until,evaluate})=>{
  await until("document.querySelector('.signature-status')")
  assert.equal(await evaluate("document.querySelector('.signature-status').textContent"),'No disponible')
  assert.equal(await evaluate("document.querySelector('.signature-status').classList.contains('pending')"),true)
  assert.equal(await evaluate("document.querySelector('.data-table tbody button').disabled"),true)
 })
})

test('muestra el documento actual y permite consultar el anterior', {timeout:60000}, async()=>{
 const historyMock = mock.replace("documentos:[{id:window.__documentId", "documentos:[{id:51,tipo:'informe',version:1,firmado:false,pdf_disponible:true},{id:window.__documentId")
 await withBrowser(historyMock,'decanato/40',async({until,evaluate})=>{
  await until("document.querySelector('.decanato-workspace details.workflow-secondary summary')")
  assert.equal(await evaluate("document.querySelectorAll('.data-table tbody tr').length"),2)
  assert.equal(await evaluate("document.querySelector('details.workflow-secondary').open"),false)
  await evaluate("document.querySelector('details.workflow-secondary summary').click()")
  assert.equal(await evaluate("document.querySelector('details.workflow-secondary').open"),true)
  assert.equal(await evaluate("document.querySelector('details.workflow-secondary tbody').textContent.includes('Documento anterior')"),true)
 })
})

test('selecciona archivo en cada firma, ubica el sello con el mouse y no pide contraseña de cuenta', {timeout:60000}, async()=>{
 await withBrowser(mock,'solicitudes/40',async browser=>{
  const {until,evaluate,fill,file,profile,send}=browser
  await until("Array.from(document.querySelectorAll('button')).some(button=>button.textContent==='Firmar informe')")
  assert.equal(await evaluate("document.querySelector('.technical-report-preview iframe')"),null)
  await openSignature(browser)
  assert.equal(await evaluate("document.querySelector('input[name=current_password]')"),null)
  assert.equal(await evaluate("document.querySelector('a[href*=mi-firma]')"),null)
  assert.equal(await evaluate('window.__storageCalls'),0)
  await placeSignature(browser)
  const first=await evaluate("document.querySelector('.signature-placement').style.left")
  await placeSignature(browser,0.7,0.35)
  assert.notEqual(await evaluate("document.querySelector('.signature-placement').style.left"),first)
  const path=join(profile,'certificado.p12');await writeFile(path,'Certificado simulado de interfaz')
  await file('input[name=signature_certificate]',path)
  await fill('input[name=signature_certificate_password]','incorrecta')
  await evaluate("document.querySelector('.uploaded-certificate-form').requestSubmit()")
  await until("document.body.textContent.includes('Contraseña incorrecta del certificado.')")
  assert.equal(await evaluate("document.querySelector('input[name=signature_certificate_password]').value"),'')
  assert.equal(await evaluate("document.querySelector('input[name=signature_certificate]').files.length"),0)
  assert.equal(await evaluate('window.__signed'),false)
  await file('input[name=signature_certificate]',path)
  await fill('input[name=signature_certificate_password]','TestPassword!')
  await evaluate("document.querySelector('.uploaded-certificate-form').requestSubmit()")
  await until("document.querySelector('.technical-report-review').textContent.includes('Firmado')")
  assert.equal(await evaluate("document.querySelector('.technical-report-review').textContent.includes('emisor sin verificar')"),false)
  assert.equal(await evaluate('window.__signature.accountPassword'),false)
  assert.equal(await evaluate('window.__signature.file'),'certificado.p12')
  assert.equal(await evaluate('window.__signature.page'),'2')
  assert.equal(await evaluate('window.__signature.version'),'2')
  assert.equal(await evaluate('window.__signature.x1>200'),true)
  await send('Emulation.setDeviceMetricsOverride',{width:390,height:1000,deviceScaleFactor:1,mobile:true})
  assert.equal(await evaluate('document.documentElement.scrollWidth<=innerWidth'),true)
 })
})

test('Informes y resoluciones permite firmar directamente un informe pendiente del coordinador', {timeout:60000}, async()=>{
 await withBrowser(mock,'decanato/40',async browser=>{
  const {until,evaluate}=browser
  await until("Array.from(document.querySelectorAll('button')).some(button=>button.textContent==='Firmar informe')")
  assert.equal(await evaluate("document.querySelector('iframe')"),null)
  await openSignature(browser)
  await placeSignature(browser)
  assert.equal(await evaluate("document.querySelector('input[name=signature_certificate]')!==null"),true)
  assert.equal(await evaluate("document.querySelector('input[name=current_password]')"),null)
 })
})

test('la vista previa flota sobre el panel y muestra los tres botones sin pedir certificado antes de firmar', {timeout:60000}, async()=>{
 await withBrowser(mock,'solicitudes/40',async browser=>{
  const {until,evaluate,send}=browser
  await review(browser)
  await until("document.querySelector('dialog[open] iframe')")
  assert.deepEqual(await evaluate("Array.from(document.querySelectorAll('.document-dialog-footer button')).map(button=>button.textContent.trim())"),['Cancelar','Editar','Firmar y enviar'])
  assert.equal(await evaluate("document.querySelector('input[type=file]')"),null)
  assert.equal(await evaluate("document.querySelector('input[type=password]')"),null)
  assert.equal(await evaluate("window.getComputedStyle(document.querySelector('dialog')).position"),'fixed')
  const image=await send('Page.captureScreenshot',{format:'png'})
  await writeFile(resolve('../backend-homologacion-main/storage/framework/cache/document-preview-floating.png'),Buffer.from(image.data,'base64'))
  await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27})
  await send('Input.dispatchKeyEvent',{type:'keyUp',key:'Escape',code:'Escape',windowsVirtualKeyCode:27})
  await until("!document.querySelector('dialog[open]')")
  assert.equal(await evaluate("document.body.style.overflow"),'')
  assert.equal(await evaluate('window.__signed'),false)
 })
})

test('Editar guarda una nueva versión dentro de la ventana y la firma utiliza el documento actualizado', {timeout:60000}, async()=>{
 await withBrowser(mock,'solicitudes/40',async browser=>{
  const {until,evaluate,fill}=browser
  await review(browser)
  await until("document.querySelector('dialog[open] iframe')")
  await evaluate("Array.from(document.querySelectorAll('.document-dialog-footer button')).find(button=>button.textContent==='Editar').click()")
  await until("document.querySelector('textarea[name=report_conclusiones]')")
  await fill('textarea[name=report_conclusiones]','Conclusion corregida desde la ventana')
  await evaluate("document.querySelector('#document-edit-form').requestSubmit()")
  await until("window.__version===3&&document.querySelector('dialog[open] iframe')")
  assert.equal(await evaluate('window.__edited.textos.conclusiones'),'Conclusion corregida desde la ventana')
  assert.equal(await evaluate('window.__signed'),false)
  await signWithUploadedCertificate(browser)
  await until("window.__signed&&!document.querySelector('dialog[open]')")
  assert.equal(await evaluate('window.__signature.version'),'3')
 })
})

test('Firmar y enviar remite el informe a Secretaría con una única solicitud de firma', {timeout:60000}, async()=>{
 await withBrowser(mock,'decanato/40',async browser=>{
  await signWithUploadedCertificate(browser)
  await browser.until('window.__sent')
  assert.equal(await browser.evaluate('window.__signature.enviar'),'1')
  assert.notEqual(await browser.evaluate('window.__secondSignature.page'),null)
  assert.notEqual(await browser.evaluate('window.__secondSignature.page'),await browser.evaluate('window.__signature.page'))
  assert.equal(await browser.evaluate("document.querySelector('dialog[open]')"),null)
 })
})

for (const path of ['solicitudes/40','decanato/40']) test(`informe recibido con firma de demostración muestra Editar y Firmar y enviar en ${path}`, {timeout:60000}, async()=>{
 await withBrowser(mock+'window.__legacyDemo=true;',path,async browser=>{
  const {until,evaluate}=browser
  if(path.startsWith('solicitudes')) await review(browser)
  else {
    await until("document.querySelector('.data-table tbody button')")
    await evaluate("document.querySelector('.data-table tbody button').click()")
  }
  await until("document.querySelector('dialog[open] iframe')")
  assert.deepEqual(await evaluate("Array.from(document.querySelectorAll('.document-dialog-footer button')).map(button=>button.textContent.trim())"),['Cancelar','Editar','Firmar y enviar'])
  assert.equal(await evaluate('window.__prepared'),0)
  await signWithUploadedCertificate(browser)
  await until('window.__signed')
  assert.equal(await evaluate('window.__prepared'),1)
  assert.equal(await evaluate('window.__signature.version'),'3')
 })
})

test('cambiar página reinicia la posición y cancelar elimina archivo y contraseña', {timeout:60000}, async()=>{
 await withBrowser(mock,'solicitudes/40',async browser=>{
  const {until,evaluate,fill,file,profile}=browser
  await review(browser);await openSignature(browser);await placeSignature(browser)
  await fill('select[aria-label="Página para colocar la firma"]','1')
  await until("!document.querySelector('.signature-placement')&&!document.querySelector('.signature-positioner [role=status]')")
  await placeSignature(browser)
  const path=join(profile,'certificado.pfx');await writeFile(path,'Certificado simulado de interfaz')
  await file('input[name=signature_certificate]',path);await fill('input[name=signature_certificate_password]','TestPassword!')
  await evaluate("Array.from(document.querySelectorAll('button')).find(button=>button.textContent==='Cancelar').click()")
  await until("!document.querySelector('.uploaded-certificate-form')")
  await openSignature(browser)
  assert.equal(await evaluate("document.querySelector('input[name=signature_certificate_password]').value"),'')
  assert.equal(await evaluate("document.querySelector('input[name=signature_certificate]').files.length"),0)
  assert.equal(await evaluate("document.querySelector('.signature-placement')"),null)
 })
})

test('arrastra el sello, lo ajusta con el teclado y mantiene la vista utilizable en móvil', {timeout:60000}, async()=>{
 await withBrowser(mock,'solicitudes/40',async browser=>{
  const {until,evaluate,send}=browser
  await review(browser);await openSignature(browser);await placeSignature(browser)
  const before=await evaluate("document.querySelector('.signature-placement').style.left")
  const point=await evaluate("(()=>{const rect=document.querySelector('.signature-placement').getBoundingClientRect();return {x:rect.left+rect.width/2,y:rect.top+rect.height/2}})()")
  await send('Input.dispatchMouseEvent',{type:'mousePressed',x:point.x,y:point.y,button:'left',clickCount:1})
  await send('Input.dispatchMouseEvent',{type:'mouseMoved',x:point.x+50,y:point.y+25,buttons:1})
  await send('Input.dispatchMouseEvent',{type:'mouseReleased',x:point.x+50,y:point.y+25,button:'left',clickCount:1})
  assert.notEqual(await evaluate("document.querySelector('.signature-placement').style.left"),before)
  const dragged=await evaluate("document.querySelector('.signature-placement').style.left")
  await evaluate("document.querySelector('.signature-placement').focus()")
  await send('Input.dispatchKeyEvent',{type:'keyDown',key:'ArrowRight',code:'ArrowRight',windowsVirtualKeyCode:39})
  await send('Input.dispatchKeyEvent',{type:'keyUp',key:'ArrowRight',code:'ArrowRight',windowsVirtualKeyCode:39})
  assert.notEqual(await evaluate("document.querySelector('.signature-placement').style.left"),dragged)
  const image=await send('Page.captureScreenshot',{format:'png'})
  await writeFile(resolve('../backend-homologacion-main/storage/framework/cache/signature-placement-desktop.png'),Buffer.from(image.data,'base64'))
  await send('Emulation.setDeviceMetricsOverride',{width:390,height:1000,deviceScaleFactor:1,mobile:true})
  await until("!document.querySelector('.signature-placement')&&!document.querySelector('.signature-positioner [role=status]')")
  assert.equal(await evaluate('document.documentElement.scrollWidth<=innerWidth'),true)
  await placeSignature(browser)
  assert.equal(await evaluate("document.querySelector('.signature-placement')!==null"),true)
 })
})
