import { test } from 'node:test'
import assert from 'node:assert/strict'
import { writeFile } from 'node:fs/promises'
import { join } from 'node:path'
import { withBrowser } from './browser-harness.mjs'

test('Decano autoriza FirmaEC, abre el enlace oficial y recibe el resultado sin cargar certificados al sistema', { timeout: 60000 }, async () => {
  await withBrowser(`
    window.__signed=false;window.__attempt=null;window.__posted=null;const original=window.fetch.bind(window);
    const attempt=()=>window.__attempt?{id:'d62b047f-96ac-4e52-b69b-506625c7a876',documento:52,version:2,status:window.__signed?'completed':window.__attempt,expires_at:new Date(Date.now()+300000).toISOString(),launch_url:window.__signed?null:'firmaec://homologacion_ueb/firmar?token=public-test-token',error_code:null}:null;
    window.fetch=async(url,options={})=>{const path=new URL(typeof url==='string'?url:url.url,location.origin).pathname.split('/api/v1')[1];if(!path)return original(url,options);
      if(path.endsWith('/pdf'))return new Response('%PDF-1.4 preview',{headers:{'Content-Type':'application/pdf'}});
      if(path==='/me')return Response.json({user:{id:8,nombres_completos:'Decano de prueba',roles:['decano'],cuenta_activa:true}});
      if(path==='/decanato/solicitudes/40')return Response.json({data:{id:2,solicitud_id:40,estado:window.__signed?'resolucion_firmada':'resolucion_enviada',solicitud:{estudiante:{nombres_completos:'Estudiante'},carrera:{nombre:'Software'}}},documentos:[{id:52,tipo:'resolucion',version:2,plantilla_id:4,firmado:window.__signed,pdf_disponible:true,contenido:{numero:'RES-TEST',plantilla_provisional:false}}],decanos:[],eventos:[],firma_disponible:false});
      if(path==='/document-signatures/52/firmaec'){
        if(options.method==='POST'){window.__posted=JSON.parse(options.body);window.__attempt='pending';return Response.json({data:attempt()},{status:201})}
        return Response.json({data:{available:true,reason:null,environment:'pruebas',attempt:attempt()}});
      }
      return Response.json({data:[],sin_leer:0});
    };
  `, 'decanato/40', async ({ until, evaluate, fill }) => {
    await until("Array.from(document.querySelectorAll('button')).some(b=>b.textContent.includes('Previsualizar resoluci'))")
    await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent.includes('Previsualizar resoluci')).click()")
    await until("Array.from(document.querySelectorAll('button')).some(b=>b.textContent==='Firmar con FirmaEC'&&!b.disabled)")
    await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent==='Firmar con FirmaEC').click()")
    await until("document.querySelector('form.firmaec-authorization')")
    assert.equal(await evaluate("document.querySelector('.firmaec-signature input[type=file]')"), null)
    await evaluate("document.querySelector('.firmaec-authorization input[type=checkbox]').click()")
    await fill('input[name=firmaec_current_password]', 'LocalAccount!')
    await evaluate("document.querySelector('.firmaec-authorization').requestSubmit()")
    await until("document.querySelector('.firmaec-signature a[href^=\"firmaec://\"]')")
    assert.deepEqual(await evaluate('window.__posted'), { current_password: 'LocalAccount!', confirmar: true })
    assert.equal(await evaluate("document.querySelector('.firmaec-signature input[type=password]')"), null)
    assert.equal(await evaluate("document.querySelector('.firmaec-signature a[href^=\"firmaec://\"]').getAttribute('href')"), 'firmaec://homologacion_ueb/firmar?token=public-test-token')
    await evaluate("window.__signed=true;window.dispatchEvent(new Event('focus'))")
    await until("document.body.textContent.includes('Resolución firmada')||!document.querySelector('.firmaec-signature')")
  })
})

