import { test } from 'node:test'
import assert from 'node:assert/strict'
import { access, mkdtemp, readFile, rm, writeFile } from 'node:fs/promises'
import { spawn } from 'node:child_process'
import { tmpdir } from 'node:os'
import { dirname, join, resolve } from 'node:path'
import { once } from 'node:events'

const pause = ms => new Promise(resolve => setTimeout(resolve, ms))

// Probar la interfaz compilada con API simulada sin modificar cuentas ni datos reales.
test('secretaria recibe, remite y cierra; administrador importa CSV', { timeout: 60000 }, async () => {
  const base = process.env.UEB_TEST_FRONTEND_URL ?? 'http://localhost:3000'
  const binaries = [process.env.CHROME_BIN, 'C:/Program Files/Google/Chrome/Application/chrome.exe', 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe'].filter(Boolean)
  let executable
  for (const path of binaries) {
    if (await access(path).then(() => true, () => false)) { executable = path; break }
  }
  assert.ok(executable, 'Instala Chrome/Edge o indica CHROME_BIN para esta prueba de navegador.')
  const profile = await mkdtemp(join(tmpdir(), 'ueb-ui-'))
  const browser = spawn(executable, ['--headless=new', '--disable-gpu', '--no-first-run', '--no-default-browser-check', '--remote-debugging-port=0', `--user-data-dir=${profile}`, 'about:blank'], { windowsHide: true, stdio: 'ignore' })
  let socket
  try {
    let port
    for (let i = 0; i < 100; i++) {
      port = await readFile(join(profile, 'DevToolsActivePort'), 'utf8').then(value => value.split('\n')[0], () => null)
      if (port) break
      await pause(100)
    }
    assert.ok(port, 'El navegador no inició su conexión de pruebas.')
    const targets = await fetch(`http://127.0.0.1:${port}/json/list`).then(response => response.json())
    socket = new WebSocket(targets.find(target => target.type === 'page').webSocketDebuggerUrl)
    await new Promise((resolve, reject) => { socket.onopen = resolve; socket.onerror = reject })
    let id = 0
    const waiting = new Map()
    socket.onmessage = event => {
      const response = JSON.parse(event.data)
      const pending = waiting.get(response.id)
      if (!pending) return
      waiting.delete(response.id)
      clearTimeout(pending.timer)
      if (response.error) pending.reject(new Error(response.error.message))
      else pending.resolve(response.result)
    }
    const send = (method, params = {}) => new Promise((resolve, reject) => {
      const request = ++id
      const timer = setTimeout(() => { waiting.delete(request); reject(new Error(`Sin respuesta: ${method}`)) }, 10000)
      waiting.set(request, { resolve, reject, timer })
      socket.send(JSON.stringify({ id: request, method, params }))
    })
    const evaluate = async expression => {
      const result = await send('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true })
      if (result.exceptionDetails) throw new Error(result.exceptionDetails.text)
      return result.result.value
    }
    const until = async expression => {
      for (let i = 0; i < 100; i++) {
        if (await evaluate(`Boolean(${expression})`)) return
        await pause(100)
      }
      throw new Error(`La interfaz no mostró el estado esperado: ${expression}. Pantalla: ${await evaluate('document.body.innerText.slice(0, 1000)')}`)
    }


    await send('Page.enable')
    await send('Page.addScriptToEvaluateOnNewDocument', {source: `
      if(location.origin === ${JSON.stringify(new URL(base).origin)}) {
        sessionStorage.setItem('ueb_token','test-secretary');
        const admin=new URL(location.href).searchParams.has('admin');
        const dean=new URL(location.href).searchParams.has('dean');
        window.__stage=new URL(location.href).searchParams.has('ready')?'pendiente_entrega':'en_recepcion';
        window.__received=false;
        const original=window.fetch.bind(window);
        const student={id:1,nombres:'Ana',apellidos:'Perez',cedula:'AB12345',email:'ana@example.test',carrera_id:1};
        const row={fila:2,estado:'nuevo',errores:[],datos:student};
        window.fetch=async(url,options={})=>{
          const path=new URL(typeof url==='string'?url:url.url,location.origin).pathname.split('/api/v1')[1];
          if(!path)return original(url,options);
          const paged=data=>({data,current_page:1,last_page:1,total:data.length});
          if(path==='/me')return Response.json({user:{id:3,nombres_completos:'Secretaria Prueba',roles:[admin?'administrador':dean?'decano':'secretaria'],cuenta_activa:true,email:'secretaria@example.test'}});
          if(path==='/decanato/solicitudes/40/documentos/2/pdf')return new Response('%PDF-1.4\\nprueba de vista previa',{headers:{'Content-Type':'application/pdf'}});
          if(path==='/decanato/solicitudes/40/devolver'){window.__returned=JSON.parse(options.body);return Response.json({success:true})}
          if(path==='/decanato/solicitudes/40')return Response.json({data:{id:1,solicitud_id:40,estado:window.__returned?'resolucion_devuelta':'resolucion_enviada',solicitud:{estudiante:{nombres_completos:'Ana Perez',cedula:'AB12345'},carrera:{nombre:'Software'}}},documentos:[{id:2,tipo:'resolucion',version:1,firmado:false,pdf_disponible:true,firma_verificada_at:null}],decanos:[],eventos:[],firma_disponible:false});
          if(path==='/admin/catalogs')return Response.json({data:{carreras:[{id:1,nombre:'Software',activa:true}]}});
          if(path==='/admin/student-register')return Response.json(paged([]));
          if(path==='/admin/student-imports/preview'){window.__csv=options.body.get('archivo').name;return Response.json({data:{id:1,filas:[row],confirmado_at:null}})}
          if(path==='/admin/student-imports/1/confirm'){window.__confirmed=true;return Response.json({data:{id:1,filas:[row],confirmado_at:'2026-10-22',resultado:{creados:1,existentes:0,errores:0}}})}
          if(path==='/secretary/catalog')return Response.json({data:{facultades:[{id:1,nombre:'Ingenieria'}],carreras:[{id:1,nombre:'Software',facultad_id:1,modalidades:[{id:1,nombre:'Presencial',activa:true}]}],coordinaciones:[{id:1,carrera_id:1,coordinador:'Coordinador Prueba'}],tramites:[{id:1,tipo_tramite:'homologacion',tipo_proceso:'carreras_facultad'}],carreras_origen:[{id:1,nombre:'Software'}]}});
          if(path==='/secretary/students')return Response.json(paged([student]));
          if(path==='/secretary/solicitudes' && options.method==='POST'){window.__created=JSON.parse(options.body);return Response.json({data:{id:40}})}
          if(path==='/secretary/solicitudes')return Response.json(paged([]));
          if(path==='/secretary/solicitudes/40/documents/receive-all'||path==='/secretary/solicitudes/40/documents/1/receive'){window.__received=true;return Response.json({success:true})}
          if(path==='/secretary/solicitudes/40/remit'){window.__stage='en_revision';return Response.json({success:true})}
          if(path==='/secretary/solicitudes/40/close'){window.__closed=JSON.parse(options.body);window.__stage='cerrado';return Response.json({success:true})}
          if(path==='/secretary/solicitudes/40')return Response.json({data:{id:40,secretaria_id:3,estudiante:{nombres_completos:'Ana Perez',cedula:'AB12345'},carrera:{nombre:'Software'},coordinador:{nombres_completos:'Coordinador Prueba'},estado_actual:{nombre:window.__stage},documentos:[{id:1,documento_requerido:{nombre_documento:'Documento de identidad'},estado:{nombre:window.__received?'presentado':'pendiente'},recibido_at:window.__received?'2026-10-22T12:00:00Z':null,validez:false,observaciones:[]}],resultado:window.__stage==='pendiente_entrega'||window.__stage==='cerrado'?{informe_tecnico_disponible:true}:null,resolucion:null,historial_estados:[]},movimientos:[]});
          return Response.json({data:[]});
        };
      }
    `})
    await send('Emulation.setDeviceMetricsOverride',{width:390,height:1000,deviceScaleFactor:1,mobile:true})
    await send('Page.navigate',{url:`${base}/#/estudiantes`})
    await until("document.querySelector('select[aria-label=\"Facultad del estudiante\"]')")
    await evaluate("(()=>{const input=document.querySelector('select[aria-label=\"Facultad del estudiante\"]');input.value='1';input.dispatchEvent(new Event('change',{bubbles:true}))})()")
    await until("document.body.textContent.includes('Ana Perez')")
    await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent.includes('Iniciar trámite')).click()")
    await until("document.querySelector('.secretary-start-form')")
    const setSelect=async(label,value)=>evaluate(`(()=>{const label=Array.from(document.querySelectorAll('label')).find(l=>l.textContent.includes(${JSON.stringify(label)}));const input=label?.querySelector('select')??label?.parentElement.querySelector('select');input.value=${JSON.stringify(value)};input.dispatchEvent(new Event('change',{bubbles:true}))})()`)
    await setSelect('Coordinador responsable','1')
    await setSelect('Modalidad de destino','1')
    assert.equal(await evaluate("document.body.textContent.includes('Procedencia de los estudios')"),false)
    await setSelect('Ciclo o semestre cursado','1')
    await setSelect('Carrera de origen en la UEB','1')
    await evaluate("document.querySelector('form.form-grid').requestSubmit()")
    await until("location.hash==='#/solicitudes/40' && document.body.textContent.includes('Recepción de documentos físicos')")
    assert.equal(await evaluate('window.__created.registro_id'),1)
    assert.equal(await evaluate('window.__created.procedencia'),'interna')
    await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent.includes('Recibir todos')).click()")
    assert.equal(await evaluate('window.__received'),false,'Recibir todos requiere confirmación')
    await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent.includes('Confirmar recepción de todos')).click()")
    await until("document.body.textContent.includes('Recibido el')")
    assert.equal(await evaluate("document.body.textContent.includes('Validar documento')"),false)
    assert.equal(await evaluate("document.documentElement.scrollWidth<=innerWidth"),true)
    await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent.includes('Remitir expediente')).click()")
    await until("document.body.textContent.includes('En revisión')")
    assert.equal(await evaluate('window.__received'),true)
    await send('Page.navigate',{url:`${base}/?ready=1#/solicitudes/40`})
    await until("document.body.textContent.includes('Registrar entrega y cerrar el trámite')")
    await evaluate(`(()=>{const setter=Object.getOwnPropertyDescriptor(HTMLInputElement.prototype,'value').set;const ref=document.querySelector('input[placeholder^="Ej.:"]');setter.call(ref,'ACTA-123');ref.dispatchEvent(new Event('input',{bubbles:true}));const note=document.querySelector('textarea');Object.getOwnPropertyDescriptor(HTMLTextAreaElement.prototype,'value').set.call(note,'Entregado personalmente con acuse.');note.dispatchEvent(new Event('input',{bubbles:true}));})()`)
    await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent.includes('Revisar cierre administrativo')).click()")
    await until("document.body.textContent.includes('Confirmar entrega y cerrar')")
    await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent.includes('Confirmar entrega y cerrar')).click()")
    await until("document.body.textContent.includes('Cerrado administrativamente')")
    assert.equal(await evaluate('window.__closed.referencia'),'ACTA-123')
    await send('Emulation.setDeviceMetricsOverride',{width:1440,height:1000,deviceScaleFactor:1,mobile:false})
    await send('Page.navigate',{url:`${base}/?admin=1#/importar-estudiantes`})
    await until("document.querySelector('input[type=file]')")
    const csv=join(profile,'estudiantes.csv');await writeFile(csv,'tipo_identificacion,cedula,nombres,apellidos,email,numero_celular,carrera\npasaporte,AB12345,Ana,Perez,ana@example.test,,Software\n')
    const dom=await send('DOM.getDocument');const input=await send('DOM.querySelector',{nodeId:dom.root.nodeId,selector:'input[type=file]'})
    await send('DOM.setFileInputFiles',{nodeId:input.nodeId,files:[csv]})
    await evaluate("document.querySelector('form.form-grid').requestSubmit()")
    await until("document.body.textContent.includes('Confirmar importación de 1 filas válidas')")
    await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent.includes('Confirmar importación')).click()")
    await until("document.body.textContent.includes('Resultado:')")
    assert.equal(await evaluate('window.__confirmed'),true)
    assert.equal(await evaluate('window.__csv'),'estudiantes.csv')
    await send('Page.navigate',{url:`${base}/?dean=1#/decanato/40`})
    await until("document.body.textContent.includes('Revisión del Decano')")
    assert.equal(await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent.includes('plantilla validada para firmar')).disabled"),true)
    await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent.includes('Previsualizar PDF')).click()")
    await until("document.querySelector('iframe')?.src.startsWith('blob:')")
    await evaluate("(()=>{const input=document.querySelector('textarea');Object.getOwnPropertyDescriptor(HTMLTextAreaElement.prototype,'value').set.call(input,'Corregir el número de resolución.');input.dispatchEvent(new Event('input',{bubbles:true}))})()")
    await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent.includes('Revisar devolución')).click()")
    assert.equal(await evaluate('Boolean(window.__returned)'),false,'Devolver requiere confirmación explícita')
    await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent.includes('Confirmar operación')).click()")
    await until("document.body.textContent.includes('Devuelto para corrección')")
    assert.equal(await evaluate('window.__returned.motivo'),'Corregir el número de resolución.')

  } finally {
    socket?.close()
    if (browser.exitCode === null && browser.signalCode === null) {
      const stopped = once(browser, 'exit').catch(() => {})
      browser.kill()
      await stopped
    }
    assert.equal(dirname(resolve(profile)), resolve(tmpdir()), 'El perfil temporal debe estar dentro del directorio temporal')
    await rm(profile, { recursive: true, force: true, maxRetries: 10, retryDelay: 100 })
  }
})
