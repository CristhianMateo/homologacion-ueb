'use client'

import { useEffect, useState } from 'react'
import { AlertCircle, CheckCircle2, ClipboardCheck, Download, Eye, FileText, History, Info, Send, UserRound } from 'lucide-react'
import { DocumentSignature } from '@/components/app/document-signature'
import { DocumentPreviewDialog } from '@/components/app/document-preview-dialog'
import { Alert, Empty, Field, Loading, NavigableRow, PageHeader, Pager, Panel, RowActions, useAction, useAsync } from '@/components/app/ui'
import { api, download, UserRole } from '@/lib/api'
import { href, navigate } from '@/lib/router'
import { formatDate, initials } from '@/lib/format'
import { useCoordinatorCareer } from '@/components/app/coordinator-career'
import { SecretaryElectronicInbox } from '@/views/secretary/electronic-inbox'

const labels: Record<string, string> = { informe_pendiente_firma: 'Informe pendiente de firma', informe_enviado: 'Informe enviado a Secretaría', informe_recibido: 'Informe recibido por Secretaría', resolucion_borrador: 'Resolución generada', resolucion_enviada: 'En revisión del Decano', resolucion_devuelta: 'Devuelto para corrección', resolucion_firmada: 'Resolución firmada', documentos_remitidos: 'Pendiente de finalización por el Coordinador' }
type Case = { es_demostracion?: boolean; id: number; solicitud_id: number; estado: string; coordinador_recibido_at: string | null; solicitud: { tramite_proceso?:{tipo_tramite?:{nombre:string}}; estudiante: { nombres_completos: string; cedula: string }; carrera: { nombre: string }; coordinador?: { nombres_completos: string } } }
type Doc = { puede_preparar_firma_real?: boolean; paso_firma_completado?: boolean; demostracion_autorizada_at?: string | null; id: number; plantilla_id?: number | null; tipo: 'informe' | 'resolucion'; version: number; firmado: boolean; pdf_disponible: boolean; contenido?: { plantilla_provisional?: boolean; generada_automaticamente?: boolean }; firma_verificada_at: string | null; updated_at?: string; firma_estado?: string | null; firma_revocacion_verificada?: boolean | null }
type Detail = { data: Case; documentos: Doc[]; decanos: { id: number; nombres_completos: string }[]; eventos: { id: number; observacion: string; responsable: string; created_at: string }[]; firma_disponible: boolean }
const completed = (doc?: Doc) => !!(doc?.firmado || doc?.paso_firma_completado)

function DocumentTable({ docs, busy, onPreview, onDownload, previous = false }: { docs: Doc[]; busy: boolean; onPreview: (doc: Doc) => void; onDownload: (doc: Doc) => void; previous?: boolean }) {
  if (!docs.length) return <Empty>No hay documentos disponibles en este expediente.</Empty>
  return <div className="table-wrap"><table className="data-table"><thead><tr><th>Documento</th><th>Disponibilidad</th><th>Última actualización</th><th>Acciones</th></tr></thead><tbody>{docs.map(doc => <tr key={doc.id}>
    <td><span className="decanato-document-name"><FileText size={22} aria-hidden="true" /><span><strong>{doc.tipo === 'informe' ? 'Informe técnico' : 'Resolución'}</strong><small>{previous ? 'Documento anterior' : doc.tipo === 'informe' ? 'Análisis académico del estudiante' : 'Decisión del trámite'}</small></span></span></td>
    <td><span className={`signature-status ${doc.pdf_disponible ? 'verified' : 'pending'}`}>{doc.pdf_disponible ? <CheckCircle2 size={14} /> : <AlertCircle size={14} />}{doc.firmado ? 'Firmado electrónicamente' : doc.pdf_disponible ? 'Pendiente de firma' : 'No disponible'}</span></td>
    <td>{doc.updated_at ? formatDate(doc.updated_at, true) : '—'}</td>
    <td><div className="row-actions"><button className="btn btn-outline" disabled={!doc.pdf_disponible || busy} onClick={() => onPreview(doc)}><Eye size={16} aria-hidden="true" />Previsualizar PDF</button>{doc.firmado && <button className="btn btn-primary" disabled={busy} onClick={()=>onDownload(doc)}><Download size={16} aria-hidden="true" />{doc.tipo==='informe'?'Descargar Informe Firmado':'Descargar resolución firmada'}</button>}<RowActions label={`Más acciones para ${doc.tipo}`}><button className="btn btn-outline" disabled={!doc.pdf_disponible || busy} onClick={() => onDownload(doc)}><Download size={16} aria-hidden="true" />Descargar copia</button></RowActions></div></td>
  </tr>)}</tbody></table></div>
}