test('Administrador configura FirmaEC y las claves se limpian después del envío', { timeout: 60000 }, async () => {
  await withBrowser(`
    window.__saved=false;window.__settings=null;const original=window.fetch.bind(window);
    const status=()=>({enabled:window.__saved,available:window.__saved,configured:window.__saved,mode:'descentralizada',environment:'pruebas',system:window.__saved?'homologacion_ueb':'',service_url:window.__saved?'https://firmaec.example.test/servicio':'',api_url:window.__saved?'https://firmaec.example.test/api':'',api_key_configured:window.__saved,callback_key_configured:window.__saved,callback_url:'https://homologacion.example.test/api/v1/firmaec/grabar_archivos_firmados',callback_https:true,runtime_ready:true,reason:'FirmaEC pendiente de configuración.'});
    window.fetch=async(url,options={})=>{const path=new URL(typeof url==='string'?url:url.url,location.origin).pathname.split('/api/v1')[1];if(!path)return original(url,options);
      if(path==='/me')return Response.json({user:{id:3,nombres_completos:'Administradora',roles:['administrador'],cuenta_activa:true}});
      if(path==='/admin/signature-configuration')return Response.json({data:{available:false,runtime_ready:true,configuration:null}});
      if(path==='/admin/firmaec-configuration'){
        if(options.method==='POST'){window.__settings=JSON.parse(options.body);window.__saved=true}
        return Response.json({data:status()});
      }
      return Response.json({data:[],sin_leer:0});
    };
  `, 'firma-electronica', async ({ until, evaluate, fill }) => {
    await until("document.querySelector('form.firmaec-configuration')")
    await evaluate("document.querySelector('.firmaec-configuration input[type=checkbox]').click()")
    await fill('input[name=firmaec_system]', 'homologacion_ueb')
    await fill('input[name=firmaec_service_url]', 'https://firmaec.example.test/servicio')
    await fill('input[name=firmaec_api_url]', 'https://firmaec.example.test/api')
    await fill('input[name=firmaec_api_key]', 'TestOutboundKeyOnly!')
    await fill('input[name=firmaec_callback_key]', 'TestCallbackKeyOnly!')
    await fill('input[name=firmaec_admin_password]', 'AdminAccount!')
    await evaluate("Array.from(document.querySelectorAll('.firmaec-configuration input[type=checkbox]')).at(-1).click()")
    await evaluate("document.querySelector('.firmaec-configuration').requestSubmit()")
    await until('window.__saved')
    await until("document.querySelector('input[name=firmaec_admin_password]').value==='' && document.querySelector('input[name=firmaec_api_key]').value==='' && document.querySelector('input[name=firmaec_callback_key]').value===''")
    assert.equal(await evaluate('window.__settings.system'), 'homologacion_ueb')
    assert.equal(await evaluate('window.__settings.callback_key'), 'TestCallbackKeyOnly!')
  })
})

test('administrador actualiza la configuración compartida de firma con confirmación y limpia su contraseña', { timeout: 60000 }, async () => {
  await withBrowser(`
    window.__ready=false;const original=window.fetch.bind(window);
    const status=()=>({available:window.__ready,enabled:true,runtime_ready:true,configured:window.__ready,reason:window.__ready?null:'Falta actualizar la confianza de Security Data.',configuration:window.__ready?{provider:'Security Data CA-2',updated_at:'2026-10-26T18:00:00Z',valid_until:'2026-10-27T14:14:41Z',reference:'Repositorio oficial',certificates:[]}:null});
    window.fetch=async(url,options={})=>{const path=new URL(typeof url==='string'?url:url.url,location.origin).pathname.split('/api/v1')[1];if(!path)return original(url,options);
      if(path==='/me')return Response.json({user:{id:3,nombres_completos:'Administradora',roles:['administrador'],cuenta_activa:true}});
      if(path==='/admin/signature-configuration'){
        if(options.method==='POST'){window.__ready=options.body.get('confirmar')==='1' && options.body.get('current_password')==='LocalAccount!';return Response.json({data:status()})}
        return Response.json({data:status()});
      }
      return Response.json({data:[],sin_leer:0});
    };
  `, 'firma-electronica', async ({ until, evaluate, fill }) => {
    await until("document.body.textContent.includes('Actualizar Security Data') && document.querySelector('form:not(.firmaec-configuration) input[autocomplete=current-password]')")
    await fill('form:not(.firmaec-configuration) input[autocomplete="current-password"]', 'LocalAccount!')
    await evaluate("document.querySelector('form:not(.firmaec-configuration)').requestSubmit()")
    await until("document.body.textContent.includes('¿Confirmas la actualización')")
    assert.equal(await evaluate('window.__ready'), false)
    await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent==='Confirmar configuración de firma').click()")
    await until("window.__ready && document.body.textContent.includes('Firma disponible')")
    assert.equal(await evaluate("document.querySelector('form:not(.firmaec-configuration) input[autocomplete=current-password]').value"), '')
  })
})

