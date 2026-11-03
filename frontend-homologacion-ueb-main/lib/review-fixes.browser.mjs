import { test } from 'node:test'
import assert from 'node:assert/strict'
import { access, mkdtemp, readFile, rm, writeFile } from 'node:fs/promises'
import { spawn } from 'node:child_process'
import { tmpdir } from 'node:os'
import { dirname, join, resolve } from 'node:path'
import { once } from 'node:events'

const pause = ms => new Promise(resolve => setTimeout(resolve, ms))

// Probar la interfaz compilada con API simulada sin modificar cuentas ni datos reales.
test('formularios, checklist y panel conservan controles en móvil y escritorio', { timeout: 60000 }, async () => {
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
    await send('Page.addScriptToEvaluateOnNewDocument', { source: `
      if (location.origin === ${JSON.stringify(new URL(base).origin)}) {
        const coordinator = new URL(location.href).searchParams.has('coordinator');
        if (coordinator) sessionStorage.setItem('ueb_token', 'token-simulado');
        if (new URL(location.href).searchParams.has('student')) { sessionStorage.clear(); localStorage.clear(); }
        const original = window.fetch.bind(window);
        const docs = [{id: 1, requisito: {nombre: 'Documento de identidad'}, estado: 'pendiente', obligatorio: true}, {id: 2, requisito: {nombre: 'Certificado observado'}, estado: 'observado', obligatorio: true, observaciones:[{id:1,observacion:'Falta certificación'}]}];
        window.fetch = async (url, options = {}) => {
          const parsed = new URL(typeof url === 'string' ? url : url.url, location.origin);
          if (!parsed.pathname.includes('/api/v1/')) return original(url, options);
          const path = parsed.pathname.split('/api/v1')[1];
          if (path === '/login') return Response.json({success: true, token: 'token-estudiante', user: {id: 5, nombres_completos: 'Estudiante', email: 'estudiante@example.test', roles: ['estudiante'], cuenta_activa: true}});
          if (path === '/student/solicitudes/40') return Response.json({data: {id: 40, estado_actual: 'en_revision', documentos: [], historial_estados: [], created_at: '2026-10-07T12:00:00Z'}});
          if (path === '/coordinator/reports/solicitudes') return Response.json({data: {total: 7, por_estado: [{estado: 'en_revision', total: 3}, {estado: 'terminado', total: 4}], registros: [{id: 40, estudiante: {nombres_completos: 'Estudiante de prueba'}, carrera: {nombre: 'Software'}, procedencia_estudios: 'UEB', estado_actual: {nombre: 'en_revision'}}]}});
          if (path === '/me') return Response.json({user: {id: 4, nombres_completos: 'Coordinador de prueba', email: 'coordinador@example.test', roles: ['coordinador'], cuenta_activa: true}});
          if (path === '/coordinator/solicitudes/40') return Response.json({data: {id: 40, estudiante: {id: 5, nombres_completos: 'Estudiante de prueba'}, carrera: {id: 1, nombre: 'Software'}, estado_actual: {nombre: 'en_revision'}, historial_estados: [], created_at: '2026-10-07T12:00:00Z'}});
          if (path.endsWith('/documents/checklist')) {
            window.__selectedIds = JSON.parse(options.body).documentos.map(d=>d.id);
            return Response.json({message: 'Error temporal de prueba'}, {status: 500});
          }
          if (path.endsWith('/documents')) return Response.json({data: docs});
          return Response.json({data: [], meta: {current_page: 1, last_page: 1, total: 0}});
        };
      }
    ` })
    for (const width of [390, 1440]) {
      await send('Emulation.setDeviceMetricsOverride', {width, height: 1000, deviceScaleFactor: 1, mobile: width < 600})
      await send('Page.navigate', {url: `${base}/restablecer-contrasena?token=prueba&email=estudiante%40example.test`})
      await until("document.querySelectorAll('div:has(>input[autocomplete=new-password])').length >= 2")
      const layout = await evaluate(`Array.from(document.querySelectorAll('div:has(>input[autocomplete=new-password])')).map(w => {
        const input = w.querySelector('input'), icon = w.querySelector(':scope > svg'), button = w.querySelector('button');
        const i = input.getBoundingClientRect(), s = icon.getBoundingClientRect(), b = button?.getBoundingClientRect();
        const style = getComputedStyle(input);
        return {left: s.right <= i.left + parseFloat(style.paddingLeft), right: !b || i.right - parseFloat(style.paddingRight) <= b.left + 1, width: w.getBoundingClientRect().right <= innerWidth};
      })`)
      assert.ok(layout.every(x => x.left && x.right && x.width), `Iconos sin solapamientos a ${width}px: ${JSON.stringify(layout)}`)
      await send('Page.navigate', {url: `${base}/?coordinator=1#/solicitudes/40`})
      await until("document.querySelector('.coordinator-checklist')")
      const check = await evaluate(`({count: document.querySelectorAll('.document-check > input').length, receiptButtons: Array.from(document.querySelectorAll('.doc-actions button')).some(b => /Registrar entrega|Validar documento/.test(b.textContent)), overflow: document.querySelector('.document-check').getBoundingClientRect().right > innerWidth})`)
      assert.equal(check.count, 2)
      assert.equal(check.receiptButtons, false)
      assert.equal(check.overflow, false)
      await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent.includes('Marcar todos como revisados')).click()")
      assert.equal(await evaluate('window.__selectedIds'), undefined, 'La selección masiva pide confirmación antes de guardar')
      await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent.includes('Revisar y guardar checklist')).click()")
      await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent.includes('Confirmar y guardar checklist')).click()")
      await until("document.querySelector('.api-alert')")
      assert.deepEqual(await evaluate('window.__selectedIds'), [1,2], 'Se guarda el checklist completo, incluidas las observaciones')
      await send('Page.reload')
      await until("document.querySelector('.coordinator-checklist')")
      assert.equal(await evaluate("document.querySelector('.api-alert') === null"), true, 'La recarga elimina el error anterior')
    }
    for (const width of [390, 1440]) {
      await send('Emulation.setDeviceMetricsOverride', {width, height: 1000, deviceScaleFactor: 1, mobile: width < 600})
      await send('Page.navigate', {url: `${base}/?coordinator=1`})
      await until("document.querySelectorAll('.metric-card strong').length === 3")
      assert.deepEqual(await evaluate("Array.from(document.querySelectorAll('.metric-card strong')).map(e => e.textContent)"), ['07', '03', '04'], 'El panel conserva las métricas de la API')
      assert.equal(await evaluate("document.querySelector('.request-person strong').textContent"), 'Estudiante de prueba')
      assert.equal(await evaluate("document.documentElement.scrollWidth <= innerWidth"), true, 'El panel no desborda la pantalla')
      assert.equal(await evaluate("document.querySelector('.quick-actions-grid') === null"), true)
    }
    await send('Page.navigate', {url: `${base}/?student=1#/solicitudes/40`})
    await until("document.querySelector('.ueb-welcome-body')")
    await evaluate(`(() => {
      const setter = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value').set;
      const email = document.querySelector('input[type=email]'), password = document.querySelector('input[type=password]');
      setter.call(email, 'estudiante@example.test'); email.dispatchEvent(new Event('input', {bubbles: true}));
      setter.call(password, 'ClaveDePrueba!'); password.dispatchEvent(new Event('input', {bubbles: true}));
    })()`)
    await evaluate("document.querySelector('.ueb-welcome-body form').requestSubmit()")
    await until("document.querySelector('.ueb-welcome-body') === null")
    assert.equal(await evaluate('location.hash'), '#/solicitudes/40', 'El inicio de sesión conserva el destino del correo')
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
