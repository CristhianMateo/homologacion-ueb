'use client'

import { FormEvent, useEffect, useState } from 'react'
import { ArrowRight, CheckCircle2, FileCheck2, FileText, Inbox, Info, Search, Send, X } from 'lucide-react'
import { api } from '@/lib/api'
import { href, navigate } from '@/lib/router'
import { initials } from '@/lib/format'
import { Alert, Field, Loading, NavigableRow, PageHeader, Pager, Panel, useAsync } from '@/components/app/ui'

type ElectronicCase = { es_demostracion?:boolean; id: number; solicitud_id: number; estado: string; solicitud: { tramite_proceso?:{tipo_tramite?:{nombre:string}}; estudiante: { nombres_completos: string; cedula: string }; carrera: { nombre: string } } }
type CasePage = { data: ElectronicCase[]; current_page: number; last_page: number; total: number }
const stages: Record<string, { label: string; next: string; tone: string }> = {
  informe_enviado: { label: 'Informe por recibir', next: 'Confirmar recepción del informe firmado', tone: 'amber' },
  informe_recibido: { label: 'Informe recibido', next: 'Generar resolución automáticamente', tone: 'blue' },
  resolucion_borrador: { label: 'Resolución en borrador', next: 'Revisar y remitir al Decano', tone: 'blue' },
  resolucion_enviada: { label: 'En revisión del Decano', next: 'Esperar revisión y firma del Decano', tone: 'purple' },
  resolucion_devuelta: { label: 'Devuelta para corrección', next: 'Corregir y guardar una nueva versión', tone: 'red' },
  resolucion_firmada: { label: 'Resolución firmada', next: 'Revisar y remitir los documentos finales', tone: 'green' },
  documentos_remitidos: { label: 'Documentos remitidos', next: 'Consultar documentos e historial', tone: 'green' },
}