test('Decano carga su archivo y contraseña y firma la resolución de su expediente', { timeout: 60000 }, async () => {
  await withBrowser(`
    window.__signed=false;const original=window.fetch.bind(window);
    window.fetch=async(url,options={})=>{const path=new URL(typeof url==='string'?url:url.url,location.origin).pathname.split('/api/v1')[1];if(!path)return original(url,options);
      if(path.endsWith('/pdf'))return new Response('%PDF-1.4 preview',{headers:{'Content-Type':'application/pdf'}});
      if(path==='/me')return Response.json({user:{id:8,nombres_completos:'Decano de prueba',roles:['decano'],cuenta_activa:true}});
      if(path==='/decanato/solicitudes/40')return Response.json({data:{id:2,solicitud_id:40,estado:window.__signed?'resolucion_firmada':'resolucion_enviada',consejo_resultado:'aprobado',consejo_fecha:'2026-10-26',consejo_referencia:'Consejo de prueba',solicitud:{estudiante:{nombres_completos:'Ana de prueba',cedula:'TEST001'},carrera:{nombre:'Software'}}},documentos:[{id:52,tipo:'resolucion',version:2,plantilla_id:4,firmado:window.__signed,pdf_disponible:true,contenido:{numero:'RES-TEST',plantilla_provisional:false}},{id:51,tipo:'informe',version:1,plantilla_id:3,firmado:true,pdf_disponible:true}],decanos:[],eventos:[],firma_disponible:true});
      if(path==='/document-signatures/52/challenge')return Response.json({challenge:'dean-version-2',expires_in:300,documento:52,version:2,firmante:{nombre:'Decano de prueba',email:'decano@example.test'}});
      if(path==='/document-signatures/52' && options.method==='POST'){
        if(options.body.get('current_password')!=='LocalAccount!')return Response.json({message:'Los datos proporcionados no son válidos.',errors:{current_password:['La contraseña de acceso al sistema UEB no coincide con la cuenta decano@example.test.']}},{status:422});
        window.__form={challenge:options.body.get('challenge'),file:options.body.get('certificado').name,confirmar:options.body.get('confirmar')};window.__signed=options.body.get('certificado_password')==='TestCertificate!';return Response.json({message:'Firma verificada'})}
      return Response.json({data:[],sin_leer:0});
    };
  `, 'decanato/40', async ({ until, evaluate, fill, file, profile }) => {
    await until("Array.from(document.querySelectorAll('button')).some(b=>b.textContent.includes('Previsualizar resoluci'))")
    await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent.includes('Previsualizar resoluci')).click()")
    await until("Array.from(document.querySelectorAll('button')).some(b=>b.textContent==='Firmar electrónicamente')")
    assert.equal(await evaluate("document.body.textContent.includes('Probar firma con certificado ficticio')"), false)
    await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent==='Firmar electrónicamente').click()")
    await until("document.querySelector('.document-signature input[type=file]')")
    assert.equal(await evaluate("document.body.textContent.includes('Cuenta que firmará: Decano de prueba · decano@example.test')"), true)
    const certificate = join(profile, 'decano.pfx'); await writeFile(certificate, 'Archivo simulado de interfaz; la criptografía se prueba por HTTP aparte')
    await file('.document-signature input[type=file]', certificate)
    await fill('.document-signature input[autocomplete="off"]', 'TestCertificate!')
    await fill('.document-signature input[autocomplete="current-password"]', 'WrongAccount!')
    await evaluate("document.querySelector('button[aria-label=\"Mostrar contraseña de acceso al sistema\"]').click()")
    assert.equal(await evaluate("document.querySelector('.document-signature input[name=current_password]').type"), 'text')
    await evaluate("document.querySelector('.document-signature form').requestSubmit()")
    await until("document.querySelector('.document-signature .field-error')?.textContent.includes('contraseña de acceso al sistema')")
    assert.equal(await evaluate("Boolean(document.querySelector('.document-signature form'))"), true)
    assert.equal(await evaluate("document.querySelector('.document-signature input[name=current_password]').value"), '')
    assert.equal(await evaluate("document.querySelector('.document-signature input[name=certificado_password]').value"), '')
    assert.equal(await evaluate("document.querySelector('.document-signature input[type=file]').files.length"), 0)
    await file('.document-signature input[type=file]', certificate)
    await fill('.document-signature input[autocomplete="off"]', 'TestCertificate!')
    await fill('.document-signature input[autocomplete="current-password"]', 'LocalAccount!')
    await evaluate("document.querySelector('.document-signature form').requestSubmit()")
    await until("window.__signed && document.body.textContent.includes('Resolución firmada')")
    assert.deepEqual(await evaluate('window.__form'), {challenge:'dean-version-2',file:'decano.pfx',confirmar:'1'})
    assert.equal(await evaluate("document.querySelector('.document-signature input[type=password]')"), null)
  })
})

