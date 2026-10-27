'use client'
import { FormEvent, useEffect, useState } from 'react'
import { ArrowRight, Check, FolderOpen, GraduationCap, Layers, RotateCcw, Search, Users, X } from 'lucide-react'
import { api } from '@/lib/api'
import { href } from '@/lib/router'
import { Alert, Empty, Loading, Panel, Pager, useAction, useAsync } from '@/components/app/ui'

type Career = { id: number; nombre: string; numero_ciclos?: number; facultad_id?:number|null }
type Student = { id: number; nombres: string; apellidos: string; cedula: string; email: string; ciclo_academico: number | null; carrera?: Career; reconocimiento_activo_id?: number | null }
type StudentPage = { data: Student[]; current_page: number; last_page: number; total: number }
type CycleSummary = { total: number; con_ciclo: number; sin_ciclo: number; ciclos: { ciclo: number; total: number }[] }

function initialFilter(name: string) {
  return typeof window === 'undefined' ? '' : new URLSearchParams(window.location.hash.split('?')[1] ?? '').get(name) ?? ''
}

export function RecognitionCycles() {
  const [cycle, setCycle] = useState(() => /^(?:[1-9]|10|none)$/.test(initialFilter('ciclo')) ? initialFilter('ciclo') : 'all')
  const [career, setCareer] = useState(() => /^\d+$/.test(initialFilter('carrera')) ? initialFilter('carrera') : '')
  const [faculty,setFaculty]=useState('')
  const [search, setSearch] = useState('')
  const [draft, setDraft] = useState('')
  const [page, setPage] = useState(1)
  const [pageSize, setPageSize] = useState(20)
  const [revision, setRevision] = useState(0)
  const [selected, setSelected] = useState<Record<number, Student>>({})
  const [target, setTarget] = useState('')
  const [confirming, setConfirming] = useState(false)
  const action = useAction()
  const catalog = useAsync(() => api<{data: {carreras: Career[];facultades?:{id:number;nombre:string}[]}}>('/coordinator/student-register/catalog').then(result => result.data), [])
  const careers = catalog.data?.carreras ?? []
  useEffect(()=>{if(career&&!faculty){const id=careers.find(item=>item.id===Number(career))?.facultad_id;if(id)setFaculty(String(id))}},[careers,career,faculty])
  const visibleCareers = career ? careers.filter(item => item.id === Number(career)) : faculty ? careers.filter(item=>item.facultad_id===Number(faculty)) : careers
  const cycleCount = Math.max(1, ...(visibleCareers.length ? visibleCareers.map(item => item.numero_ciclos ?? 10) : [10]))
  const summaryKey = JSON.stringify([faculty,career, search, revision])
  const queryKey = JSON.stringify([faculty,cycle, career, search, page, pageSize, revision])
  const summary = useAsync(() => api<{data: CycleSummary}>('/coordinator/student-register/cycle-summary', { query: { facultad_id:faculty,carrera_id: career, search }, fresh: true }).then(result => ({ key: summaryKey, result: result.data })), [faculty,career, search, revision])
  const students = useAsync(() => api<StudentPage>('/coordinator/student-register', { query: { ciclo: cycle === 'all' || cycle === 'none' ? undefined : cycle, sin_ciclo: cycle === 'none' ? 1 : undefined, facultad_id:faculty,carrera_id: career, search, page, per_page: pageSize }, fresh: true }).then(result => ({ key: queryKey, result })), [faculty,cycle, career, search, page, pageSize, revision])
  const totals = summary.data?.key === summaryKey ? summary.data.result : null
  const current = students.data?.key === queryKey ? students.data.result : null
  const loading = students.loading || students.refreshing || (!current && !students.error)
  const rows = current?.data ?? []
  const chosen = Object.values(selected)
  const selectedCycleCount = Math.min(10, ...chosen.map(student => student.carrera?.numero_ciclos ?? 10))
  const allOnPage = rows.length > 0 && rows.every(student => !!selected[student.id])
  const title = cycle === 'all' ? 'Todos los estudiantes' : cycle === 'none' ? 'Estudiantes sin ciclo confirmado' : `Estudiantes del ciclo ${cycle}`

  function clearSelection() { setSelected({}); setTarget(''); setConfirming(false) }
  function changeCycle(value: string) { setCycle(value); setPage(1); clearSelection(); action.setError(null); action.setMessage('') }
  function toggle(student: Student) {
    setSelected(previous => { const next = { ...previous }; if (next[student.id]) delete next[student.id]; else next[student.id] = student; return next })
    setTarget(''); setConfirming(false)
  }
  function togglePage() {
    setSelected(previous => { const next = { ...previous }; for (const student of rows) { if (allOnPage) delete next[student.id]; else next[student.id] = student }; return next })
    setTarget(''); setConfirming(false)
  }
  function find(event: FormEvent) {
    event.preventDefault(); setSearch(draft.trim()); setPage(1); clearSelection(); action.setError(null)
  }
  async function assign(event: FormEvent) {
    event.preventDefault()
    if (!chosen.length || !target) return
    if (!confirming) { setConfirming(true); return }
    const result = await action.run(() => api<{message: string}>('/coordinator/student-register/cycles', { method: 'PATCH', body: { registros: chosen.map(student => ({ id: student.id, ciclo_actual: student.ciclo_academico ?? null })), ciclo_academico: target === 'none' ? null : Number(target), confirmar: true } }))
    if (result) { clearSelection(); setPage(1); setRevision(value => value + 1); action.setMessage(result.message) }
    else setConfirming(false)
  }

  return <Panel title="Reconocimiento por ciclos" className="recognition-register" actions={<span className="recognition-register-label"><GraduationCap size={16} aria-hidden="true" /> Padrón de estudiantes</span>}>
    <p className="recognition-intro">Filtra por ciclo, elige al estudiante y continúa con su reconocimiento. Si aún no tiene ciclo, puedes asignarlo desde esta pantalla.</p>
    <div className="recognition-overview" aria-label="Resumen del padrón">
      <div><span className="recognition-stat-icon"><Users size={20} aria-hidden="true" /></span><div><strong>{totals?.total ?? '—'}</strong><span>Estudiantes{search ? ' encontrados' : ''}</span></div></div>
      <div><span className="recognition-stat-icon"><Layers size={20} aria-hidden="true" /></span><div><strong>{totals?.con_ciclo ?? '—'}</strong><span>Con ciclo confirmado</span></div></div>
      <div className={totals?.sin_ciclo ? 'recognition-stat-pending' : ''}><span className="recognition-stat-icon"><GraduationCap size={20} aria-hidden="true" /></span><div><strong>{totals?.sin_ciclo ?? '—'}</strong><span>Pendientes de asignar ciclo</span></div></div>
    </div>
    <Alert error={catalog.error ?? summary.error} onRetry={() => { void catalog.reload(); setRevision(value => value + 1) }} />
    <form className="recognition-filters" onSubmit={find}>
      <div className="search-input"><Search size={18} aria-hidden="true" /><input aria-label="Buscar estudiantes del padrón" type="search" maxLength={120} placeholder="Buscar por nombre, identificación o correo" value={draft} disabled={action.busy} onChange={event => setDraft(event.target.value)} /></div>
      <select aria-label="Facultad del padrón" value={faculty} disabled={action.busy||catalog.loading} onChange={event=>{setFaculty(event.target.value);setCareer('');setCycle('all');setPage(1);clearSelection()}}><option value="">Selecciona primero una facultad</option>{catalog.data?.facultades?.map(item=><option key={item.id} value={item.id}>{item.nombre}</option>)}</select>
      <select aria-label="Carrera del padrón" value={career} disabled={action.busy || catalog.loading || !faculty} onChange={event => { const value = event.target.value; setCareer(value); setPage(1); clearSelection(); if (value && Number(cycle) > (careers.find(item => item.id === Number(value))?.numero_ciclos ?? 10)) setCycle('all') }}><option value="">Todas las carreras de esta facultad</option>{careers.filter(item=>item.facultad_id===Number(faculty)).map(item => <option key={item.id} value={item.id}>{item.nombre}</option>)}</select>
      <button className="btn btn-primary" disabled={action.busy}>Buscar estudiantes</button>
      {(search || draft) && <button type="button" className="btn btn-ghost" disabled={action.busy} onClick={() => { setDraft(''); setSearch(''); setPage(1); clearSelection() }}>Limpiar búsqueda</button>}
    </form>
    {!!totals?.sin_ciclo && cycle !== 'none' && <div className="recognition-cycle-notice"><div><strong>{totals.sin_ciclo} estudiante{totals.sin_ciclo === 1 ? '' : 's'} sin ciclo confirmado</strong><p>Las listas de cada ciclo mostrarán a los estudiantes cuando les asignes su ciclo correspondiente.</p></div><button className="btn btn-outline" disabled={action.busy} onClick={() => changeCycle('none')}>Organizar estudiantes sin ciclo</button></div>}
    <Alert error={action.error} message={action.message} />
    <div className="recognition-cycle-layout">
      <nav aria-label="Ciclos académicos de Reconocimiento">
        <p className="recognition-cycle-nav-title">CICLOS ACADÉMICOS</p>
        {['all', ...Array.from({ length: cycleCount }, (_, index) => String(index + 1)), 'none'].map(value => {
          const label = value === 'all' ? 'Todos los estudiantes' : value === 'none' ? 'Sin ciclo confirmado' : `Ciclo ${value}`
          const count = value === 'all' ? totals?.total : value === 'none' ? totals?.sin_ciclo : totals?.ciclos?.find(item => item.ciclo === Number(value))?.total ?? (totals ? 0 : undefined)
          return <button type="button" key={value} data-cycle={value} className={`recognition-cycle-button ${cycle === value ? 'is-selected' : ''}`} aria-label={`${label}: ${count ?? 'cargando'} estudiantes`} aria-pressed={cycle === value} disabled={action.busy} onClick={() => changeCycle(value)}><span>{label}</span><span className="recognition-cycle-count" aria-hidden="true">{count ?? '—'}</span></button>
        })}
      </nav>
      <div className="recognition-cycle-content" aria-busy={loading}>
        <div className="recognition-students-head"><div><h4>{title}</h4><p>Selecciona un estudiante para abrir su trámite.</p></div><div className="recognition-list-tools"><button type="button" className="btn btn-ghost" disabled={action.busy || loading} onClick={() => { clearSelection(); action.setError(null); setRevision(value => value + 1) }}><RotateCcw size={14} aria-hidden="true" /> Actualizar lista</button><label>Mostrar <select aria-label="Estudiantes por página" value={pageSize} disabled={action.busy} onChange={event => { setPageSize(Number(event.target.value)); setPage(1); setConfirming(false) }}>{[20, 50, 100].map(size => <option key={size} value={size}>{size}</option>)}</select></label></div></div>
        {chosen.length > 0 && <form className="recognition-cycle-assignment" onSubmit={assign}>
          <div className="recognition-selection-head"><strong><Check size={17} aria-hidden="true" /> {chosen.length} estudiante{chosen.length === 1 ? '' : 's'} seleccionado{chosen.length === 1 ? '' : 's'}</strong><button type="button" className="btn btn-ghost" disabled={action.busy} onClick={clearSelection}><X size={15} aria-hidden="true" /> Quitar selección</button></div>
          <div className="recognition-assignment-controls"><label>Ciclo a asignar<select aria-label="Ciclo a asignar" required value={target} disabled={action.busy} onChange={event => { setTarget(event.target.value); setConfirming(false) }}><option value="">Selecciona un ciclo</option>{Array.from({ length: selectedCycleCount }, (_, index) => <option key={index + 1} value={index + 1}>Ciclo {index + 1}</option>)}<option value="none">Sin ciclo confirmado</option></select></label><button className="btn btn-primary" disabled={action.busy || !target}>{action.busy ? 'Guardando ciclos…' : confirming ? 'Confirmar asignación' : 'Revisar asignación'}</button>{confirming && <button type="button" className="btn btn-outline" disabled={action.busy} onClick={() => setConfirming(false)}>Cancelar asignación</button>}</div>
          {confirming && <p role="alert" className="recognition-assignment-review">Actualizarás {chosen.length} estudiante{chosen.length === 1 ? '' : 's'} a <strong>{target === 'none' ? 'Sin ciclo confirmado' : `Ciclo ${target}`}</strong>. Sus trámites anteriores conservarán el ciclo con el que se registraron.</p>}
        </form>}
        <Alert error={students.error} onRetry={() => { clearSelection(); setRevision(value => value + 1) }} />
        {!loading && rows.length > 0 && <label className="recognition-mobile-select-page"><input type="checkbox" aria-label="Seleccionar página de estudiantes" checked={allOnPage} disabled={action.busy} onChange={togglePage} /> Seleccionar los {rows.length} de esta página</label>}
        {loading ? <Loading text="Cargando estudiantes del ciclo…" /> : students.error ? null : rows.length ? <div className="table-wrap"><table className="data-table recognition-register-table"><thead><tr><th><input type="checkbox" aria-label="Seleccionar todos los estudiantes de esta página" checked={allOnPage} disabled={action.busy} onChange={togglePage} /></th><th>Estudiante</th><th>Ciclo</th><th>Reconocimiento</th><th><span className="sr-only">Continuar trámite</span></th></tr></thead><tbody>{rows.map(student => <tr key={student.id} className={selected[student.id] ? 'is-selected' : ''}>
          <td><input type="checkbox" aria-label={`Seleccionar a ${student.nombres} ${student.apellidos}`} checked={!!selected[student.id]} disabled={action.busy} onChange={() => toggle(student)} /></td>
          <td><strong className="recognition-student-name">{student.apellidos} {student.nombres}</strong><span className="recognition-student-detail">{student.cedula} · {student.carrera?.nombre}</span><span className="recognition-student-email">{student.email}</span></td>
          <td><span className={`recognition-cycle-badge ${student.ciclo_academico ? '' : 'is-pending'}`}>{student.ciclo_academico ? `Ciclo ${student.ciclo_academico}` : 'Sin ciclo'}</span></td>
          <td><span className={`recognition-process-state ${student.reconocimiento_activo_id ? 'is-active' : ''}`}>{student.reconocimiento_activo_id ? <><FolderOpen size={15} aria-hidden="true" /> En curso</> : 'Por iniciar'}</span></td>
          <td><a className={`btn ${student.reconocimiento_activo_id ? 'btn-primary' : 'btn-outline'}`} href={href(student.reconocimiento_activo_id ? `solicitudes/${student.reconocimiento_activo_id}` : `iniciar-reconocimiento?registro=${student.id}&ciclo=${encodeURIComponent(cycle)}&carrera=${encodeURIComponent(career)}`)}>{student.reconocimiento_activo_id ? 'Continuar reconocimiento' : 'Iniciar reconocimiento'}<ArrowRight size={15} aria-hidden="true" /></a></td>
        </tr>)}</tbody></table></div> : <Empty><strong>{search ? 'No se encontraron estudiantes con esa búsqueda.' : cycle === 'none' ? 'Todos los estudiantes tienen un ciclo confirmado.' : 'No hay estudiantes registrados en este ciclo.'}</strong><p>{cycle === 'all' ? 'Carga el padrón de tus carreras para comenzar.' : 'Puedes cambiar de ciclo o revisar los estudiantes sin ciclo confirmado.'}</p>{cycle !== 'all' && <button className="btn btn-outline" onClick={() => changeCycle(totals?.sin_ciclo ? 'none' : 'all')}>{totals?.sin_ciclo ? 'Ver estudiantes sin ciclo' : 'Ver todos los estudiantes'}</button>}</Empty>}
        {!loading && !students.error && <Pager meta={current ?? undefined} onPage={value => { setPage(value); setConfirming(false) }} />}
      </div>
    </div>
  </Panel>
}
