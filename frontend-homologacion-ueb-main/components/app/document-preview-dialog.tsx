'use client'

import { useEffect, useRef, useState, type FormEvent } from 'react'
import { Eye, EyeOff, FileText, Pencil, Send, X } from 'lucide-react'
import { api, pdfPreview, upload } from '@/lib/api'
import { Alert, Field, fieldError, useAction } from './ui'
import { DemonstrationSignature } from './demonstration-signature'
import { PdfSignaturePositioner, type SignaturePosition } from './pdf-signature-positioner'

type Authorization = { documento: number; version: number; sha256: string }
type Texts = { numero: string; antecedentes: string; analisis: string; conclusiones: string; recomendaciones: string }
type Edit = Authorization & { textos: Texts }
type Props = { id: number; title: string; previewPath: string; canSign?: boolean; allowEdit?: boolean; prepareDemo?: boolean; requestId?: number; sendToSecretariat?: boolean; onClose: () => void; onChanged: () => void; onViewed?: () => void }
const fields: [keyof Texts, string][] = [['numero', 'Número o referencia'], ['antecedentes', 'Antecedentes'], ['analisis', 'Análisis'], ['conclusiones', 'Conclusiones'], ['recomendaciones', 'Recomendaciones']]

export function DocumentPreviewDialog({ id, title, previewPath, canSign = false, allowEdit = true, prepareDemo = false, requestId, sendToSecretariat = false, onClose, onChanged, onViewed }: Props) {
  const dialog = useRef<HTMLDialogElement>(null)
  const fileInput = useRef<HTMLInputElement>(null)
  const changed = useRef(false)
  const needsPreparation = useRef(prepareDemo)
  const viewed = useRef(onViewed)
  viewed.current = onViewed
  const action = useAction({ persistErrors: true })
  const [documentId, setDocumentId] = useState(id)
  const [source, setSource] = useState(previewPath)
  const [preview, setPreview] = useState<string | null>(null)
  const [previewError, setPreviewError] = useState<Error | null>(null)
  const [previewAttempt, setPreviewAttempt] = useState(0)
  const [step, setStep] = useState<'preview' | 'sign' | 'edit'>('preview')
  const [authorization, setAuthorization] = useState<Authorization | null>(null)
  const [edit, setEdit] = useState<Edit | null>(null)
  const [position, setPosition] = useState<SignaturePosition | null>(null)
  const [secondPosition, setSecondPosition] = useState<SignaturePosition | null>(null)
  const [file, setFile] = useState<File | null>(null)
  const [password, setPassword] = useState('')
  const [visible, setVisible] = useState(false)
  const [provisionalActive, setProvisionalActive] = useState(false)
  useEffect(() => {
    const element = dialog.current
    const previous = window.document.body.style.overflow
    element?.showModal(); window.document.body.style.overflow = 'hidden'
    return () => { element?.close(); window.document.body.style.overflow = previous }
  }, [])
  useEffect(() => {
    let disposed = false
    let url: string | null = null
    setPreview(null); setPreviewError(null)
    void pdfPreview(source).then(blob => { if (!disposed) { url = URL.createObjectURL(blob); setPreview(url); viewed.current?.() } }).catch(error => { if (!disposed) setPreviewError(error) })
    return () => { disposed = true; if (url) URL.revokeObjectURL(url) }
  }, [source, previewAttempt])

  function clearSecrets() {
    setFile(null); setPassword(''); setVisible(false)
    if (fileInput.current) fileInput.current.value = ''
  }
  function close() {
    if (action.busy || provisionalActive) return
    clearSecrets()
    if (changed.current) onChanged()
    onClose()
  }
  async function prepareActionableDocument() {
    if (!needsPreparation.current || !requestId) return documentId
    const result = await api<{ data: { id: number } }>(`/coordinator/solicitudes/${requestId}/academic-documents/${documentId}/prepare-real-signature`, { method: 'POST', body: { confirmar: true } })
    needsPreparation.current = false; changed.current = true; setDocumentId(result.data.id); setSource(`/coordinator/solicitudes/${requestId}/academic-documents/${result.data.id}/pdf`)
    return result.data.id
  }
  async function beginSigning() {
    const result = await action.run(async () => {
      const current = await prepareActionableDocument()
      return api<{ data: Authorization }>(`/document-signatures/${current}/uploaded-certificate`, { fresh: true })
    })
    if (result) { clearSecrets(); setPosition(null); setSecondPosition(null); setAuthorization(result.data); setStep('sign') }
  }
  async function beginEditing() {
    if (!requestId) return
    const result = await action.run(async () => {
      const current = await prepareActionableDocument()
      return api<{ data: Edit }>(`/coordinator/solicitudes/${requestId}/academic-documents/${current}/edit`, { fresh: true })
    })
    if (result) { clearSecrets(); setAuthorization(null); setPosition(null); setEdit(result.data); setStep('edit') }
  }
  async function save(event: FormEvent) {
    event.preventDefault()
    if (!requestId || !edit) return
    const result = await action.run(() => api<{ data: { id: number } }>(`/coordinator/solicitudes/${requestId}/academic-documents/${documentId}/edit`, { method: 'POST', body: { version: edit.version, sha256: edit.sha256, textos: edit.textos, confirmar: true } }), 'Nueva versión guardada. Revisa el informe actualizado antes de firmarlo.')
    if (result) {
      changed.current = true; setDocumentId(result.data.id); setSource(`/coordinator/solicitudes/${requestId}/academic-documents/${result.data.id}/pdf`); setStep('preview'); setEdit(null); setAuthorization(null); setPosition(null)
    }
  }
  async function sign(event: FormEvent) {
    event.preventDefault()
    if (!authorization || !position || !file || (sendToSecretariat && !secondPosition) || authorization.documento !== documentId) return
    try {
      const result = await action.run(() => upload(`/document-signatures/${documentId}/uploaded-certificate`, {
        certificado: file, certificado_password: password, version: String(authorization.version), sha256: authorization.sha256, confirmar: '1',
        ...(sendToSecretariat ? { enviar: '1' } : {}),
        ...Object.fromEntries(Object.entries(position).map(([key, value]) => [`posicion[${key}]`, String(value)])),
        ...(sendToSecretariat && secondPosition ? Object.fromEntries(Object.entries(secondPosition).map(([key, value]) => [`segunda_posicion[${key}]`, String(value)])) : {}),
      }), sendToSecretariat ? 'Informe firmado y enviado a Secretaría.' : 'Documento firmado y disponible para continuar el proceso.')
      if (result) { onChanged(); onClose() }
    } finally { clearSecrets() }
  }
  return <dialog className="document-preview-dialog" ref={dialog} aria-labelledby="document-dialog-title" onCancel={event => { event.preventDefault(); close() }}>
    <header className="document-dialog-header"><div><FileText size={24} aria-hidden="true" /><div><h2 id="document-dialog-title">{title}</h2><p>{step === 'edit' ? 'Corrige los textos y guarda una nueva versión.' : step === 'sign' ? 'Ubica el sello y selecciona tu certificado para firmar.' : 'Revisa el documento antes de continuar.'}</p></div></div><button type="button" className="btn btn-ghost" aria-label="Cerrar documento" disabled={action.busy || provisionalActive} onClick={close}><X size={22} /></button></header>
    <div className="document-dialog-body">
      <Alert error={action.error} message={action.message} />
      {step === 'preview' && <>{previewError ? <Alert error={previewError} onRetry={() => setPreviewAttempt(value => value + 1)} /> : preview ? <iframe title={title === 'Informe técnico' ? 'Vista previa del informe técnico' : 'Previsualización PDF del expediente'} src={preview} /> : <p role="status">Cargando documento…</p>}</>}
      {step === 'edit' && edit && <form id="document-edit-form" className="document-edit-form" onSubmit={save}><p>Los datos del estudiante y las equivalencias se conservan. Cada guardado crea una nueva versión del informe.</p>{fields.map(([key, label]) => <Field key={key} label={label} error={fieldError(action.error, `textos.${key}`)}>{key === 'numero' ? <input name={`report_${key}`} maxLength={255} disabled={action.busy} value={edit.textos[key] ?? ''} onChange={event => setEdit({ ...edit, textos: { ...edit.textos, [key]: event.target.value } })} /> : <textarea name={`report_${key}`} rows={4} maxLength={10000} disabled={action.busy} value={edit.textos[key] ?? ''} onChange={event => setEdit({ ...edit, textos: { ...edit.textos, [key]: event.target.value } })} />}</Field>)}</form>}
      {step === 'sign' && <form id="document-signature-form" className="uploaded-certificate-form" onSubmit={sign}>
        {sendToSecretariat && <h3>Primera firma: oficio</h3>}
        <PdfSignaturePositioner id={documentId} disabled={action.busy} onChange={setPosition} initialPage={sendToSecretariat ? 'first' : 'last'} />
        {sendToSecretariat && <><h3>Segunda firma: informe técnico</h3><PdfSignaturePositioner id={documentId} disabled={action.busy} onChange={setSecondPosition} /></>}
        <div className="form-grid document-certificate-fields"><Field label="Archivo de firma (.p12 o .pfx)" required error={fieldError(action.error, 'certificado')}><input ref={fileInput} name="signature_certificate" type="file" accept=".p12,.pfx" required disabled={action.busy} onChange={event => setFile(event.target.files?.[0] ?? null)} /></Field><Field label="Contraseña del certificado" required error={fieldError(action.error, 'certificado_password')}><div className="signature-secret"><input name="signature_certificate_password" type={visible ? 'text' : 'password'} required autoComplete="off" maxLength={255} disabled={action.busy} value={password} onChange={event => setPassword(event.target.value)} /><button type="button" className="btn btn-outline" disabled={action.busy} aria-label={visible ? 'Ocultar contraseña del certificado' : 'Mostrar contraseña del certificado'} onClick={() => setVisible(value => !value)}>{visible ? <EyeOff size={18} /> : <Eye size={18} />}</button></div></Field></div>
        <p className="field-hint">El archivo y su contraseña se usan solo para esta firma. No se guardan.</p>
      </form>}
    </div>
    <footer className="document-dialog-footer">
      <button type="button" className="btn btn-outline" disabled={action.busy || provisionalActive} onClick={close}>Cancelar</button>
      {canSign && allowEdit && requestId && step !== 'edit' && <button type="button" className="btn btn-outline" disabled={action.busy || provisionalActive || !preview} onClick={() => void beginEditing()}><Pencil size={16} />Editar</button>}
      {step === 'edit' ? <><button type="button" className="btn btn-outline" disabled={action.busy} onClick={() => { setEdit(null); setStep('preview') }}>Volver al documento</button><button type="submit" form="document-edit-form" className="btn btn-primary" disabled={action.busy}>Guardar y previsualizar</button></> : canSign && (step === 'sign' ? <button type="submit" form="document-signature-form" className="btn btn-primary" disabled={action.busy || !file || !password || !position || (sendToSecretariat && !secondPosition)}><Send size={17} />{action.busy ? 'Firmando y enviando…' : 'Firmar y enviar'}</button> : <button type="button" className="btn btn-primary" disabled={action.busy || provisionalActive || !preview} onClick={() => void beginSigning()}><Send size={17} />{action.busy ? 'Preparando firma…' : 'Firmar y enviar'}</button>)}
      {canSign && step === 'preview' && !needsPreparation.current && <DemonstrationSignature key={documentId} id={documentId} disabled={action.busy || !preview} onActiveChange={setProvisionalActive} onSigned={() => { onChanged(); onClose() }} />}
    </footer>
  </dialog>
}