for (const changed of [false, true]) test(changed ? 'la renovación detiene la firma cuando cambió la versión revisada' : 'la firma renueva una autorización vencida antes de enviar el certificado', { timeout: 60000 }, async () => {
  await withBrowser(`
    window.__authorizations=0;window.__uploads=0;window.__signed=false;const original=window.fetch.bind(window);
    window.fetch=async(url,options={})=>{const path=new URL(typeof url==='string'?url:url.url,location.origin).pathname.split('/api/v1')[1];if(!path)return original(url,options);
      if(path.endsWith('/pdf'))return new Response('%PDF-1.4 preview',{headers:{'Content-Type':'application/pdf'}});
      if(path==='/me')return Response.json({user:{id:8,nombres_completos:'Decano de prueba',roles:['decano'],cuenta_activa:true}});
      if(path==='/decanato/solicitudes/40')return Response.json({data:{id:2,solicitud_id:40,estado:window.__signed?'resolucion_firmada':'resolucion_enviada',solicitud:{estudiante:{nombres_completos:'Estudiante de prueba'},carrera:{nombre:'Software'}}},documentos:[{id:52,tipo:'resolucion',version:2,plantilla_id:4,firmado:window.__signed,pdf_disponible:true,contenido:{numero:'RES-TEST',plantilla_provisional:false}}],decanos:[],eventos:[],firma_disponible:true});
      if(path==='/document-signatures/52/challenge'){window.__authorizations++;return Response.json({challenge:window.__authorizations===1?'expired-token':'fresh-token',expires_in:300,documento:52,version:${changed ? 'window.__authorizations===1?2:3' : '2'}})}
      if(path==='/document-signatures/52'&&options.method==='POST'){window.__uploads++;window.__token=options.body.get('challenge');window.__signed=window.__token==='fresh-token';return Response.json({message:'Firma verificada'})}
      return Response.json({data:[],sin_leer:0});
    };
  `, 'decanato/40', async ({ until, evaluate, fill, file, profile }) => {
    await until("Array.from(document.querySelectorAll('button')).some(b=>b.textContent.includes('Previsualizar resoluci'))")
    await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent.includes('Previsualizar resoluci')).click()")
    await until("Array.from(document.querySelectorAll('button')).some(b=>b.textContent==='Firmar electrónicamente')")
    await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent==='Firmar electrónicamente').click()")
    await until("document.querySelector('.document-signature input[type=file]')")
    const certificate = join(profile, 'prueba.p12'); await writeFile(certificate, 'Certificado simulado exclusivo de interfaz')
    await file('.document-signature input[type=file]', certificate)
    await fill('.document-signature input[name=certificado_password]', 'TestCertificate!')
    await fill('.document-signature input[name=current_password]', 'TestAccount!')
    await evaluate('(()=>{const realNow=Date.now;Date.now=()=>realNow()+301000})()')
    await evaluate("document.querySelector('.document-signature form').requestSubmit()")
    if (changed) {
      await until("document.body.textContent.includes('El documento cambió. Revisa la nueva versión antes de firmar.')")
      assert.equal(await evaluate('window.__uploads'), 0)
      assert.equal(await evaluate("document.querySelector('.document-signature input[type=file]')"), null)
    } else {
      await until('window.__signed')
      assert.equal(await evaluate('window.__uploads'), 1)
      assert.equal(await evaluate('window.__token'), 'fresh-token')
    }
    assert.equal(await evaluate('window.__authorizations'), 2)
  })
})

