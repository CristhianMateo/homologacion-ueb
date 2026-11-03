'use client'

import { type FormEvent, useEffect, useState } from 'react'
import { api } from '@/lib/api'
import { Alert, Field, useAction } from './ui'

type Authorization = { available: boolean; documento: number; sha256: string; version: number }

export function DemonstrationSignature({ id, onSigned, disabled = false, onActiveChange }: { id: number; onSigned: () => void; disabled?: boolean; onActiveChange?: (active: boolean) => void }) {
  const action = useAction({ persistErrors: true })
  const [authorization, setAuthorization] = useState<Authorization | null>(null)
  const [confirming, setConfirming] = useState(false)
  const [password, setPassword] = useState('')
  useEffect(() => {
    let active = true
    setAuthorization(null); setConfirming(false); setPassword('')
    void api<Authorization>(`/document-signatures/${id}/demonstration`, { fresh: true }).then(result => {
      if (active && result.available && result.documento === id) setAuthorization(result)
    }).catch(() => { /* La firma real permanece disponible si la opción de pruebas no está habilitada. */ })
    return () => { active = false }
  }, [id])
  function toggle(value: boolean) { setConfirming(value); setPassword(''); onActiveChange?.(value) }
  async function submit(event: FormEvent) {
    event.preventDefault()
    if (!authorization || disabled || action.busy) return
    try {
      const result = await action.run(() => api(`/document-signatures/${id}/demonstration`, { method: 'POST', body: { sha256: authorization.sha256, version: authorization.version, current_password: password, confirmar: true } }))
      if (result) { toggle(false); onSigned() }
    } finally { setPassword('') }
  }
  if (!authorization) return null
  return <div className="provisional-signature">
    {!confirming ? <button type="button" className="btn btn-outline" disabled={disabled} onClick={() => toggle(true)}>Firma provisional — solo pruebas</button> : <form className="form-grid" onSubmit={submit}>
      <p role="note">Solo para probar el flujo. Esta operación no genera una firma electrónica válida ni una aprobación oficial. Después podrás continuar con el envío del documento.</p>
      <Alert error={action.error} />
      <Field label="Contraseña de acceso al sistema UEB" required><input name="demonstration_password" autoComplete="current-password" type="password" required value={password} disabled={action.busy || disabled} onChange={event => setPassword(event.target.value)} /></Field>
      <div className="form-actions"><button type="button" className="btn btn-outline" disabled={action.busy} onClick={() => toggle(false)}>Cancelar prueba</button><button className="btn btn-primary" disabled={action.busy || disabled}>{action.busy ? 'Procesando…' : 'Confirmar firma provisional'}</button></div>
    </form>}
  </div>
}
