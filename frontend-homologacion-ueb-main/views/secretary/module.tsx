'use client'

import { ReactNode } from 'react'
import { ArrowRight, CalendarDays, ClipboardCheck, FileText, Inbox } from 'lucide-react'
import { api } from '@/lib/api'
import { href, navigate } from '@/lib/router'
import { Alert, Empty, Loading, NavigableRow, Panel, StatusPill, useAsync } from '@/components/app/ui'

type Request = { id: number; estudiante?: { nombres_completos: string; cedula: string }; carrera?: { nombre: string }; ultimo_historial_estado?: { estado_solicitud?: { nombre: string } } }
type RequestPage = { data: Request[]; total: number }

function SecretaryHome() {
  const requests = useAsync(() => api<RequestPage>('/secretary/solicitudes'), [])
  const reception = useAsync(() => api<RequestPage>('/secretary/solicitudes', { query: { estado: 'en_recepcion' } }), [])
  const electronic = useAsync(() => api<{ total: number }>('/decanato/expedientes'), [])
  const metrics = [
    { label: 'Expedientes registrados', value: requests.data?.total, detail: 'De tus carreras autorizadas', icon: ClipboardCheck, tone: 'blue' },
    { label: 'En recepción documental', value: reception.data?.total, detail: 'Pendientes de recepción y remisión', icon: Inbox, tone: 'amber' },
    { label: 'Expedientes electrónicos', value: electronic.data?.total, detail: 'Informes remitidos a tu Secretaría', icon: FileText, tone: 'green' },
  ]
  return <div className="secretary-home">
    <section className="admin-welcome"><div><p className="section-kicker">SECRETARÍA DEL DECANATO</p><h1>Panel de Secretaría</h1><p>Registro, recepción y seguimiento de los procesos de Homologación de la UEB.</p></div><div className="admin-date"><CalendarDays size={23} aria-hidden="true" /><div><span>Fecha</span><time>{new Date().toLocaleDateString('es-EC', { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'America/Guayaquil' })}</time></div></div></section>
    <Alert error={requests.error} onRetry={requests.reload} /><Alert error={reception.error} onRetry={reception.reload} /><Alert error={electronic.error} onRetry={electronic.reload} />
    <div className="admin-metrics secretary-metrics">{metrics.map(({ label, value, detail, icon: Icon, tone }) => <article className={`admin-stat admin-tone-${tone}`} key={label}><div className="admin-stat-icon"><Icon size={25} aria-hidden="true" /></div><div><p>{label}</p><strong>{value === undefined ? '—' : value.toLocaleString('es-EC')}</strong><small>{detail}</small></div></article>)}</div>
    <section className="secretary-process-guide" aria-label="Etapas de Secretaría"><div><span>01</span><strong>Registrar homologación</strong><p>Seleccionar al estudiante y abrir su expediente.</p></div><div><span>02</span><strong>Recibir y dar seguimiento</strong><p>Registrar documentos y remitir a Coordinación.</p></div><div><span>03</span><strong>Tramitar informes y resoluciones</strong><p>Continuar el circuito de Consejo y Decanato.</p></div></section>
    <Panel className="secretary-recent-panel" title="Expedientes registrados recientemente" actions={<a className="btn btn-ghost" href={href('solicitudes')}>Ver todos <ArrowRight size={15} /></a>}>
      {requests.loading ? <Loading /> : requests.data?.data.length ? <div className="table-wrap"><table className="data-table"><thead><tr><th>Expediente</th><th>Estudiante</th><th>Carrera</th><th>Etapa</th><th /></tr></thead><tbody>{requests.data.data.slice(0, 5).map(request => <NavigableRow key={request.id} label={`Abrir expediente ${request.id}`} onOpen={() => navigate(`solicitudes/${request.id}`)}><td><span className="secretary-case-number">#{request.id}</span></td><td><strong>{request.estudiante?.nombres_completos}</strong><small className="cell-sub">{request.estudiante?.cedula}</small></td><td>{request.carrera?.nombre}</td><td><StatusPill estado={request.ultimo_historial_estado?.estado_solicitud?.nombre} /></td><td><a className="btn btn-ghost" href={href(`solicitudes/${request.id}`)}>Ver expediente <ArrowRight size={14} /></a></td></NavigableRow>)}</tbody></table></div> : !requests.error && <Empty>Aún no hay expedientes registrados en tus carreras autorizadas.</Empty>}
    </Panel>
  </div>
}

export function SecretaryModule({section, children}:{section?:string;children?:ReactNode}) {
  return <div className="secretary-workspace" data-section={section ?? 'inicio'}>{children ?? <SecretaryHome />}</div>
}