test('la creación sin correo muestra advertencia y permite reenviar la invitación sin duplicar al coordinador', { timeout: 60000 }, async () => {
  await withBrowser(`
    window.__created=false;window.__resends=0;window.__successes=0;
    window.addEventListener('ueb:success',()=>window.__successes++);
    const original=window.fetch.bind(window);
    const warning='Usuario registrado, pero no se pudo enviar el enlace de acceso. Revise el correo configurado y reenvíe la invitación.';
    const user={id:20,nombres:'Ana',apellidos:'Pérez',nombres_completos:'Ana Pérez',email:'ana@ueb.edu.ec',cedula:'ACTIV099',tipo_identificacion:'pasaporte',numero_celular:'0991234567',roles:['coordinador'],cuenta_activa:true,must_change_password:true,password_temporal:true,creador:{id:3,nombres_completos:'Administradora'},carreras:[{id:1,nombre:'Software'}],created_at:'2026-10-26T12:00:00Z'};
    window.fetch=async(url,options={})=>{
      const path=new URL(typeof url==='string'?url:url.url,location.origin).pathname.split('/api/v1')[1];if(!path)return original(url,options);
      if(path==='/me')return Response.json({user:{id:3,nombres_completos:'Administradora',roles:['administrador'],cuenta_activa:true}});
      if(path==='/roles')return Response.json({data:[{id:2,nombre:'coordinador'}]});
      if(path==='/admin/catalogs')return Response.json({data:{carreras:[{id:1,nombre:'Software',activa:true,facultad_id:1,facultad:'Ingeniería',modalidades:[]}],facultades:[{id:1,nombre:'Ingeniería',activa:true}]}});
      if(path==='/admin/users'){
        if(options.method==='POST'){window.__created=true;return Response.json({data:user,message:warning,credentials_email_sent:false},{status:201})}
        return Response.json({data:window.__created?[user]:[],meta:{current_page:1,last_page:1,total:window.__created?1:0}});
      }
      if(path==='/admin/users/20/credentials'){window.__resends++;return Response.json({credentials_email_sent:window.__resends>1,message:window.__resends>1?'Enlace temporal para establecer contraseña reenviado.':'La cuenta se conserva, pero no se pudo enviar el enlace para establecer contraseña.'})}
      return Response.json({data:[],sin_leer:0});
    };
  `, 'usuarios', async ({ until, fill, evaluate }) => {
    await until("Array.from(document.querySelectorAll('button')).some(b=>b.textContent.includes('Nuevo usuario'))")
    await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent.includes('Nuevo usuario')).click()")
    await until("document.querySelector('form.admin-user-form')")
    await fill('input[autocomplete="given-name"]', 'Ana')
    await fill('input[autocomplete="family-name"]', 'Pérez')
    await fill('form.admin-user-form select:has(option[value="pasaporte"])', 'pasaporte')
    await fill('input[pattern="[A-Z0-9]{5,20}"]', 'ACTIV099')
    await fill('form.admin-user-form input[type="email"]', 'ana@ueb.edu.ec')
    await fill('form.admin-user-form input[pattern="[0-9]{10}"]', '0991234567')
    await fill('form.admin-user-form select:has(option[value="2"])', '2')
    await fill('select[aria-label="Facultad de las carreras a asignar"]','1')
    await until("document.querySelector('.admin-career-option input[type=checkbox]')")
    await evaluate("document.querySelector('.admin-career-option input[type=checkbox]').click()")
    await evaluate("document.querySelector('form.admin-user-form').requestSubmit()")
    await until("document.querySelector('.confirm-banner[role=status]')?.textContent.includes('Usuario registrado') && document.querySelectorAll('table tbody tr').length===1")
    assert.equal(await evaluate('window.__successes'), 0)
    assert.equal(await evaluate("document.querySelector('.api-success')"), null)
    assert.equal(await evaluate("document.body.textContent.includes('Pendiente de establecer contraseña')"), true)
    for (let attempt=1;attempt<=2;attempt++) {
      await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent==='Reenviar invitación').click()")
      await until("document.body.textContent.includes('Se invalidarán los enlaces y sesiones anteriores')")
      assert.equal(await evaluate('window.__resends'), attempt-1)
      await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent==='Confirmar reenvío').click()")
      await until(`window.__resends===${attempt} && !Array.from(document.querySelectorAll('button')).some(b=>b.textContent==='Confirmar reenvío')`)
      if(attempt===1){
        assert.equal(await evaluate('window.__successes'), 0)
        assert.equal(await evaluate("document.querySelector('.confirm-banner[role=status]')?.textContent.includes('La cuenta se conserva')"), true)
      }
    }
    await until("document.querySelector('.api-success')?.textContent.includes('reenviado')")
    assert.equal(await evaluate("document.querySelectorAll('table tbody tr').length"), 1)
    assert.equal(await evaluate("document.querySelector('.confirm-banner[role=status]')"), null)
  })
})

