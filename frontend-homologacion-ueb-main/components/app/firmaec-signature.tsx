'use client'

import { FormEvent, useEffect, useRef, useState } from 'react'
import { api, ApiError } from '@/lib/api'
import { Alert, Field, fieldError, useAction } from './ui'

type Attempt = { id: string; documento: number; version: number; status: 'pending' | 'completed' | 'failed' | 'expired' | 'cancelled'; expires_at: string; launch_url: string | null; error_code: string | null }
type Status = { available: boolean; reason: string | null; environment: string; attempt: Attempt | null }

export function FirmaEcSignature({ id, onSigned }: { id: number; onSigned: () => void }) {
  const action = useAction()
  const [status, setStatus] = useState<Status | null>(null)
  const [open, setOpen] = useState(false)
  const [password, setPassword] = useState('')
  const [confirmed, setConfirmed] = useState(false)
  const [checking, setChecking] = useState(true)
  const notified = useRef<string | null>(null)
  const completed = useRef(onSigned)
  const activeDocument = useRef(id)
  activeDocument.current = id
  completed.current = onSigned

  useEffect(() => {
    let active = true
    notified.current = null
    setStatus(null); setOpen(false); setPassword(''); setConfirmed(false); setChecking(true)
    void api<{data: Status}>(`/document-signatures/${id}/firmaec`, { fresh: true }).then(result => {
      if (active) setStatus(result.data)
    }).catch(error => { if (active) action.setError(error) }).finally(() => { if (active) setChecking(false) })
    return () => { active = false }
  }, [id])

  const pending = status?.attempt?.documento === id && status?.attempt?.status === 'pending'
  useEffect(() => {
    if (!pending) return
    let active = true
    let running = false
    const refresh = async () => {
      if (running || !active) return
      running = true
      try {
        const result = await api<{data: Status}>(`/document-signatures/${id}/firmaec`, { fresh: true })
        if (!active) return
        setStatus(result.data)
        action.setError(null)
        if (result.data.attempt?.status === 'completed' && notified.current !== result.data.attempt.id) {
          notified.current = result.data.attempt.id
          setOpen(false); setPassword(''); setConfirmed(false)
          completed.current()
        }
      } catch (error) { if (active) action.setError(error instanceof Error ? error : new ApiError('No se pudo consultar el estado de FirmaEC.', 0)) }
      finally { running = false }
    }
    const interval = window.setInterval(() => void refresh(), 4000)
    const focus = () => void refresh()
    window.addEventListener('focus', focus)
    return () => { active = false; window.clearInterval(interval); window.removeEventListener('focus', focus) }
  }, [id, pending])

  async function start(event: FormEvent) {
    event.preventDefault()
    try {
      const result = await action.run(() => api<{data: Attempt}>(`/document-signatures/${id}/firmaec`, { method: 'POST', body: { current_password: password, confirmar: confirmed } }))
      if (activeDocument.current !== id) return
      if (result) {
        if (result.data.documento !== id || !result.data.launch_url?.startsWith('firmaec://')) {
          action.setError(new ApiError('FirmaEC no devolvió un enlace válido para este documento.', 502))
          return
        }
        setStatus(previous => previous ? { ...previous, attempt: result.data } : null)
        setOpen(false); setConfirmed(false)
      }
    } finally { setPassword('') }
  }

  async function cancel() {
    if (!status?.attempt) return
    const result = await action.run(async () => {
      await api(`/document-signatures/${id}/firmaec/${status.attempt!.id}`, { method: 'DELETE' })
      return true
    })
    if (result && activeDocument.current === id) setStatus(previous => previous?.attempt ? { ...previous, attempt: { ...previous.attempt, status: 'cancelled', launch_url: null } } : previous)
  }

  return <div className="firmaec-signature">
    <h4>FirmaEC</h4>
    <Alert error={action.error} message={action.message} />
    <p>El certificado y su contraseña se seleccionan en la aplicación FirmaEC de tu equipo. Mantén esta página abierta para recibir el documento firmado.</p>
    {checking ? <p role="status">Consultando configuración de FirmaEC…</p> : !status?.available && <p role="status">{status?.reason || 'FirmaEC necesita la configuración del servicio institucional en Administración → Firma electrónica.'}</p>}
    {status?.available && status.environment === 'pruebas' && <p className="field-hint">Conexión al entorno de pruebas de FirmaEC. Utiliza documentos de prueba.</p>}
    {pending && status?.attempt ? <>
      <p role="status">Versión {status.attempt.version} preparada. Pendiente de firma y devolución desde FirmaEC.</p>
      {status.attempt.launch_url?.startsWith('firmaec://') && <a className="btn btn-primary" href={status.attempt.launch_url}>Abrir FirmaEC para firmar</a>}
      <p>Permite que el navegador abra FirmaEC, revisa el PDF y firma con tu propio certificado. La solicitud caduca a los 5 minutos; si no se abre, instala FirmaEC desde su sitio oficial.</p>
      <button type="button" className="btn btn-outline" disabled={action.busy} onClick={() => void cancel()}>Cancelar intento FirmaEC</button>
    </> : <>
      {status?.attempt?.status === 'completed' && <p role="status">Documento firmado y verificado con FirmaEC.</p>}
      {status?.attempt?.status === 'failed' && <p role="alert">El documento recibido no superó la validación. El trámite conserva su estado. Revisa el certificado, el titular y la versión e inicia un nuevo intento. Código: {status.attempt.error_code}</p>}
      {status?.attempt?.status === 'expired' && <p role="status">La solicitud FirmaEC caducó. Revisa el documento e inicia un nuevo intento.</p>}
      {status?.attempt?.status !== 'completed' && !open && <button type="button" className="btn btn-primary" disabled={checking || !status?.available || action.busy} onClick={() => { action.setError(null); setOpen(true) }}>Firmar con FirmaEC</button>}
      {open && <form className="form-grid firmaec-authorization" onSubmit={start}>
        <label><input type="checkbox" checked={confirmed} required disabled={action.busy} onChange={event => setConfirmed(event.target.checked)} /> Revisé esta versión del documento y autorizo enviarla al servicio institucional de FirmaEC para firmarla.</label>
        <Field label="Contraseña de acceso al sistema UEB para autorizar FirmaEC" required error={fieldError(action.error, 'current_password')} hint="La contraseña de tu certificado se introduce después, dentro de FirmaEC."><input required name="firmaec_current_password" type="password" autoComplete="current-password" value={password} disabled={action.busy} onChange={event => setPassword(event.target.value)} /></Field>
        <div className="form-actions"><button className="btn btn-primary" disabled={action.busy || !confirmed}>{action.busy ? 'Preparando documento…' : 'Preparar firma con FirmaEC'}</button><button type="button" className="btn btn-outline" disabled={action.busy} onClick={() => { setOpen(false); setPassword(''); setConfirmed(false) }}>Cancelar autorización FirmaEC</button></div>
      </form>}
    </>}
    <p><a href="https://www.firmadigital.gob.ec/descargar-firmaec/" target="_blank" rel="noopener noreferrer">Descargar FirmaEC oficial</a></p>
  </div>
}
