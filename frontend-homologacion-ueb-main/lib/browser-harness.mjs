import assert from 'node:assert/strict'
import { access, mkdtemp, readFile, rm } from 'node:fs/promises'
import { spawn } from 'node:child_process'
import { once } from 'node:events'
import { tmpdir } from 'node:os'
import { dirname, join, resolve } from 'node:path'

const pause = ms => new Promise(resolve => setTimeout(resolve, ms))

export async function withBrowser(mock, path, run) {
  const base = process.env.UEB_TEST_FRONTEND_URL ?? 'http://127.0.0.1:3100'
  const candidates = [process.env.CHROME_BIN, 'C:/Program Files/Google/Chrome/Application/chrome.exe', 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe'].filter(Boolean)
  let executable
  for (const candidate of candidates) if (await access(candidate).then(() => true, () => false)) { executable = candidate; break }
  assert.ok(executable, 'Indica CHROME_BIN o instala Chrome/Edge.')
  const profile = await mkdtemp(join(tmpdir(), 'ueb-documents-ui-'))
  const browser = spawn(executable, ['--headless=new', '--disable-gpu', '--no-first-run', '--no-default-browser-check', '--remote-debugging-port=0', `--user-data-dir=${profile}`, 'about:blank'], { windowsHide: true, stdio: 'ignore' })
  let socket
  try {
    let port
    for (let i = 0; i < 100; i++) {
      port = await readFile(join(profile, 'DevToolsActivePort'), 'utf8').then(v => v.split('\n')[0], () => null)
      if (port) break
      await pause(100)
    }
    assert.ok(port, 'El navegador no inició.')
    const targets = await fetch(`http://127.0.0.1:${port}/json/list`).then(r => r.json())
    socket = new WebSocket(targets.find(t => t.type === 'page').webSocketDebuggerUrl)
    await new Promise((resolve, reject) => { socket.onopen = resolve; socket.onerror = reject })
    let id = 0
    const pending = new Map()
    socket.onmessage = event => {
      const response = JSON.parse(event.data), request = pending.get(response.id)
      if (!request) return
      clearTimeout(request.timer); pending.delete(response.id)
      response.error ? request.reject(new Error(response.error.message)) : request.resolve(response.result)
    }
    const send = (method, params = {}) => new Promise((resolve, reject) => {
      const request = ++id, timer = setTimeout(() => { pending.delete(request); reject(new Error(`Sin respuesta: ${method}`)) }, 10000)
      pending.set(request, { resolve, reject, timer }); socket.send(JSON.stringify({ id: request, method, params }))
    })
    const evaluate = async expression => {
      const result = await send('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true })
      if (result.exceptionDetails) throw new Error(result.exceptionDetails.exception?.description ?? result.exceptionDetails.text)
      return result.result.value
    }
    const until = async expression => {
      for (let i = 0; i < 100; i++) { if (await evaluate(`Boolean(${expression})`)) return; await pause(100) }
      throw new Error(`No apareció: ${expression}. Pantalla: ${await evaluate('document.body.innerText.slice(0,1600)')}`)
    }
    const fill = (selector, value) => evaluate(`(() => { const element=document.querySelector(${JSON.stringify(selector)}); const prototype=element.tagName==='TEXTAREA'?HTMLTextAreaElement.prototype:element.tagName==='SELECT'?HTMLSelectElement.prototype:HTMLInputElement.prototype; Object.getOwnPropertyDescriptor(prototype,'value').set.call(element,${JSON.stringify(value)}); element.dispatchEvent(new Event(element.tagName==='SELECT'?'change':'input',{bubbles:true})); })()`)
    const file = async (selector, filename) => {
      const root = await send('DOM.getDocument')
      const node = await send('DOM.querySelector', { nodeId: root.root.nodeId, selector })
      assert.ok(node.nodeId, `No existe ${selector}`)
      await send('DOM.setFileInputFiles', { nodeId: node.nodeId, files: [filename] })
    }
    await send('Page.enable')
    await send('Page.addScriptToEvaluateOnNewDocument', { source: `if(location.origin===${JSON.stringify(new URL(base).origin)}){sessionStorage.setItem('ueb_token','ui-test-token');${mock}}` })
    await send('Emulation.setDeviceMetricsOverride', { width: 1440, height: 1000, deviceScaleFactor: 1, mobile: false })
    await send('Page.navigate', { url: `${base}/#/${path}` })
    await run({ send, evaluate, until, fill, file, profile })
  } finally {
    socket?.close()
    if (browser.exitCode === null && browser.signalCode === null) { const stopped = once(browser, 'exit'); browser.kill(); await stopped }
    assert.equal(dirname(resolve(profile)), resolve(tmpdir()))
    await rm(profile, { recursive: true, force: true, maxRetries: 10, retryDelay: 100 })
  }
}
