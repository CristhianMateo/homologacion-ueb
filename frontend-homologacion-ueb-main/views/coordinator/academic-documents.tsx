'use client'

import { useEffect, useRef, useState } from 'react'
import { Eye } from 'lucide-react'
import { api } from '@/lib/api'
import { href } from '@/lib/router'
import { Alert, Empty, Loading, Panel, useAsync } from '@/components/app/ui'
import { OfficialReportPreparation } from '@/components/app/official-report-preparation'
import { DocumentSignature } from '@/components/app/document-signature'
import { DocumentPreviewDialog } from '@/components/app/document-preview-dialog'
import { formatDate, signatureLabel } from '@/lib/format'

type Doc = { puede_preparar_firma_real?: boolean; id: number; tipo: string; version: number; firmado: boolean; paso_firma_completado?: boolean; firma_verificada_at: string | null; firma_estado?: string | null; firma_revocacion_verificada?: boolean | null; contenido?: { numero?: string; formato?: string } | null }

export function AcademicDocuments({ id, electronic = false, recognition = false, generated = false, onChanged }: { id: number; electronic?: boolean; recognition?: boolean; generated?: boolean; onChanged: () => void }) {
  const list = useAsync(() => api<{ data: Doc[]; firma_disponible: boolean }>(`/coordinator/solicitudes/${id}/academic-documents`), [id])
  const previousGenerated = useRef(generated)
  const container = useRef<HTMLDivElement>(null)
  const [preview, setPreview] = useState(false)
  const report = list.data?.data.filter(doc => doc.tipo === 'informe').sort((a, b) => b.version - a.version || b.id - a.id)[0]
  const canPrepare = !!report?.puede_preparar_firma_real
  const completed = !!(report?.firmado || report?.paso_firma_completado)
  useEffect(() => { setPreview(false) }, [id, report?.id])
  useEffect(() => {
    if (generated && !previousGenerated.current) {
      void list.reload()
      container.current?.scrollIntoView({ behavior: 'smooth', block: 'start' })
    }
    previousGenerated.current = generated
  }, [generated, list.reload])


  return <div ref={container}><Panel title="Informe técnico" className="technical-report-review" actions={report && <button type="button" className="btn btn-outline" onClick={() => setPreview(true)}><Eye size={17} aria-hidden="true" />Previsualizar informe</button>}>
    <Alert error={list.error} onRetry={list.reload} />
    {list.loading && !list.data ? <Loading /> : !report ? <Empty>Finaliza el análisis y genera el informe técnico para previsualizarlo y continuar con la firma.</Empty> : <>
      <p>{canPrepare ? 'El informe tiene una autorización de demostración. Puedes editarlo o preparar su firma real conservando la versión anterior.' : report.firmado ? `${signatureLabel(report)}: ${formatDate(report.firma_verificada_at, true)}` : report.paso_firma_completado ? 'Demostración: paso de prueba completado.' : 'Informe pendiente de firma. Pulsa «Firmar informe» para revisar el PDF, colocar el sello y seleccionar tu certificado.'}</p>
      {(!completed || canPrepare) && <DocumentSignature key={report.id} id={report.id} label="Firmar informe" requestId={id} prepareDemo={canPrepare} sendToSecretariat={electronic} allowEdit={report.contenido?.formato !== 'reconocimiento_referencia' && !report.contenido?.formato?.startsWith('word_original_')} available={!!list.data?.firma_disponible} onSigned={() => { setPreview(false); void list.reload(); onChanged() }} />}
      {!completed && <OfficialReportPreparation id={id} onGenerated={() => { void list.reload(); onChanged() }} />}
      {preview && <DocumentPreviewDialog id={report.id} title="Informe técnico" previewPath={`/coordinator/solicitudes/${id}/academic-documents/${report.id}/pdf`} canSign={!completed || canPrepare} allowEdit={report.contenido?.formato !== 'reconocimiento_referencia' && !report.contenido?.formato?.startsWith('word_original_')} prepareDemo={canPrepare} requestId={id} sendToSecretariat={electronic} onClose={() => setPreview(false)} onChanged={() => { void list.reload(); onChanged() }} />}
      {completed && electronic && <div className="form-actions"><a className="btn btn-primary" href={href(`decanato/${id}`)}>Continuar con el proceso</a></div>}
    </>}
  </Panel></div>
}