test('Reconocimiento muestra ciclos configurados y permite continuar el expediente existente', { timeout: 60000 }, async () => {
  await withBrowser(`
    const original=window.fetch.bind(window);
    window.fetch=async(url,options={})=>{
      const parsed=new URL(typeof url==='string'?url:url.url,location.origin);const path=parsed.pathname.split('/api/v1')[1];if(!path)return original(url,options);
      if(path==='/me')return Response.json({user:{id:4,nombres_completos:'Coordinador de prueba',roles:['coordinador'],cuenta_activa:true}});
      if(path==='/coordinator/student-register/catalog')return Response.json({data:{carreras:[{id:1,nombre:'Software',numero_ciclos:8}]}});
      if(path==='/coordinator/student-register'){window.__cycle=parsed.searchParams.get('ciclo');return Response.json({data:[{id:5,nombres:'Ana',apellidos:'Pérez',cedula:'PASSPORT001',carrera:{nombre:'Software'},reconocimiento_activo_id:40}],current_page:1,last_page:1,total:1})}
      return Response.json({data:[],sin_leer:0,meta:{current_page:1,last_page:1,total:0}});
    };
  `, 'reconocimiento', async ({ until, evaluate }) => {
    await until("document.querySelector('button[data-cycle=\"8\"]') && !document.querySelector('button[data-cycle=\"9\"]')")
    await evaluate("document.querySelector('button[data-cycle=\"4\"]').click()")
    await until("document.body.textContent.includes('Ana') && document.body.textContent.includes('Continuar reconocimiento') && document.querySelector('button[data-cycle=\"4\"]').getAttribute('aria-pressed')==='true'")
    assert.equal(await evaluate('window.__cycle'), '4')
    assert.equal(await evaluate("Array.from(document.querySelectorAll('a')).find(a=>a.textContent==='Continuar reconocimiento').getAttribute('href')"), '#/solicitudes/40')
  })
})