export function SecretaryElectronicInbox() {
  const [draft, setDraft] = useState('')
  const [search, setSearch] = useState('')
  const [page, setPage] = useState(1)
  const list = useAsync(() => api<CasePage>('/decanato/expedientes', { query: { search, page }, fresh: true }), [search, page])
  useEffect(() => {
    const refresh = () => { if (document.visibilityState === 'visible') void list.reload() }
    const timer = window.setInterval(refresh, 15000)
    window.addEventListener('focus', refresh)
    return () => { window.clearInterval(timer); window.removeEventListener('focus', refresh) }
  }, [list.reload])
  function submit(event: FormEvent) { event.preventDefault(); setSearch(draft.trim()); setPage(1) }

  return <div className="secretary-electronic-inbox">
    <PageHeader icon={FileCheck2} kicker="SECRETARÍA DEL DECANATO" title="Informes y resoluciones" />
    <section className="secretary-inbox-explainer" aria-label="Funcionamiento de la bandeja"><div className="secretary-explainer-icon"><FileText size={26} aria-hidden="true" /></div><div><h3>Bandeja de Homologación y Reconocimiento</h3><p>Aquí aparecen los informes que el Coordinador ya firmó y remitió a tu Secretaría. Desde cada expediente puedes continuar la siguiente acción autorizada y consultar sus documentos e historial.</p></div></section>
    <ol className="secretary-electronic-steps" aria-label="Circuito de informes y resoluciones">{[
      { title: 'Recibir informe', description: 'Remitido y firmado por Coordinación', icon: Inbox },
      { title: 'Generar resolución', description: 'Se completa desde el informe técnico', icon: FileText },
      { title: 'Revisión y firma', description: 'A cargo del Decano responsable', icon: FileCheck2 },
      { title: 'Remitir documentos', description: 'Informe y resolución al Coordinador', icon: Send },
    ].map(({ title, description, icon: Icon }, index) => <li key={title}><span><Icon size={19} aria-hidden="true" /></span><div><small>PASO {index + 1}</small><strong>{title}</strong><p>{description}</p></div></li>)}</ol>
    <Panel className="secretary-inbox-panel" title="Expedientes electrónicos" actions={<span className="secretary-total" aria-live="polite">{list.loading ? 'Consultando…' : list.data?.total !== undefined ? `${list.data.total} ${list.data.total === 1 ? 'expediente' : 'expedientes'}` : 'Sin información'}</span>}>
      <form className="secretary-inbox-search" onSubmit={submit}>
        <Field label="Buscar expediente"><div className="secretary-search-input"><Search size={18} aria-hidden="true" /><input type="search" maxLength={120} placeholder="Nombre del estudiante o identificación" value={draft} onChange={event => setDraft(event.target.value)} /></div></Field>
        <button type="submit" className="btn btn-primary"><Search size={16} aria-hidden="true" />Buscar</button>
        {(draft || search) && <button type="button" className="btn btn-ghost" onClick={() => { setDraft(''); setSearch(''); setPage(1) }}><X size={15} />Limpiar</button>}
      </form>
      <Alert error={list.error} onRetry={list.reload} />
      {list.loading ? <Loading text="Consultando expedientes electrónicos…" /> : list.data?.data.length ? <div className="table-wrap"><table className="data-table secretary-electronic-table"><thead><tr><th>Expediente</th><th>Estudiante</th><th>Carrera</th><th>Etapa y siguiente paso</th><th /></tr></thead><tbody>{list.data.data.map(item => {
        const stage = stages[item.estado]
        return <NavigableRow key={item.id} label={`Abrir expediente ${item.solicitud_id}`} onOpen={() => navigate(`decanato/${item.solicitud_id}`)}><td><span className="secretary-case-number">#{item.solicitud_id}</span><small className="cell-sub">{item.solicitud.tramite_proceso?.tipo_tramite?.nombre==='reconocimiento'?'Reconocimiento':'Homologación'}</small></td><td><span className="table-person"><span className="table-person-avatar" aria-hidden="true">{initials(item.solicitud.estudiante.nombres_completos)}</span><span><strong>{item.solicitud.estudiante.nombres_completos}</strong><small className="cell-sub">{item.solicitud.estudiante.cedula}</small></span></span></td><td>{item.solicitud.carrera.nombre}</td><td><span className={`secretary-stage secretary-stage-${stage?.tone ?? 'blue'}`}>{item.es_demostracion&&item.estado==='resolucion_firmada'?'Resolución lista para remitir':stage?.label ?? item.estado}</span><small className="cell-sub">{stage?.next ?? 'Consultar la acción autorizada del expediente'}</small></td><td><a className="btn btn-outline" href={href(`decanato/${item.solicitud_id}`)}>Abrir expediente <ArrowRight size={15} aria-hidden="true" /></a></td></NavigableRow>
      })}</tbody></table></div> : !list.error && <div className="secretary-inbox-empty" role="status"><span><Inbox size={32} aria-hidden="true" /></span><h3>{search ? 'No encontramos expedientes con esa búsqueda' : 'Aún no tienes informes remitidos'}</h3><p>{search ? 'Prueba con el nombre completo, apellidos o identificación del estudiante.' : 'Los expedientes aparecerán cuando el Coordinador firme el informe y lo remita a tu Secretaría.'}</p>{!search && <div><Info size={16} aria-hidden="true" /><span>Si el trámite sigue en recepción o revisión académica, puedes consultarlo en Recepción y seguimiento.</span></div>}<a className="btn btn-outline" href={href('solicitudes')}>Ver recepción y seguimiento <ArrowRight size={15} /></a></div>}
      <Pager meta={list.data ?? undefined} onPage={setPage} />
    </Panel>
    <p className="secretary-scope-note"><CheckCircle2 size={15} aria-hidden="true" />Se muestran los informes remitidos de las carreras autorizadas de tu facultad.</p>
  </div>
}
