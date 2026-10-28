'use client'

import { UploadedCertificateSignature } from './uploaded-certificate-signature'

export function DocumentSignature({ id, onSigned, label, requestId, prepareDemo, sendToSecretariat }: { id: number; available: boolean; onSigned: () => void; label?: string; requestId?: number; prepareDemo?: boolean; sendToSecretariat?: boolean }) {
  return <UploadedCertificateSignature id={id} onSigned={onSigned} label={label} requestId={requestId} prepareDemo={prepareDemo} sendToSecretariat={sendToSecretariat} />
}