test('administrador carga, previsualiza y confirma una plantilla institucional', { timeout: 60000 }, async () => {
  await withBrowser(`
    window.__uploaded=false;window.__approved=false;
    const original=window.fetch.bind(window);
    window.fetch=async(url,options={})=>{
      const path=new URL(typeof url==='string'?url:url.url,location.origin).pathname.split('/api/v1')[1];if(!path)return original(url,options);
      if(path==='/me')return Response.json({user:{id:1,nombres_completos:'Administradora de prueba',roles:['administrador'],cuenta_activa:true}});
      if(path==='/admin/catalogs')return Response.json({data:{carreras:[{id:1,nombre:'Software',activa:true}],facultades:[],modalidades:[]}});
      if(path==='/admin/institutional-templates'){
        if(options.method==='POST'){window.__uploaded=options.body.get('archivo').name==='modelo.docx';window.__career=options.body.get('carrera_id');return Response.json({data:{id:9}},{status:201})}
        return Response.json({data:window.__uploaded?[{id:9,nombre:'Informe de Software',carrera_id:1,tipo:'informe',tramite:'homologacion',version:1,validado_at:window.__approved?'2026-10-26T15:00:00Z':null,variables:['estudiante','cedula','carrera','conclusiones']}]:[],variables:['estudiante','cedula','carrera','conclusiones'],columnas_comparativa:['fila','origen','destino']});
      }
      if(path.endsWith('/preview'))return new Response('%PDF-1.4 interfaz de prueba',{headers:{'Content-Type':'application/pdf'}});
      if(path.endsWith('/approve')){window.__approvalBody=JSON.parse(options.body);window.__approved=true;return Response.json({success:true})}
      return Response.json({data:[],sin_leer:0});
    };
  `, 'plantillas', async ({ until, fill, evaluate, file, profile }) => {
    await until("document.body.textContent.includes('Plantillas institucionales') && document.querySelector('input[type=file]')")
    await fill('input[maxlength="150"]', 'Informe de Software')
    await fill('form select', '1')
    const document = join(profile, 'modelo.docx'); await writeFile(document, 'DOCX simulado para verificar la interfaz')
    await file('input[type=file]', document)
    await evaluate("document.querySelector('form').requestSubmit()")
    await until('window.__uploaded && document.querySelectorAll("table tbody tr").length===1')
    assert.equal(await evaluate('window.__career'), '1')
    await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent.trim()==='Previsualizar').click()")
    await until("document.querySelector('iframe')?.src.startsWith('blob:')")
    await fill('input[minlength="5"]', 'Autorización institucional de prueba')
    await evaluate("document.querySelector('input[minlength=\"5\"]').closest('form').requestSubmit()")
    assert.equal(await evaluate('window.__approved'), false)
    await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent.includes('Confirmar validación institucional')).click()")
    await until('window.__approved')
    assert.equal(await evaluate('window.__approvalBody.confirmar'), true)
  })
})