export function DecanatoInbox({ role }: { role: UserRole }) {
  return role === 'secretaria' ? <SecretaryElectronicInbox /> : <GeneralDecanatoInbox role={role} />
}

function GeneralDecanatoInbox({ role }: { role: UserRole }) {
  const [search, setSearch] = useState('')
  const [page, setPage] = useState(1)
  const list = useAsync(() => api<{ data: Case[]; current_page: number; last_page: number; total: number }>('/decanato/expedientes', { query: { search, page } }), [search, page])
  return <><PageHeader icon={ClipboardCheck} title={role === 'decano' ? 'Bandeja del Decanato' : 'Informes y resoluciones'} subtitle="Consulta los documentos y continúa la siguiente etapa del expediente." />{role === 'coordinador' && <RecognitionReports />}<Panel title="Expedientes de Homologación y Reconocimiento" icon={FileText}><Field label="Buscar por estudiante o identificación"><input type="search" value={search} onChange={event => { setSearch(event.target.value); setPage(1) }} /></Field><Alert error={list.error} />{list.loading ? <Loading /> : !list.data?.data.length ? <Empty>No tienes expedientes electrónicos recibidos o pendientes. Los informes aparecerán después de su remisión autorizada.</Empty> : <div className="table-wrap"><table className="data-table"><thead><tr><th>Expediente</th><th>Estudiante</th><th>Carrera</th><th>Etapa</th><th /></tr></thead><tbody>{list.data.data.map(e => <NavigableRow key={e.id} label={`Abrir expediente ${e.solicitud_id}`} onOpen={() => navigate(`decanato/${e.solicitud_id}`)}><td>#{e.solicitud_id}<small className="cell-sub">{e.solicitud.tramite_proceso?.tipo_tramite?.nombre==='reconocimiento'?'Reconocimiento':'Homologación'}</small></td><td><span className="table-person"><span className="table-person-avatar" aria-hidden="true">{initials(e.solicitud.estudiante.nombres_completos)}</span><span>{e.solicitud.estudiante.nombres_completos}<small className="cell-sub">{e.solicitud.estudiante.cedula}</small></span></span></td><td>{e.solicitud.carrera.nombre}</td><td>{e.coordinador_recibido_at ? 'Proceso terminado' : labels[e.estado] ?? e.estado}</td><td><a className="btn btn-primary" href={href(`decanato/${e.solicitud_id}`)}>Abrir expediente</a></td></NavigableRow>)}</tbody></table></div>}<Pager meta={list.data ?? undefined} onPage={setPage} /></Panel></>
}

export function DecanatoDetail({ id, role }: { id: number; role: UserRole }) {
  const detail = useAsync(() => api<Detail>(`/decanato/solicitudes/${id}`), [id])
  const action = useAction({ persistErrors: true })
  const [preview, setPreview] = useState<{ id: number } | null>(null)
  const [reviewedId, setReviewedId] = useState<number | null>(null)
  const [confirmation, setConfirmation] = useState<{ action: string; label: string; body?: Record<string, unknown> } | null>(null)
  const [reason, setReason] = useState('')
  useEffect(() => { setReviewedId(null); setPreview(null); setConfirmation(null); setReason('') }, [id])
  const docs = detail.data?.documentos ?? []
  const report = docs.filter(doc => doc.tipo === 'informe').sort((a, b) => b.version - a.version)[0]
  const resolution = docs.filter(doc => doc.tipo === 'resolucion').sort((a, b) => b.version - a.version)[0]
  const currentDocuments = [report, resolution].filter((doc): doc is Doc => !!doc)
  const previousDocuments = docs.filter(doc => !currentDocuments.some(current => current.id === doc.id))
  const ask = (name: string, label: string, body?: Record<string, unknown>) => setConfirmation({ action: name, label, body })
  async function operate() {
    if (!confirmation) return
    const ok = await action.run(() => api(`/decanato/solicitudes/${id}/${confirmation.action}`, { method: 'POST', body: confirmation.body }), 'Operación guardada correctamente.')
    if (ok) { setConfirmation(null); setReason(''); await detail.reload() }
  }
  function openPdf(doc: Doc) { setPreview({ id: doc.id }) }
  if (detail.loading && !detail.data) return <Loading />
  if (!detail.data) return <Alert error={detail.error} onRetry={detail.reload} />
  const e = detail.data.data
  const state = e.estado
  const previewDoc = docs.find(doc => doc.id === preview?.id)
  const previewCanSign = !!previewDoc && (previewDoc.puede_preparar_firma_real || (!completed(previewDoc) && ((role === 'coordinador' && state === 'informe_pendiente_firma' && previewDoc.id === report?.id) || (role === 'decano' && state === 'resolucion_enviada' && previewDoc.id === resolution?.id))))
  const secret = role === 'secretaria'
  const finished = !!e.coordinador_recibido_at
  const next = finished ? 'Proceso terminado. El resultado está disponible en el panel del estudiante.' : state === 'informe_pendiente_firma' ? 'Siguiente paso: revisar y firmar el informe del Coordinador.' : state === 'informe_enviado' ? (secret ? 'Siguiente paso: revisa el informe y confirma su recepción.' : 'Siguiente paso: Secretaría confirma la recepción del informe.') : state === 'informe_recibido' || state === 'resolucion_devuelta' ? 'Siguiente paso: generar la resolución desde el informe técnico.' : state === 'resolucion_borrador' ? 'Siguiente paso: previsualizar la resolución y enviarla al Decano de la facultad.' : state === 'resolucion_enviada' ? 'Siguiente paso: el Decano revisa y firma la resolución.' : state === 'resolucion_firmada' ? 'Siguiente paso: Secretaría envía los documentos al Coordinador.' : 'Siguiente paso: el Coordinador confirma la recepción y termina el proceso.'
  return <div className="decanato-workspace"><PageHeader back="decanato" icon={FileText} kicker={`${e.solicitud.tramite_proceso?.tipo_tramite?.nombre === 'reconocimiento' ? 'RECONOCIMIENTO' : 'HOMOLOGACIÓN'} · EXPEDIENTE #${id}`} title={e.solicitud.estudiante.nombres_completos} subtitle={`${e.solicitud.carrera.nombre} · ${finished ? 'Proceso terminado' : secret && state === 'informe_enviado' ? 'Informe por recibir' : state === 'resolucion_firmada' && e.es_demostracion ? 'Resolución lista para remitir' : labels[state] ?? state}`} /><Alert error={action.error ?? detail.error} message={action.message} />
    <div className="workflow-next" role="status"><Info size={24} aria-hidden="true" /><div><strong>{next}</strong></div></div>
    {confirmation && <Panel title="Revisar operación antes de confirmar" icon={ClipboardCheck}><strong>{confirmation.label}</strong><p>Expediente #{id} · {e.solicitud.estudiante.nombres_completos}. La operación quedará registrada en el historial.</p><div className="form-actions"><button className="btn btn-outline" disabled={action.busy} onClick={() => setConfirmation(null)}>Volver</button><button className="btn btn-primary" disabled={action.busy} onClick={() => void operate()}>Confirmar operación</button></div></Panel>}
    <Panel title="Documentos del trámite" icon={FileText} actions={<span className="document-count"><FileText size={15} aria-hidden="true" />{currentDocuments.length} {currentDocuments.length === 1 ? 'documento' : 'documentos'}</span>}>
      <DocumentTable docs={currentDocuments} busy={action.busy} onPreview={openPdf} onDownload={doc => { void action.run(() => download(`/decanato/solicitudes/${id}/documentos/${doc.id}/pdf`, `${doc.tipo}-${id}-${doc.id}.pdf`)) }} />
      {previousDocuments.length > 0 && <details className="workflow-secondary"><summary>Ver documentos anteriores ({previousDocuments.length})</summary><DocumentTable docs={previousDocuments} busy={action.busy} previous onPreview={openPdf} onDownload={doc => { void action.run(() => download(`/decanato/solicitudes/${id}/documentos/${doc.id}/pdf`, `${doc.tipo}-${id}-${doc.id}.pdf`)) }} /></details>}
    </Panel>
    {previewDoc && <DocumentPreviewDialog key={previewDoc.id} id={previewDoc.id} title={previewDoc.tipo === 'informe' ? 'Informe técnico' : 'Resolución'} previewPath={`/decanato/solicitudes/${id}/documentos/${previewDoc.id}/pdf`} canSign={previewCanSign} prepareDemo={!!previewDoc.puede_preparar_firma_real} requestId={role === 'coordinador' && previewDoc.tipo === 'informe' ? id : undefined} sendToSecretariat={role === 'coordinador' && previewDoc.tipo === 'informe'} onClose={() => setPreview(null)} onChanged={() => void detail.reload()} onViewed={() => setReviewedId(previewDoc.id)} />}
    {role === 'coordinador' && (state === 'informe_pendiente_firma' || report?.puede_preparar_firma_real) && <Panel title="Enviar informe a Secretaría" icon={Send}>{report && (!completed(report) || report.puede_preparar_firma_real) && <DocumentSignature key={report.id} id={report.id} label="Firmar informe" requestId={id} prepareDemo={!!report.puede_preparar_firma_real} sendToSecretariat available={detail.data.firma_disponible} onSigned={() => { setPreview(null); void detail.reload() }} />}<div className="decanato-actions"><button className="btn btn-primary" disabled={action.busy || !completed(report) || !!report?.puede_preparar_firma_real} onClick={() => ask('remitir-informe', 'Enviar informe a Secretaría')}><Send size={16} />Enviar informe firmado</button></div></Panel>}
    {secret && state === 'informe_enviado' && <Panel title="Confirmar recepción" icon={ClipboardCheck}><button className="btn btn-primary" disabled={action.busy} onClick={() => ask('recibir-informe', 'Confirmar recepción electrónica del informe')}>Confirmar recepción del informe</button></Panel>}
    {secret && ['informe_recibido', 'resolucion_devuelta'].includes(state) && <Panel title="Generar resolución" icon={FileText}><p>Se usará el resultado del informe técnico y los datos del expediente.</p><button className="btn btn-primary" disabled={action.busy} onClick={() => ask('generar-resolucion', 'Generar resolución desde el informe técnico')}>Generar resolución automáticamente</button></Panel>}
    {secret && state === 'resolucion_borrador' && <Panel title="Enviar resolución al Decano" icon={Send}><p>{detail.data.decanos.length === 1 ? `Destinatario: ${detail.data.decanos[0].nombres_completos}, Decano de la facultad.` : 'Solicita al Administrador asignar un único Decano activo a esta facultad.'}</p><div className="form-actions"><button className="btn btn-outline" disabled={action.busy || !resolution?.pdf_disponible} onClick={() => resolution && openPdf(resolution)}><Eye size={16} />Previsualizar resolución</button><button className="btn btn-primary" disabled={action.busy || detail.data.decanos.length !== 1 || reviewedId !== resolution?.id} onClick={() => ask('remitir-decano', 'Enviar informe y resolución al Decano de la facultad')}>Enviar resolución al Decano</button></div>{reviewedId !== resolution?.id && <p className="field-hint">Previsualiza la resolución antes de enviarla.</p>}</Panel>}
    {role === 'decano' && state === 'resolucion_enviada' && resolution && <Panel title="Revisión y firma del Decano" icon={ClipboardCheck}><p>Previsualiza la resolución. Al completar la firma quedará disponible para Secretaría.</p>{reviewedId === resolution.id ? <DocumentSignature key={resolution.id} id={resolution.id} available={detail.data.firma_disponible} onSigned={() => void detail.reload()} /> : <button className="btn btn-primary" disabled={action.busy} onClick={() => void openPdf(resolution)}><Eye size={16} />Previsualizar resolución para firmar</button>}<details className="workflow-secondary"><summary>Devolver a Secretaría con observaciones</summary><Field label="Motivo de devolución"><textarea minLength={5} maxLength={2000} value={reason} onChange={event => setReason(event.target.value)} /></Field><button className="btn btn-outline" disabled={action.busy || reason.trim().length < 5} onClick={() => ask('devolver', 'Devolver resolución para corrección', { motivo: reason })}>Revisar devolución a Secretaría</button></details></Panel>}
    {secret && state === 'resolucion_firmada' && <Panel title="Enviar documentos al Coordinador" icon={Send}><p>La resolución ya fue devuelta por el Decano. Envía el informe técnico y la resolución al Coordinador para finalizar.</p><button className="btn btn-primary" disabled={action.busy || !completed(resolution)} onClick={() => ask('remitir-final', 'Enviar los documentos al Coordinador para su recepción final')}>Revisar remisión final</button></Panel>}
    {role === 'coordinador' && state === 'documentos_remitidos' && !finished && <Panel title="Finalizar proceso" icon={CheckCircle2}><p>Confirma la recepción del informe y la resolución. El estudiante verá el proceso terminado y podrá consultar sus documentos.</p><button className="btn btn-primary" disabled={action.busy} onClick={() => ask('recibir-final', 'Confirmar recepción y terminar el proceso del estudiante')}>Confirmar recepción final y terminar proceso</button></Panel>}
    <Panel title="Historial del circuito electrónico" icon={History}>{detail.data.eventos.length ? <div className="table-wrap"><table className="data-table"><thead><tr><th>Usuario</th><th>Detalle</th><th>Fecha</th></tr></thead><tbody>{detail.data.eventos.map(event => <tr key={event.id}><td><span className="decanato-history-person"><span className="decanato-history-avatar"><UserRound size={17} /></span><strong>{event.responsable}</strong></span></td><td>{event.observacion}</td><td>{formatDate(event.created_at, true)}</td></tr>)}</tbody></table></div> : <Empty>Aún no hay movimientos registrados para este expediente.</Empty>}</Panel>
  </div>
}

function RecognitionReports() {
  const scope = useCoordinatorCareer()
  const careerId = scope?.careerId
  const [page, setPage] = useState(1)
  const list = useAsync(() => api<{ data: { id: number; estudiante: { nombres_completos: string }; carrera?: { nombre: string }; estado_actual?: { nombre: string } }[]; last_page: number; total: number }>('/coordinator/solicitudes', { query: { tipo_tramite: 'reconocimiento', carrera: careerId || undefined, page } }), [careerId, page])
  return <Panel title="Informes de Reconocimiento" icon={FileText}><p>Abre un expediente para preparar o firmar su informe.</p><Alert error={list.error} />{list.loading ? <Loading /> : !list.data?.data.length ? <Empty>No tienes procesos de Reconocimiento en esta carrera.</Empty> : <><div className="table-wrap"><table className="data-table"><thead><tr><th>Estudiante</th><th>Carrera</th><th>Revisión</th><th>Informe</th></tr></thead><tbody>{list.data.data.map(item => <tr key={item.id}><td>{item.estudiante.nombres_completos}</td><td>{item.carrera?.nombre}</td><td>{item.estado_actual?.nombre}</td><td><a className="btn btn-outline" href={href(`solicitudes/${item.id}`)}>Abrir revisión e informe</a></td></tr>)}</tbody></table></div><Pager meta={{ current_page: page, last_page: list.data.last_page, total: list.data.total }} onPage={setPage} /></>}</Panel>
}
