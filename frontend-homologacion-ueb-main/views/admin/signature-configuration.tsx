'use client'

import { FormEvent, useState } from 'react'
import { ShieldCheck } from 'lucide-react'
import { api, upload } from '@/lib/api'
import { formatDate } from '@/lib/format'
import { Alert, Field, Loading, PageHeader, Panel, useAction, useAsync } from '@/components/app/ui'
import { FirmaEcConfiguration } from './firmaec-configuration'

type Status = { available: boolean; enabled: boolean; runtime_ready: boolean; reason: string | null; configuration: null | { provider: string; valid_until: string; updated_at: string; reference: string; certificates: { subject: string; sha256: string; expires_at: string }[] } }

export function SignatureConfiguration() {
  const current = useAsync(() => api<{data: Status}>('/admin/signature-configuration').then(r => r.data), [])
  const action = useAction()
  const [password, setPassword] = useState('')
  const [confirming, setConfirming] = useState(false)
  const [roots, setRoots] = useState<File | null>(null)
  const [revocations, setRevocations] = useState<File | null>(null)
  const [reference, setReference] = useState('')
  const [attempt, setAttempt] = useState(0)

  async function save(event: FormEvent) {
    event.preventDefault()
    if (!confirming) { setConfirming(true); return }
    try {
      const result = await action.run(() => upload('/admin/signature-configuration', { current_password: password, confirmar: '1', referencia: reference, ...(roots && revocations ? { autoridades: roots, revocaciones: revocations } : {}) }), 'Configuración de firma actualizada.')
      if (result) await current.reload()
    } finally {
      setPassword(''); setRoots(null); setRevocations(null); setConfirming(false); setAttempt(value => value + 1)
    }
  }

  return <>
    <PageHeader icon={ShieldCheck} kicker="ADMINISTRACIÓN" title="Firma electrónica" subtitle="Configuración compartida para las firmas del Coordinador y del Decano." />
    <FirmaEcConfiguration />
    <Alert error={action.error ?? current.error} message={action.message} />
    {current.loading && !current.data ? <Loading /> : <Panel title={current.data?.available ? 'Firma disponible' : 'Configuración pendiente'}>
      <p>{current.data?.reason ?? 'Los firmantes pueden cargar su archivo .p12/.pfx y sus contraseñas en el documento que les corresponde.'}</p>
      <p>La disponibilidad corresponde a las autoridades configuradas. Un certificado de otra entidad necesita su cadena de confianza y sus revocaciones vigentes.</p>
      {current.data?.configuration && <><p>{current.data.configuration.provider} · Actualizada: {formatDate(current.data.configuration.updated_at, true)} · Revocaciones válidas hasta: {formatDate(current.data.configuration.valid_until, true)}</p><details><summary>Autoridades de confianza</summary>{current.data.configuration.certificates.map(c => <p key={c.sha256}><strong>{c.subject}</strong><br />Vigencia: {formatDate(c.expires_at)}<br /><small>SHA-256: {c.sha256}</small></p>)}</details></>}
    </Panel>}
    <Panel title="Configurar firma real">
      <p><strong>Actualizar Security Data CA-2:</strong> sin archivos adjuntos se consultan sus repositorios públicos oficiales. La actualización comprueba la firma y vigencia de las listas de revocación.</p>
      <p><strong>Lazzate / eNext u otra cadena:</strong> abre la configuración avanzada y carga los dos paquetes públicos. Deben incluir la revocación de las autoridades intermedias y de los certificados de usuario. La carga sustituye la configuración activa; agrupa las entidades que necesites conservar en los mismos paquetes.</p>
      <form className="form-grid" onSubmit={save}>
        <Field label="Confirma la contraseña de tu cuenta de Administrador" required><input required type="password" autoComplete="current-password" disabled={action.busy} value={password} onChange={e => setPassword(e.target.value)} /></Field>
        <details><summary>Configuración avanzada con archivos públicos de autoridad</summary><p>Utiliza esta opción para otra cadena de certificación. Aquí se cargan certificados públicos de autoridad y CRL; los archivos personales .p12/.pfx se cargan únicamente al firmar un documento.</p><Field label="Autoridades raíz e intermedias (.pem/.cer/.crt/.der)"><input key={`roots-${attempt}`} type="file" accept=".pem,.cer,.crt,.der" disabled={action.busy} required={!!revocations} onChange={e => {setRoots(e.target.files?.[0] ?? null); setConfirming(false)}} /></Field><Field label="Listas de revocación (.pem/.crl/.der)"><input key={`crls-${attempt}`} type="file" accept=".pem,.crl,.der" disabled={action.busy} required={!!roots} onChange={e => {setRevocations(e.target.files?.[0] ?? null); setConfirming(false)}} /></Field><Field label="Referencia del origen de los archivos"><input maxLength={500} value={reference} disabled={action.busy} onChange={e => setReference(e.target.value)} /></Field></details>
        {confirming && <p role="alert">¿Confirmas la actualización de las autoridades y revocaciones utilizadas por todos los firmantes? La configuración anterior se conserva en su historial.</p>}
        <div className="form-actions"><button className="btn btn-primary" disabled={action.busy || !current.data?.runtime_ready}>{action.busy ? 'Comprobando configuración…' : confirming ? 'Confirmar configuración de firma' : 'Revisar actualización de firma'}</button>{confirming && <button type="button" className="btn btn-outline" disabled={action.busy} onClick={() => setConfirming(false)}>Cancelar</button>}</div>
      </form>
    </Panel>
  </>
}
