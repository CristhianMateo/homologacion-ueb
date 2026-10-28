'use client'

import { FormEvent, useState } from 'react'
import { ArrowRight, BookOpen, Check, FileSpreadsheet, Filter, Info, Plus, Search, SlidersHorizontal, X } from 'lucide-react'
import { api, Paginated } from '@/lib/api'
import { href, navigate } from '@/lib/router'
import { Alert, Field, fieldError, Loading, NavigableRow, PageHeader, Pager, Panel, useAction, useAsync } from '@/components/app/ui'
import { Malla } from '@/views/coordinator/catalogo'

type Faculty = { id: number; nombre: string; activa: boolean }
type Career = { id: number; nombre: string; facultad_id: number | null; activa: boolean; modalidades: Faculty[] }
type Catalog = { facultades: Faculty[]; carreras: Career[] }
type Selection = { facultad_id: string; carrera_id: string; modalidad_id: string }
const emptySelection: Selection = { facultad_id: '', carrera_id: '', modalidad_id: '' }

function AcademicSelection({ catalog, value, onChange, required = false, busy = false, error }: {
  catalog: Catalog; value: Selection; onChange: (value: Selection) => void; required?: boolean; busy?: boolean; error?: Error | null
}) {
  const careers = catalog.carreras.filter(career => career.facultad_id === Number(value.facultad_id) && (!required || career.activa))
  const modalities = careers.find(career => career.id === Number(value.carrera_id))?.modalidades.filter(modality => !required || modality.activa) ?? []
  const faculties = catalog.facultades.filter(faculty => !required || faculty.activa)
  return <>
    <Field label="Facultad" required={required} error={fieldError(error, 'facultad_id')}>
      <select name="facultad_id" aria-label="Facultad" required={required} disabled={busy} value={value.facultad_id} onChange={event => onChange({ facultad_id: event.target.value, carrera_id: '', modalidad_id: '' })}>
        <option value="">{required ? 'Selecciona una facultad' : 'Todas las facultades'}</option>
        {faculties.map(faculty => <option key={faculty.id} value={faculty.id}>{faculty.nombre}{faculty.activa ? '' : ' (inactiva)'}</option>)}
      </select>
    </Field>
    <Field label="Carrera" required={required} error={fieldError(error, 'carrera_id')} hint={!value.facultad_id ? required ? 'Selecciona primero una facultad.' : undefined : !careers.length ? 'Esta facultad no tiene carreras disponibles.' : undefined}>
      <select name="carrera_id" aria-label="Carrera" required={required} disabled={busy || !value.facultad_id} value={value.carrera_id} onChange={event => onChange({ ...value, carrera_id: event.target.value, modalidad_id: '' })}>
        <option value="">{required ? 'Selecciona una carrera' : 'Todas las carreras de la facultad'}</option>
        {careers.map(career => <option key={career.id} value={career.id}>{career.nombre}{career.activa ? '' : ' (inactiva)'}</option>)}
      </select>
    </Field>
    <Field label="Modalidad" required={required} error={fieldError(error, 'modalidad_id')} hint={!value.carrera_id ? required ? 'Selecciona primero una carrera.' : undefined : !modalities.length ? 'La carrera no tiene modalidades disponibles. Configúralas en Facultades y carreras.' : undefined}>
      <select name="modalidad_id" aria-label="Modalidad" required={required} disabled={busy || !value.carrera_id} value={value.modalidad_id} onChange={event => onChange({ ...value, modalidad_id: event.target.value })}>
        <option value="">{required ? 'Selecciona una modalidad' : 'Todas las modalidades'}</option>
        {modalities.map(modality => <option key={modality.id} value={modality.id}>{modality.nombre}{modality.activa ? '' : ' (inactiva)'}</option>)}
      </select>
    </Field>
  </>
}

