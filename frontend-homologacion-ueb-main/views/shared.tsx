'use client'

import { useCoordinatorCareer } from '@/components/app/coordinator-career'
import { RecognitionCycles } from './coordinator/recognition-cycles'
import { FormEvent, useEffect, useState } from 'react'
import { ArrowRight, Search, ClipboardCheck, GraduationCap } from 'lucide-react'
import { api, Paginated, SolicitudResumen } from '@/lib/api'
import { estadoLabels, formatDate, initials } from '@/lib/format'
import { href, navigate } from '@/lib/router'
import { Alert, Empty, Loading, NavigableRow, PageHeader, Pager, Panel, StatusPill, useAsync } from '@/components/app/ui'

/** Listado de solicitudes para Administrador (/admin) y Coordinador (/coordinator). */
export function SolicitudesList({ base, careers, procedure }: { base: '/admin' | '/coordinator'; careers?: { id: number; nombre: string }[]; procedure?: 'homologacion'|'reconocimiento' }) {
  const scope = useCoordinatorCareer()
  const career = base === '/coordinator' && scope ? scope.careerId : ''
  useEffect(() => { setPage(1) }, [career])
  const [filters, setFilters] = useState({ estado: '', carrera: '', estudiante: '' })
  const [draft, setDraft] = useState(filters.estudiante)
  const [page, setPage] = useState(1)
  const list = useAsync(() => api<Paginated<SolicitudResumen>>(`${base}/solicitudes`, { query: { ...filters, carrera: base === '/coordinator' && scope ? career : filters.carrera, page, tipo_tramite:procedure }, fresh:true }), [base, filters, page, procedure, career])

  function search(event: FormEvent) {
    event.preventDefault()
    setFilters({ ...filters, estudiante: draft })
    setPage(1)
  }

  return (
    <>
      <PageHeader icon={ClipboardCheck} kicker="EXPEDIENTES" title={procedure==='homologacion'?'Homologación':procedure==='reconocimiento'?'Reconocimiento':'Solicitudes'} actions={procedure==='reconocimiento'?<a className="btn btn-primary" href={href('iniciar-reconocimiento')}>Iniciar reconocimiento</a>:null} subtitle={procedure === 'reconocimiento' && base === '/coordinator' ? 'Organiza a tus estudiantes por ciclo e inicia o continúa su análisis académico.' : base === '/coordinator' ? 'Solicitudes de las carreras que coordinas.' : 'Todas las solicitudes del sistema.'} />
      {procedure === 'reconocimiento' && base === '/coordinator' && <RecognitionCycles />}
      <Panel title={procedure === 'reconocimiento' ? 'Expedientes de reconocimiento registrados' : undefined}>
        <form className="toolbar" onSubmit={search}>
          <div className="search-input"><Search size={15} /><input placeholder="Buscar por estudiante" value={draft} onChange={(e) => setDraft(e.target.value)} /></div>
          <select value={filters.estado} onChange={(e) => { setFilters({ ...filters, estado: e.target.value }); setPage(1) }} aria-label="Estado">
            <option value="">Todos los estados</option>
            {Object.entries(estadoLabels).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
          </select>
          {careers && careers.length > 1 && (
            <select value={base === '/coordinator' && scope ? career : filters.carrera} onChange={(e) => { if(base === '/coordinator' && scope)scope.setCareerId(e.target.value);setFilters({ ...filters, carrera: e.target.value }); setPage(1) }} aria-label="Carrera">
              <option value="">Todas mis carreras</option>
              {careers.map((c) => <option key={c.id} value={c.id}>{c.nombre}</option>)}
            </select>
          )}
          <button className="btn btn-outline">Buscar</button>
        </form>
        <Alert error={list.error} onRetry={list.reload} />
        {list.loading || list.refreshing ? <Loading /> : list.data?.data.length ? (
          <div className="table-wrap"><table className="data-table">
            <thead><tr><th>#</th><th>Estudiante</th><th>Carrera de destino</th><th>Institución de origen</th>{base === '/admin' && <th>Coordinador responsable</th>}<th>Creada</th><th>Estado</th><th /></tr></thead>
            <tbody>{list.data.data.map((s) => (
              <NavigableRow key={s.id} label={`Abrir solicitud ${s.id}`} onOpen={() => navigate(`solicitudes/${s.id}`)}>
                <td>{s.id}</td><td><span className="table-person"><span className="table-person-avatar" aria-hidden="true">{initials(s.estudiante?.nombres_completos ?? "")}</span><span><strong>{s.estudiante?.nombres_completos}</strong><small className="cell-sub">{s.estudiante?.cedula}</small></span></span></td><td>{s.carrera?.nombre ?? '—'}</td><td>{s.procedencia_estudios}</td>
                {base === '/admin' && <td>{s.coordinador?.nombres_completos ?? '—'}</td>}
                <td>{formatDate(s.created_at)}</td><td><StatusPill estado={s.estado_actual?.nombre} /></td>
                <td><a className="row-arrow" href={href(`solicitudes/${s.id}`)} aria-label={`Abrir solicitud ${s.id}`}><ArrowRight size={16} /></a></td>
              </NavigableRow>
            ))}</tbody>
          </table></div>
        ) : <Empty>No hay solicitudes que coincidan con los filtros.</Empty>}
        <Pager meta={list.data?.meta} onPage={setPage} />
      </Panel>
    </>
  )
}

type Estudiante = { id: number; nombres_completos: string; cedula: string; email: string; numero_celular: string | null; cuenta_activa: boolean; procesos_registrados?: number; procesos_finalizados?: number }

export function EstudiantesList({ base }: { base: '/admin' | '/coordinator' }) {
  const [provenance, setProvenance] = useState('')
  const [search, setSearch] = useState('')
  const [draft, setDraft] = useState('')
  const [page, setPage] = useState(1)
  const list = useAsync(() => api<Paginated<Estudiante>>(`${base}/students`, { query: { search, procedencia: provenance, sort: "apellidos", page } }), [base, search, provenance, page])

  return (
    <>
      <PageHeader icon={GraduationCap} kicker="COMUNIDAD" title="Estudiantes" subtitle={base === '/coordinator' ? 'Estudiantes asignados a tus carreras.' : 'Estudiantes registrados en el sistema.'} />
      <Panel>
        <form className="toolbar" onSubmit={(e) => { e.preventDefault(); setSearch(draft); setPage(1) }}>
          <div className="search-input"><Search size={15} /><input placeholder="Nombre, cédula o correo" value={draft} onChange={(e) => setDraft(e.target.value)} /></div>
          <select aria-label="Procedencia de estudiantes" value={provenance} onChange={e=>{setProvenance(e.target.value);setPage(1)}}><option value="">Todas las procedencias</option><option value="interna">Estudios de origen en la UEB</option><option value="externa">Otra institución</option></select><button className="btn btn-outline">Buscar</button>
        </form>
        <Alert error={list.error} onRetry={list.reload} />
        {list.loading && !list.data ? <Loading /> : list.data?.data.length ? (
          <div className="table-wrap"><table className="data-table">
            <thead><tr><th>Nombre</th><th>Cédula</th><th>Correo</th><th>Celular</th><th>Procesos registrados</th><th>Cuenta</th></tr></thead>
            <tbody>{list.data.data.map((s) => <tr key={s.id}><td><strong>{s.nombres_completos}</strong></td><td>{s.cedula}</td><td>{s.email}</td><td>{s.numero_celular ?? '—'}</td><td>{s.procesos_registrados ?? 0}<small className="cell-description">{s.procesos_finalizados ?? 0} finalizados</small></td><td><span className={`badge ${s.cuenta_activa ? 'badge-ok' : 'badge-off'}`}>{s.cuenta_activa ? 'Activa' : 'Inactiva'}</span></td></tr>)}</tbody>
          </table></div>
        ) : <Empty>No se encontraron estudiantes.</Empty>}
        <Pager meta={list.data?.meta} onPage={setPage} />
      </Panel>
    </>
  )
}
