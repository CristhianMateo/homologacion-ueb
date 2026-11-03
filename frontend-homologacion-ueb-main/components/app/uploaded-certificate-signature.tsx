'use client'

import { useState } from 'react'
import { FileKey2 } from 'lucide-react'
import { DemonstrationSignature } from './demonstration-signature'
import { DocumentPreviewDialog } from './document-preview-dialog'

export function UploadedCertificateSignature({ id, onSigned, label = 'Colocar firma y firmar PDF', requestId, prepareDemo, sendToSecretariat = false, allowEdit = true }: { id: number; onSigned: () => void; label?: string; requestId?: number; prepareDemo?: boolean; sendToSecretariat?: boolean; allowEdit?: boolean }) {
  const [open, setOpen] = useState(false)
  const [provisionalActive, setProvisionalActive] = useState(false)
  return <section className="uploaded-certificate-signature" aria-label="Firmar con archivo de certificado">
    <div className="saved-certificate-heading"><FileKey2 size={23} aria-hidden="true" /><div><h4>Firmar documento</h4><p>Revisa el PDF, ubica el sello y selecciona tu certificado.</p></div></div>
    <div className="signature-method-actions"><button type="button" className="btn btn-primary" disabled={provisionalActive} onClick={() => setOpen(true)}>{label}</button>{!prepareDemo && !open && <DemonstrationSignature id={id} onSigned={onSigned} onActiveChange={setProvisionalActive} />}</div>
    {open && <DocumentPreviewDialog id={id} title={requestId ? 'Informe técnico' : 'Documento para firma'} previewPath={prepareDemo && requestId ? `/coordinator/solicitudes/${requestId}/academic-documents/${id}/pdf` : `/document-signatures/${id}/signature-source`} canSign allowEdit={allowEdit} requestId={requestId} prepareDemo={prepareDemo} sendToSecretariat={sendToSecretariat} onClose={() => setOpen(false)} onChanged={onSigned} />}
  </section>
}