function NewCurriculum({ catalog, onCancel }: { catalog: Catalog; onCancel: () => void }) {
  const [selection, setSelection] = useState(emptySelection)
  const [name, setName] = useState('')
  const action = useAction()
  async function submit(event: FormEvent) {
    event.preventDefault()
    const result = await action.run(() => api<{ data: Malla }>('/admin/curricula', {
      method: 'POST', body: {
        nombre: name.trim(), tipo: 'institucional', activa: true,
        facultad_id: Number(selection.facultad_id), carrera_id: Number(selection.carrera_id), modalidad_id: Number(selection.modalidad_id),
      },
    }))
    if (result) navigate(`mallas/${result.data.id}`)
  }
  return <Panel className="curriculum-create-panel" title="Nueva malla institucional" actions={<button type="button" className="btn btn-ghost" aria-label="Cerrar formulario de nueva malla" disabled={action.busy} onClick={onCancel}><X size={18} /></button>}>
    <Alert error={action.error} inlineFields />
    <form className="admin-curriculum-form" onSubmit={submit}>
      <div className="curriculum-form-section">
        <div className="curriculum-section-heading"><span className={selection.modalidad_id ? 'is-complete' : ''}>{selection.modalidad_id ? <Check size={15} /> : '1'}</span><div><h4>Ubicación académica</h4><p>Selecciona la facultad, su carrera y la modalidad del plan.</p></div><small>* Campos obligatorios</small></div>
        <div className="curriculum-academic-fields"><AcademicSelection catalog={catalog} value={selection} onChange={setSelection} required busy={action.busy} error={action.error} /></div>
      </div>
      <div className="curriculum-form-section curriculum-plan-section">
        <div className="curriculum-plan-fields"><div className="curriculum-section-heading"><span className={name.trim() ? 'is-complete' : ''}>{name.trim() ? <Check size={15} /> : '2'}</span><div><h4>Identifica el plan de estudios</h4><p>Usa un nombre que permita reconocer su versión.</p></div></div>
          <Field label="Nombre de la malla" required error={fieldError(action.error, 'nombre')} hint="Por ejemplo: Malla 2026 — Contabilidad, Presencial."><input name="nombre" required maxLength={150} value={name} disabled={action.busy} onChange={event => setName(event.target.value)} placeholder="Escribe el nombre y período de la malla" /></Field>
        </div>
        <aside className="curriculum-import-note"><span><FileSpreadsheet size={23} aria-hidden="true" /></span><div><strong>Las asignaturas se cargan después</strong><p>Al crear la malla podrás importar un archivo CSV o registrar sus asignaturas manualmente.</p></div></aside>
      </div>
      <div className="curriculum-form-footer"><span><Info size={15} aria-hidden="true" />Se creará como malla institucional activa.</span><div><button type="button" className="btn btn-outline" disabled={action.busy} onClick={onCancel}>Cancelar</button><button type="submit" className="btn btn-primary" disabled={action.busy || !name.trim() || !selection.modalidad_id}>{action.busy ? 'Guardando…' : 'Crear malla y continuar'}<ArrowRight size={16} aria-hidden="true" /></button></div></div>
    </form>
  </Panel>
}

