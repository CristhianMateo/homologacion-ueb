import { test } from 'node:test'
import assert from 'node:assert/strict'
import { access, mkdir, mkdtemp, readFile, rm, writeFile } from 'node:fs/promises'
import { spawn } from 'node:child_process'
import { tmpdir } from 'node:os'
import { dirname, join, resolve } from 'node:path'
import { once } from 'node:events'

const pause = ms => new Promise(resolve => setTimeout(resolve, ms))

// Probar la interfaz compilada con API simulada sin modificar cuentas ni datos reales.
test('coordinador confirma documentos, sigue pasos de análisis e importa asignaturas CSV', { timeout: 60000 }, async () => {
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
        sessionStorage.setItem('ueb_token','coordinator-test');
        window.__stage='en_revision';window.__rows=[];window.__confirmed=false;
        const original=window.fetch.bind(window);
        const origin={id:1,nombre:'Malla origen',tipo:'origen',activa:true,estudiante:{nombres_completos:'Sofia'},asignaturas:[{id:11,codigo_asignatura:'ORI-1',nombre_asignatura:'Programacion',numero_creditos:4,nivel_ciclo:'primero'}]};
        const destination={id:2,nombre:'Malla UEB',tipo:'institucional',activa:true,carrera:{id:1,nombre:'Software'},asignaturas:[{id:21,codigo_asignatura:'UEB-1',nombre_asignatura:'Programacion UEB',numero_creditos:4,nivel_ciclo:'primero'}]};
        const result=()=>({conclusion_general:'total',total_creditos_reconocidos:4,total_creditos_destino:4,porcentaje_cobertura:100,informe_tecnico_disponible:window.__stage==='pendiente_entrega'});
        const ref=(a,m)=>({id:a.id,codigo:a.codigo_asignatura,nombre:a.nombre_asignatura,creditos:4,nivel_ciclo:'primero',malla:{id:m.id,nombre:m.nombre}});
        window.fetch=async(url,options={})=>{
          const parsed=new URL(typeof url==='string'?url:url.url,location.origin);const path=parsed.pathname.split('/api/v1')[1];if(!path)return original(url,options);
          if(path==='/me')return Response.json({user:{id:4,nombres_completos:'Coordinador Prueba',roles:['coordinador'],cuenta_activa:true}});
          if(path==='/coordinator/catalogo')return Response.json({data:{carreras:[{id:1,nombre:'Software',activa:true,modalidades:[{id:1,nombre:'Presencial',activa:true}]}],carreras_origen:[],universidad_interna:'UEB',tramites:[{id:1,tipo_tramite:'homologacion',tipo_proceso:'otra_universidad'}]}});
          if(path==='/coordinator/student-register')return Response.json({data:[{id:5,nombres:'Sofia',apellidos:'Prueba',cedula:'ABC123',email:'sofia@example.test',carrera_id:1,ciclo_academico:1}],current_page:1,last_page:1,total:1});
          if(path==='/coordinator/student-register/catalog')return Response.json({data:{carreras:[{id:1,nombre:'Software',modalidades:[{id:1,nombre:'Presencial',activa:true}]}],coordinaciones:[{id:1,carrera_id:1,coordinador:'Coordinador Prueba'}],carreras_origen:[{id:1,nombre:'Software'}],tramites:[{id:1,tipo_tramite:'reconocimiento',tipo_proceso:'malla_a_malla'}]}});
          if(path==='/coordinator/student-register/solicitudes'){window.__recognition=JSON.parse(options.body);window.__stage='en_proceso';return Response.json({data:{id:40}});}
          if(path==='/coordinator/students')return Response.json({data:[],meta:{current_page:1,last_page:1,total:0}});
          if(path==='/coordinator/curricula')return Response.json({data:parsed.searchParams.get('tipo')==='origen'?[]:[destination],meta:{current_page:1,last_page:1,total:1}});
          if(path==='/coordinator/solicitudes/40/origin-curricula')return Response.json({data:[{...origin,tipo:'institucional'}]});
          if(path==='/coordinator/curricula/2')return Response.json({data:destination});
          if(path==='/coordinator/curricula/2/subjects/import'){const confirm=options.body.get('confirmar')==='1';window.__confirmed=confirm;return Response.json({data:{filas:[{fila:2,codigo:'CSV-1',nombre:'Nueva asignatura',estado:'nuevo',detalle:'Datos validos'}],nuevos:1,existentes:0,errores:0,confirmado:confirm},message:confirm?'Asignaturas importadas correctamente.':'Archivo validado.'})}
          if(path==='/coordinator/solicitudes/40/documents/checklist'){window.__validated=true;window.__stage='en_proceso';return Response.json({success:true})}
          if(path==='/coordinator/solicitudes/40/documents')return Response.json({data:[{id:1,requisito:{nombre:'Documento de identidad'},estado:window.__validated?'aprobado':'presentado',obligatorio:true,recibido_at:'2026-10-23T05:00:00Z'}]});
          if(path==='/coordinator/solicitudes/40/comparisons'){
            if(options.method==='POST'){window.__saved=JSON.parse(options.body);window.__rows=[{id:1,asignatura_origen:ref(origin.asignaturas[0],origin),asignaturas_origen:[ref(origin.asignaturas[0],origin)],asignatura_destino:ref(destination.asignaturas[0],destination),porcentaje_coincidencia:90,observacion:'Prueba'}]}
            return Response.json({data:window.__rows});
          }
          if(path==='/coordinator/solicitudes/40/compare-curricula'){window.__finished=true;window.__stage='revisado';return Response.json({success:true})}
          if(path==='/coordinator/solicitudes/40/technical-report/preparation')return Response.json({data:{disponible:true,editable:!window.__reportBody,modelo:'Modelo de prueba',revision:null,version_base:null,automaticos:{Estudiante:'Sofia'},campos:[{key:'numero_oficio',label:'Número de oficio',group:'Oficio',type:'text'}],comparaciones:[],datos:{numero_oficio:'',calificaciones:{}}}});
          if(path==='/coordinator/solicitudes/40/technical-report/preview')return Response.json({data:{vista_previa:'preview-token',pdf_base64:btoa('%PDF-1.4\\n%%EOF')}});
          if(path==='/coordinator/solicitudes/40/technical-report'){window.__reportBody=JSON.parse(options.body);window.__stage='pendiente_entrega';return Response.json({success:true})}
          if(path==='/coordinator/solicitudes/40/academic-documents')return Response.json({data:window.__reportBody?[{id:9,tipo:'informe',version:1,firmado:false}]:[],firma_disponible:true});
          if(path==='/coordinator/solicitudes/40')return Response.json({data:{id:40,secretaria_id:3,procedencia_origen:'interna',carrera_origen:'Software',estudiante:{id:5,nombres_completos:'Sofia Prueba'},carrera:{id:1,nombre:'Software'},estado_actual:{nombre:window.__stage},historial_estados:[{id:1,estado:{nombre:'en_recepcion'},observacion:'Solicitud recibida y pendiente de revision',created_at:'2026-10-23T05:00:00Z'}],resultado:window.__rows.length?result():null,created_at:'2026-10-23T05:00:00Z'}});
          return Response.json({data:[],meta:{current_page:1,last_page:1,total:0}});
        };
      }
    `})
    const click=label=>evaluate(`Array.from(document.querySelectorAll('button')).find(b=>b.textContent.trim()===${JSON.stringify(label)})?.click()`)
    const setSelect=async(label,value)=>evaluate(`(()=>{const input=Array.from(document.querySelectorAll('label.field')).find(l=>l.textContent.includes(${JSON.stringify(label)})).querySelector('select');input.value=${JSON.stringify(value)};input.dispatchEvent(new Event('change',{bubbles:true}));})()`)
    await send('Emulation.setDeviceMetricsOverride',{width:390,height:1000,deviceScaleFactor:1,mobile:true})
    await send('Page.navigate',{url:`${base}/#/solicitudes/40`})
    await until("document.body?.textContent.includes('Marcar todos como revisados')")
    await click('Marcar todos como revisados')
    assert.equal(await evaluate('window.__validated'),undefined)
    await click('Revisar y guardar checklist')
    assert.equal(await evaluate('window.__validated'),undefined)
    await click('Confirmar y guardar checklist')
    await until("Array.from(document.querySelectorAll('button')).some(b=>b.textContent==='Continuar a comparar mallas')")
    await click('Continuar a comparar mallas')
    await until("document.querySelector('.manual-comparison-form')")
    assert.equal(await evaluate("document.body?.textContent.includes('Cargar malla de origen')"),false)
    if(process.env.UEB_UI_SCREENSHOT_DIR) {
      await mkdir(process.env.UEB_UI_SCREENSHOT_DIR,{recursive:true})
      await evaluate("document.getElementById('review-analysis').scrollIntoView({block:'start'})")
      const capture=await send('Page.captureScreenshot',{format:'png'})
      await writeFile(join(process.env.UEB_UI_SCREENSHOT_DIR,'analisis-movil.png'),Buffer.from(capture.data,'base64'))
    }
    assert.equal(await evaluate("document.querySelector('select[aria-label=\"Modalidad de comparación\"]')"),null)
    await evaluate("document.querySelector('input[name=comparison-destination][value=\"21\"]').click()")
    await evaluate("document.querySelector('.origin-subjects input[type=checkbox]').click()")
    await evaluate("(()=>{const input=document.querySelector('input[aria-label^=\"Nota de origen de\"]');Object.getOwnPropertyDescriptor(HTMLInputElement.prototype,'value').set.call(input,'8');input.dispatchEvent(new Event('input',{bubbles:true}));})()")
    await evaluate("document.querySelector('button[aria-label=\"90 % de similitud\"]').click()")
    await until("Array.from(document.querySelectorAll('button')).some(b=>b.textContent.trim()==='Confirmar y guardar automáticamente')")
    await click('Confirmar y guardar automáticamente')
    await until("document.body?.textContent.includes('Equivalencias guardadas (1)')")
    assert.deepEqual(await evaluate("Array.from(document.querySelectorAll('.correspondence-table thead tr:last-child th')).map(th=>th.textContent)"),['No.','Ciclo','Asignatura','Calif.','Ciclo','Asignatura','Calif.','Resultado','Similitud (%)'])
    assert.equal(await evaluate('window.__saved.porcentaje_coincidencia'),90)
    assert.equal(await evaluate('document.documentElement.scrollWidth<=innerWidth'),true,'El análisis no desborda el móvil')
    await click('Continuar a revisión final')
    await until("document.querySelector('.analysis-finalize')")
    await click('Finalizar análisis manual')
    assert.equal(await evaluate('window.__finished'),undefined,'Finalizar requiere confirmación explícita')
    await click('Confirmar y finalizar análisis')
    await until("document.querySelector('.official-report-preparation input[name=numero_oficio]')")
    await evaluate("(()=>{const el=document.querySelector('input[name=numero_oficio]');Object.getOwnPropertyDescriptor(HTMLInputElement.prototype,'value').set.call(el,'01-2026-HOM-PAOII-AE');el.dispatchEvent(new Event('input',{bubbles:true}));})()")
    await click('Previsualizar documento')
    await until("document.querySelector('.official-report-pdf')")
    await click('Volver a revisar los campos')
    await evaluate("document.querySelector('.official-report-confirm input').click()")
    await click('Generar versión para firma')
    await until("document.body?.textContent.includes('Pendiente de entrega del resultado')")
    assert.equal(await evaluate('window.__reportBody.vista_previa'),'preview-token')
    await until("Array.from(document.querySelectorAll('button')).some(b=>b.textContent==='Firmar informe')")
    await send('Page.navigate',{url:`${base}/#/mallas/2?solicitud=40`})
    await until("document.body?.textContent.includes('Agregar asignaturas')")
    assert.equal(await evaluate("document.body?.textContent.includes('Volver al expediente #40')"),true,'Conserva el regreso al expediente')
    const csv=join(profile,'materias.csv');await writeFile(csv,'codigo_asignatura;nombre_asignatura;numero_creditos;nivel_ciclo\nCSV-1;Nueva asignatura;4;primero\n')
    const dom=await send('DOM.getDocument');const input=await send('DOM.querySelector',{nodeId:dom.root.nodeId,selector:'input[type=file]'})
    await send('DOM.setFileInputFiles',{nodeId:input.nodeId,files:[csv]})
    await click('1. Validar archivo')
    await until("document.body?.textContent.includes('2. Confirmar importación de 1 asignaturas')")
    assert.equal(await evaluate('window.__confirmed'),false,'Vista previa antes de guardar las materias')
    await click('2. Confirmar importación de 1 asignaturas')
    await until("document.body?.textContent.includes('Importación completada.')")
    assert.equal(await evaluate('window.__confirmed'),true)
    for(const width of [390,1440]) {
      await send('Emulation.setDeviceMetricsOverride',{width,height:1000,deviceScaleFactor:1,mobile:width<600})
      assert.equal(await evaluate('document.documentElement.scrollWidth<=innerWidth'),true,`Mallas sin desbordamiento a ${width}px`)
      if(process.env.UEB_UI_SCREENSHOT_DIR && width===1440) {
        await evaluate("Array.from(document.querySelectorAll('.panel')).find(p=>p.textContent.includes('Agregar asignaturas')).scrollIntoView({block:'start'})")
        const capture=await send('Page.captureScreenshot',{format:'png'})
        await writeFile(join(process.env.UEB_UI_SCREENSHOT_DIR,'malla-csv-escritorio.png'),Buffer.from(capture.data,'base64'))
      }
    }

    await send('Page.navigate',{url:`${base}/#/iniciar-reconocimiento`})
    await until("document.body?.textContent.includes('Sofia Prueba')")
    await click('Iniciar trámite')
    await until("document.body?.textContent.includes('Registrar reconocimiento')")
    assert.equal(await evaluate("document.querySelector('input[value=homologacion]')===null"),true,'Coordinador no puede elegir Homologación en el inicio')
    assert.equal(await evaluate("document.querySelector('input[type=email]')===null"),true,'Seleccionar del padrón evita volver a registrar datos personales')
    await setSelect('Modalidad de destino','1')
    assert.equal(await evaluate("document.querySelector('select[name=periodo_cursado]')"),null)
    assert.equal(await evaluate("document.querySelector('select[name=coordinador_carrera_id]')"),null)
    await setSelect('Carrera de origen en la UEB','1')
    await click('Crear reconocimiento y continuar')
    await until('window.__recognition')
    assert.equal(await evaluate('window.__recognition.registro_id'),5)
    assert.equal(await evaluate('window.__recognition.coordinador_carrera_id'),1)
    assert.equal(await evaluate('window.__recognition.periodo_cursado'),'1')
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
