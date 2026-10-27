'use client'
import { FormEvent, useEffect, useRef, useState } from 'react'
import { Eye, EyeOff } from 'lucide-react'
import { api, ApiError, upload } from '@/lib/api'
import { Alert, Field, fieldError, useAction, useAsync } from './ui'
import { DemonstrationSignature } from './demonstration-signature'
import { FirmaEcSignature } from './firmaec-signature'

type SigningAuthorization = { challenge: string; expires_in: number; documento: number; version: number; firmante?: { nombre: string; email: string } }

export function DocumentSignature({ id, available, onSigned }: { id: number; available: boolean; onSigned: () => void }) {
  const demo=useAsync(()=>api<{available:boolean;sha256:string;version:number}>(`/document-signatures/${id}/demonstration`),[id])
  const action = useAction()
  const [challenge, setChallenge] = useState('')
  const [file, setFile] = useState<File | null>(null)
  const [password, setPassword] = useState('')
  const [certificatePassword, setCertificatePassword] = useState('')
  const [attempt, setAttempt] = useState(0)
  const [signer, setSigner] = useState<{nombre: string; email: string} | null>(null)
  const [showCertificatePassword, setShowCertificatePassword] = useState(false)
  const [showAccountPassword, setShowAccountPassword] = useState(false)
  const accountInput = useRef<HTMLInputElement>(null)
  const expiresAt = useRef(0)
  const reviewedVersion = useRef<number | null>(null)

  function clearSecrets() {
    setPassword(''); setCertificatePassword(''); setFile(null); setAttempt(value => value + 1)
    setShowCertificatePassword(false); setShowAccountPassword(false)
  }

  function clear() {
    expiresAt.current = 0; reviewedVersion.current = null
    setChallenge(''); setSigner(null); clearSecrets()
  }

  useEffect(() => { clear() }, [id])
  useEffect(() => { if (fieldError(action.error, 'current_password')) accountInput.current?.focus() }, [action.error])

  async function authorize() {
    const startedAt = Date.now()
    const result = await api<SigningAuthorization>(`/document-signatures/${id}/challenge`, { method: 'POST' })
    if (result.documento !== id || (reviewedVersion.current !== null && reviewedVersion.current !== result.version)) {
      throw new ApiError('El documento cambió. Revisa la nueva versión antes de firmar.', 409)
    }
    reviewedVersion.current = result.version
    expiresAt.current = startedAt + result.expires_in * 1000
    setChallenge(result.challenge); setSigner(result.firmante ?? null)
    return result
  }

  async function begin() {
    await action.run(authorize)
  }

  function select(selected: File | null) {
    action.setError(null)
    if (selected && (!/\.(p12|pfx)$/i.test(selected.name) || selected.size > 2 * 1024 * 1024)) {
      setFile(null)
      action.setError(new ApiError('Selecciona tu certificado .p12 o .pfx de hasta 2 MB.', 422))
      return
    }
    setFile(selected)
  }

  async function sign(event: FormEvent) {
    event.preventDefault()
    if (!file || !challenge) return
    try {
      const result = await action.run(async () => {
        try {
          const authorization = Date.now() >= expiresAt.current - 30_000 ? (await authorize()).challenge : challenge
          return await upload(`/document-signatures/${id}`, { challenge: authorization, current_password: password, certificado_password: certificatePassword, certificado: file, confirmar: '1' })
        }
        catch (error) {
          if (error instanceof ApiError && [401, 403, 404, 409, 429].includes(error.status)) clear()
          throw error
        }
      }, 'Firma electrónica verificada.')
      if (result) { clear(); onSigned() }
    } finally { clearSecrets() }
  }

  if(demo.loading)return <p role="status">Preparando firma…</p>
  if(demo.data?.available)return <DemonstrationSignature key={id} id={id} authorization={demo.data} onSigned={onSigned}/>
  return <div className="document-signature">
    <FirmaEcSignature id={id} onSigned={onSigned} />
    <h4>Firma con archivo en este sistema</h4>
    <Alert error={action.error} message={action.message} />
    {action.error instanceof ApiError && action.error.code?.startsWith('SIGN_') && <p className="field-hint">Código de diagnóstico: <strong>{action.error.code}</strong></p>}
    {!challenge ? <>
      {!available && <p className="field-hint">Al iniciar se comprobará la configuración de confianza y revocaciones. Si falta la cadena de tu entidad emisora, el Administrador deberá completarla.</p>}
      <button className="btn btn-primary" disabled={action.busy} onClick={() => void begin()}>{action.busy ? 'Comprobando disponibilidad…' : 'Firmar electrónicamente'}</button>
    </> : <form className="form-grid" onSubmit={sign}>
      <p role="alert">Confirma que revisaste esta versión. La firma protegerá el documento completo y quedará registrada con tu usuario. Si lo corriges, deberás crear y firmar otra versión.</p>
      {signer && <p>Cuenta que firmará: <strong>{signer.nombre} · {signer.email}</strong></p>}
      <Field label="Tu archivo de firma electrónica (.p12 o .pfx)" required error={fieldError(action.error, 'certificado')}><input key={attempt} required type="file" accept=".p12,.pfx" disabled={action.busy} onChange={e => select(e.target.files?.[0] ?? null)} /></Field>
      <Field label="Contraseña del archivo de firma electrónica" required error={fieldError(action.error, 'certificado_password')} hint="La clave que protege tu archivo .p12/.pfx, entregada por su entidad emisora."><div className="signature-secret"><input name="certificado_password" required type={showCertificatePassword ? 'text' : 'password'} autoComplete="off" disabled={action.busy} value={certificatePassword} onChange={e => setCertificatePassword(e.target.value)} /><button type="button" className="btn btn-outline" disabled={action.busy} aria-label={showCertificatePassword ? 'Ocultar contraseña del archivo de firma' : 'Mostrar contraseña del archivo de firma'} aria-pressed={showCertificatePassword} onClick={() => setShowCertificatePassword(value => !value)}>{showCertificatePassword ? <EyeOff size={18} /> : <Eye size={18} />}</button></div></Field>
      <Field label="Contraseña de acceso al sistema UEB" required error={fieldError(action.error, 'current_password')} hint={`La misma con la que inicias sesión${signer ? ` como ${signer.email}` : ''}. Este campo comprueba tu acceso al sistema.`}><div className="signature-secret"><input ref={accountInput} name="current_password" required type={showAccountPassword ? 'text' : 'password'} autoComplete="current-password" disabled={action.busy} value={password} onChange={e => setPassword(e.target.value)} /><button type="button" className="btn btn-outline" disabled={action.busy} aria-label={showAccountPassword ? 'Ocultar contraseña de acceso al sistema' : 'Mostrar contraseña de acceso al sistema'} aria-pressed={showAccountPassword} onClick={() => setShowAccountPassword(value => !value)}>{showAccountPassword ? <EyeOff size={18} /> : <Eye size={18} />}</button></div></Field>
      <p>El certificado se utiliza durante esta operación. Su contraseña y clave privada no se guardan. La autorización dura 5 minutos y se renueva al confirmar si está por caducar.</p>
      <div className="form-actions"><button type="button" className="btn btn-outline" disabled={action.busy} onClick={clear}>Cancelar firma</button><button className="btn btn-primary" disabled={action.busy || !file}>{action.busy ? 'Verificando y firmando…' : 'Confirmar firma de esta versión'}</button></div>
    </form>}
  </div>
}
