import assert from 'node:assert/strict'
import { writeFile } from 'node:fs/promises'
import { join } from 'node:path'

function fixturePdf() {
  const objects = ['<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [3 0 R 4 0 R] /Count 2 >>', '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 5 0 R >> >> /Contents 6 0 R >>', '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 5 0 R >> >> /Contents 7 0 R >>', '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>']
  for (const text of ['Documento de prueba - pagina 1', 'Documento de prueba - pagina 2']) {
    const content = `BT /F1 18 Tf 50 780 Td (${text}) Tj ET`
    objects.push(`<< /Length ${content.length} >>\nstream\n${content}\nendstream`)
  }
  let pdf = '%PDF-1.4\n', offsets = [0]
  for (let index = 0; index < objects.length; index++) { offsets.push(Buffer.byteLength(pdf)); pdf += `${index + 1} 0 obj\n${objects[index]}\nendobj\n` }
  const xref = Buffer.byteLength(pdf)
  pdf += `xref\n0 ${objects.length + 1}\n0000000000 65535 f \n${offsets.slice(1).map(offset => `${String(offset).padStart(10, '0')} 00000 n \n`).join('')}trailer\n<< /Size ${objects.length + 1} /Root 1 0 R >>\nstartxref\n${xref}\n%%EOF`
  return Buffer.from(pdf).toString('base64')
}

export const signaturePdfMock = `window.signaturePDFResponse=()=>new Response(Uint8Array.from(atob('${fixturePdf()}'),char=>char.charCodeAt(0)),{headers:{'Content-Type':'application/pdf'}});`

export async function openSignature(browser) {
  const { until, evaluate } = browser
  if (!await evaluate("document.querySelector('dialog[open]')!==null")) {
    await until("Array.from(document.querySelectorAll('button')).some(button=>['Firmar informe','Colocar firma y firmar PDF'].includes(button.textContent))")
    await evaluate("Array.from(document.querySelectorAll('button')).find(button=>['Firmar informe','Colocar firma y firmar PDF'].includes(button.textContent)).click()")
  }
  await until("Array.from(document.querySelectorAll('dialog[open] .document-dialog-footer button')).some(button=>button.textContent==='Firmar y enviar'&&!button.disabled)")
  await evaluate("Array.from(document.querySelectorAll('dialog[open] .document-dialog-footer button')).find(button=>button.textContent==='Firmar y enviar').click()")
  await until("document.querySelector('.signature-page canvas')?.width>0&&!document.querySelector('.signature-positioner [role=status]')")
}

export async function placeSignature(browser, x = 0.5, y = 0.25, index = 0) {
  const { evaluate, send, until } = browser
  const point = await evaluate(`(()=>{const canvas=document.querySelectorAll('.signature-page canvas')[${index}];canvas.scrollIntoView({block:'start'});const rect=canvas.getBoundingClientRect();return {x:rect.left+rect.width*${x},y:rect.top+rect.height*${y}}})()`)
  await send('Input.dispatchMouseEvent', { type: 'mousePressed', x: point.x, y: point.y, button: 'left', clickCount: 1 })
  await send('Input.dispatchMouseEvent', { type: 'mouseReleased', x: point.x, y: point.y, button: 'left', clickCount: 1 })
  await until(`document.querySelectorAll('.signature-positioner')[${index}]?.querySelector('.signature-placement')`)
}

export async function signWithUploadedCertificate(browser, password = 'TestPassword!') {
  const { file, fill, evaluate, profile } = browser
  await openSignature(browser)
  await placeSignature(browser)
  if (await evaluate("document.querySelectorAll('.signature-positioner').length === 2")) {
    await browser.until("document.querySelectorAll('.signature-page canvas')[1]?.width>0&&!document.querySelectorAll('.signature-positioner')[1].querySelector('[role=status]')")
    await placeSignature(browser, 0.5, 0.25, 1)
  }
  const path = join(profile, 'certificado.p12')
  await writeFile(path, 'Certificado ficticio exclusivo de la prueba de interfaz')
  await file('input[name=signature_certificate]', path)
  await fill('input[name=signature_certificate_password]', password)
  assert.equal(await evaluate("document.querySelector('input[name=current_password]')"), null)
  await evaluate("document.querySelector('.uploaded-certificate-form').requestSubmit()")
}