export function AdminCurricula() {
  const catalog = useAsync(() => api<{ data: Catalog }>('/admin/catalogs').then(response => response.data), [])
  const [creating, setCreating] = useState(false)
  const [selection, setSelection] = useState(emptySelection)
  const [search, setSearch] = useState('')
  const [draft, setDraft] = useState('')
  const [status, setStatus] = useState('')
  const [page, setPage] = useState(1)
  const list = useAsync(() => api<Paginated<Malla>>('/admin/curricula', { query: {
    facultad_id: selection.facultad_id, carrera: selection.carrera_id, modalidad_id: selection.modalidad_id, search, activa: status, page,
  } }), [selection, search, status, page])

  const activeFilters = [selection.facultad_id, selection.carrera_id, selection.modalidad_id, search, status].filter(Boolean).length
  return <div className="curricula-workspace">
    <PageHeader icon={BookOpen} kicker="ADMINISTRACIÓN ACADÉMICA" title="Mallas curriculares" subtitle="Administra los planes institucionales de todas las facultades, carreras y modalidades de la UEB." actions={!creating && <button className="btn btn-primary" disabled={!catalog.data || !!catalog.error} onClick={() => setCreating(true)}><Plus size={16} />Nueva malla</button>} />
    <Alert error={catalog.error} onRetry={catalog.reload} />
    {catalog.loading && !catalog.data && <Loading text="Cargando facultades, carreras y modalidades…" />}
    {creating && catalog.data && <NewCurriculum catalog={catalog.data} onCancel={() => setCreating(false)} />}
    <Panel className="curriculum-library-panel" title="Mallas institucionales registradas" actions={<span className="curriculum-result-count" aria-live="polite">{list.loading ? 'Consultando…' : list.data ? `${list.data.meta.total} ${list.data.meta.total === 1 ? 'malla' : 'mallas'}` : 'Sin información'}</span>}>
      {catalog.data && <form className="admin-curriculum-filters" onSubmit={event => { event.preventDefault(); setSearch(draft); setPage(1) }}>
        <div className="curriculum-filter-heading"><span><SlidersHorizontal size={16} aria-hidden="true" />Filtrar mallas</span>{activeFilters > 0 && <small>{activeFilters} {activeFilters === 1 ? 'filtro aplicado' : 'filtros aplicados'}</small>}</div>
        <div className="curriculum-academic-fields"><AcademicSelection catalog={catalog.data} value={selection} onChange={value => { setSelection(value); setPage(1) }} /></div>
        <div className="curriculum-search-row">
          <Field label="Buscar por nombre"><div className="curriculum-search-input"><Search size={17} aria-hidden="true" /><input type="search" value={draft} maxLength={150} onChange={event => setDraft(event.target.value)} placeholder="Nombre o versión de la malla" /></div></Field>
          <Field label="Estado"><select aria-label="Estado" value={status} onChange={event => { setStatus(event.target.value); setPage(1) }}><option value="">Todos los estados</option><option value="1">Activas</option><option value="0">Inactivas</option></select></Field>
          <div className="curriculum-filter-actions"><button type="submit" className="btn btn-primary"><Search size={15} aria-hidden="true" />Buscar</button><button type="button" className="btn btn-ghost" onClick={() => { setSelection(emptySelection); setSearch(''); setDraft(''); setStatus(''); setPage(1) }}><X size={14} aria-hidden="true" />Limpiar filtros</button></div>
        </div>
      </form>}
      <Alert error={list.error} onRetry={list.reload} />
      {list.loading ? <Loading /> : list.data?.data.length ? <div className="table-wrap"><table className="data-table">
        <thead><tr><th>Malla curricular</th><th>Facultad</th><th>Carrera</th><th>Modalidad</th><th>Estado</th><th /></tr></thead>
        <tbody>{list.data.data.map(curriculum => <NavigableRow key={curriculum.id} label={`Abrir malla ${curriculum.nombre}`} onOpen={() => navigate(`mallas/${curriculum.id}`)}>
          <td><div className="curriculum-name-cell"><span><BookOpen size={18} aria-hidden="true" /></span><div><strong>{curriculum.nombre}</strong><small>Plan institucional</small></div></div></td><td>{curriculum.carrera?.facultad?.nombre ?? 'Sin facultad registrada'}</td><td>{curriculum.carrera?.nombre ?? 'Sin carrera registrada'}</td><td>{curriculum.modalidad?.nombre ?? 'Sin modalidad registrada'}</td>
          <td><span className={`badge ${curriculum.activa ? 'badge-ok' : 'badge-off'}`}>{curriculum.activa ? 'Activa' : 'Inactiva'}</span></td>
          <td><a className="btn btn-ghost" href={href(`mallas/${curriculum.id}`)}>Abrir malla <ArrowRight size={15} /></a></td>
        </NavigableRow>)}</tbody>
      </table></div> : !list.error && <div className="curriculum-empty-state" role="status"><span className="curriculum-empty-icon"><Filter size={25} aria-hidden="true" /></span><strong>No hay mallas para mostrar</strong><span>Prueba con otros filtros o crea una nueva malla institucional.</span></div>}
      <Pager meta={list.data?.meta} onPage={setPage} />
    </Panel>
  </div>
}
