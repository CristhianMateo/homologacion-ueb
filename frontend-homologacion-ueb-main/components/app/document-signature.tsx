'use client'

import { UploadedCertificateSignature } from './uploaded-certificate-signature'

export function DocumentSignature({ id, onSigned, label, requestId, prepareDemo, sendToSecretariat, allowEdit }: { id: number; available: boolean; onSigned: () => void; label?: string; requestId?: number; prepareDemo?: boolean; sendToSecretariat?: boolean; allowEdit?: boolean }) {
  return <UploadedCertificateSignature id={id} onSigned={onSigned} label={label} requestId={requestId} prepareDemo={prepareDemo} sendToSecretariat={sendToSecretariat} allowEdit={allowEdit} />
}
