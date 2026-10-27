'use client'

import { useEffect, useState } from 'react'
import { Eye } from 'lucide-react'
import { api, pdfPreview } from '@/lib/api'
import { href } from '@/lib/router'
import { Alert, Empty, Loading, Panel, useAction, useAsync } from '@/components/app/ui'
import { DocumentSignature } from '@/components/app/document-signature'
import { formatDate } from '@/lib/format'

type Doc = { id: number; tipo: string; version: number; firmado: boolean; paso_firma_completado?: boolean; firma_verificada_at: string | null }

export function AcademicDocuments({ id, electronic = false, onChanged }: { id: number; electronic?: boolean; onChanged: () => void }) {
  const list = useAsync(() => api<{ data: Doc[]; firma_disponible: boolean }>(`/coordinator/solicitudes/${id}/academic-documents`), [id])
  const action = useAction()
  const [preview, setPreview] = useState<{ documentId: number; url: string } | null>(null)
  const [reviewedId, setReviewedId] = useState<number | null>(null)
  const report = list.data?.data.filter(doc => doc.tipo === 'informe').sort((a, b) => b.version - a.version || b.id - a.id)[0]
  const completed = !!(report?.firmado || report?.paso_firma_completado)
  useEffect(() => () => { if (preview) URL.revokeObjectURL(preview.url) }, [preview])
  useEffect(() => { setPreview(null); setReviewedId(null) }, [id, report?.id])

  async function open() {
    if (!report) return
    const blob = await action.run(() => pdfPreview(`/coordinator/solicitudes/${id}/academic-documents/${report.id}/pdf`))
    if (blob) { setPreview({ documentId: report.id, url: URL.createObjectURL(blob) }); setReviewedId(report.id) }
  }

  return <Panel title="Informe técnico" className="technical-report-review" actions={report && <button type="button" className="btn btn-outline" disabled={action.busy} onClick={() => void open()}><Eye size={17} aria-hidden="true" />{action.busy ? 'Abriendo informe…' : 'Previsualizar informe'}</button>}>
    <Alert error={action.error ?? list.error} onRetry={list.reload} />
    {list.loading && !list.data ? <Loading /> : !report ? <Empty>Finaliza el análisis y genera el informe técnico para previsualizarlo y continuar con la firma.</Empty> : <>
      <p>{report.firmado ? `Firma verificada: ${formatDate(report.firma_verificada_at, true)}` : report.paso_firma_completado ? 'Paso de firma completado.' : 'Revisa el informe técnico antes de continuar con la firma.'}</p>
      {preview?.documentId === report.id && <div className="technical-report-preview"><iframe title="Vista previa del informe técnico" src={preview.url} style={{ width: '100%', height: '65vh', border: 0 }} /><button type="button" className="btn btn-outline" onClick={() => setPreview(null)}>Cerrar vista previa</button></div>}
      {!completed && reviewedId === report.id && <DocumentSignature key={report.id} id={report.id} available={!!list.data?.firma_disponible} onSigned={() => { void list.reload(); onChanged() }} />}
      {completed && electronic && <div className="form-actions"><a className="btn btn-primary" href={href(`decanato/${id}`)}>Continuar con el proceso</a></div>}
    </>}
  </Panel>
}