test('coordinador previsualiza el informe generado y firma sin elegir plantilla ni editar textos', { timeout: 60000 }, async () => {
  await withBrowser(`
    window.__version=1;window.__signed=false;
    const original=window.fetch.bind(window);
    const document=()=>({id:50+window.__version,tipo:'informe',version:window.__version,plantilla_id:1,contenido:{conclusiones:'Conclusiones anteriores'},firmado:window.__signed,firma_verificada_at:window.__signed?'2026-10-26T15:00:00Z':null});
    window.fetch=async(url,options={})=>{
      const path=new URL(typeof url==='string'?url:url.url,location.origin).pathname.split('/api/v1')[1];if(!path)return original(url,options);
      if(path==='/me')return Response.json({user:{id:4,nombres_completos:'Coordinador de prueba',roles:['coordinador'],cuenta_activa:true}});
      if(path==='/coordinator/solicitudes/40')return Response.json({data:{id:40,estudiante:{id:5,nombres_completos:'Ana Pérez',cedula:'PASSPORT001'},carrera:{id:1,nombre:'Software'},tramite:{id:1,tipo_tramite:{nombre:'reconocimiento'},tipo_proceso:{nombre:'malla_a_malla'}},estado_actual:{nombre:'revisado'},resultado:{conclusion_general:'parcial',total_creditos_reconocidos:4,informe_tecnico_disponible:false},historial_estados:[],created_at:'2026-10-26T12:00:00Z'}});
      if(path==='/coordinator/solicitudes/40/academic-documents'){
        if(options.method==='POST'){window.__draft=JSON.parse(options.body);window.__version++;return Response.json({data:document()},{status:201})}
        return Response.json({data:[document()],plantillas:[{id:1,nombre:'Informe autorizado',version:3}],formatos_v:[],editable:true,firma_disponible:true});
      }
      if(path.endsWith('/challenge'))return Response.json({challenge:'challenge-test',expires_in:300,documento:50+window.__version,version:window.__version});
      if(path.startsWith('/document-signatures/')&&options.method==='POST'){window.__signature={challenge:options.body.get('challenge'),confirmar:options.body.get('confirmar'),certificate:options.body.get('certificado').name};window.__signed=true;return Response.json({success:true})}
      if(path.endsWith('/pdf'))return new Response('%PDF-1.4 vista previa de interfaz',{headers:{'Content-Type':'application/pdf'}});
      return Response.json({data:[],sin_leer:0,meta:{current_page:1,last_page:1,total:0}});
    };
  `, 'solicitudes/40', async ({ until, evaluate, fill, file, profile }) => {
    await until("document.querySelector('.technical-report-review')")
    assert.equal(await evaluate("document.body.textContent.includes('Revisión de requisitos')"), false)
    assert.equal(await evaluate("document.querySelectorAll('.technical-report-review select,.technical-report-review textarea,.technical-report-review form').length"),0)
    assert.equal(await evaluate("document.querySelector('.technical-report-review .document-signature')"),null)
    await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent==='Previsualizar informe').click()")
    await until("document.querySelector('iframe[title=\"Vista previa del informe técnico\"]')")
    assert.equal(await evaluate('window.__version'), 1)
    assert.equal(await evaluate('window.__draft'),undefined)
    await until("Array.from(document.querySelectorAll('button')).some(b=>b.textContent==='Firmar electrónicamente')")
    await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent==='Firmar electrónicamente').click()")
    await until("document.querySelector('.document-signature input[type=file]')")
    const certificate = join(profile, 'prueba.p12'); await writeFile(certificate, 'Certificado simulado exclusivo de la prueba de interfaz')
    await file('.document-signature input[type=file]', certificate)
    await fill('.document-signature input[autocomplete="off"]', 'TestCertificate!')
    await fill('.document-signature input[autocomplete="current-password"]', 'TestAccount!')
    await evaluate("document.querySelector('.document-signature form').requestSubmit()")
    await until('window.__signed')
    assert.deepEqual(await evaluate('window.__signature'), { challenge: 'challenge-test', confirmar: '1', certificate: 'prueba.p12' })
  })
})
