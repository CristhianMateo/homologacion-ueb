'use client'

import { FormEvent, useState } from 'react'
import { Check, Download, FileText, X } from 'lucide-react'
import { tramiteLabel } from '@/lib/requirements'
import { api, ApiError, download, Paginated, upload } from '@/lib/api'
import { academicConclusion, docEstadoLabels, estadoLabel, formatDate } from '@/lib/format'
import { href } from '@/lib/router'
import { Alert, Empty, Field, fieldError, KeyValue, Loading, PageHeader, Panel, StatusPill, Timeline, WorkflowProgress, useAction, useAsync } from '@/components/app/ui'
import { Malla } from './catalogo'

type Detalle = {
  id: number
  carrera_origen?: string | null
  procedencia_estudios: string
  carrera?: { id: number; nombre: string } | null
  estudiante?: { id: number; nombres_completos: string; cedula: string; email: string; tiene_proceso_previo?: boolean; detalle_proceso_previo?: string | null; procesos_anteriores?: number; antecedente_academico?: {universidad_origen: string; carrera_origen: string} }
  tramite?: { tipo_tramite: { nombre: string }; tipo_proceso: { nombre: string } }
  estado_actual?: { id: number; nombre: string } | null
  historial_estados?: { id: number; estado: { nombre: string }; observacion: string | null; etapa_origen: string | null; usuario_responsable: { nombres_completos: string } | null; created_at: string }[]
  secretaria_id?: number | null
  resultado?: { conclusion_general: string; total_creditos_reconocidos: number; total_creditos_destino?: number | null; porcentaje_cobertura?: number | null; informe_tecnico_disponible: boolean; informe_generado_at: string | null } | null
  resolucion?: { numero_resolucion: string; fecha_aprobacion: string; download_url: string } | null
  created_at: string
}

type Documento = {
  id: number
  requisito?: { nombre: string; descripcion: string | null }
  estado?: string
  obligatorio: boolean
  recibido_at?: string | null
  validez: boolean
  presentado: boolean
  download_url: string | null
  observaciones?: { id: number; observacion: string; created_at: string }[]
  verificaciones?: { id: number; estado: boolean; coordinador: { nombres_completos: string } | null; updated_at: string }[]
}

type SubjectRef = { id: number; codigo: string; nombre: string; creditos: number; nivel_ciclo: string; malla?: { id: number; nombre: string } }
type Comparacion = { id: number; asignatura_origen?: SubjectRef; asignaturas_origen?: SubjectRef[]; creditos_origen_total?: number; asignatura_destino?: SubjectRef; porcentaje_coincidencia: number; observacion: string | null }

// ---------------------------------------------------------------------------

function Documentos({ solicitudId, estado, onChanged }: { solicitudId: number; estado: string; onChanged: () => void }) {
  const docs = useAsync(() => api<{ data: Documento[] }>(`/coordinator/solicitudes/${solicitudId}/documents`).then(r => r.data), [solicitudId, estado])
  const action = useAction()
  const [confirmAll, setConfirmAll] = useState(false)
  const [observing, setObserving] = useState<number | null>(null)
  const [observacion, setObservacion] = useState('')
  const editable = ['pendiente', 'en_revision', 'observado'].includes(estado)
  const pending = (docs.data ?? []).filter(d => d.estado !== 'aprobado' && d.estado !== 'observado')

  async function changed() { setObserving(null); setObservacion(''); await docs.reload(); onChanged() }
  async function review(doc: Documento, nuevo: 'presentado' | 'aprobado' | 'observado') {
    const result = await action.run(() => api(`/coordinator/documents/${doc.id}/review`, { method: 'PATCH', body: nuevo === 'observado' ? { estado: nuevo, observacion } : { estado: nuevo } }), nuevo === 'aprobado' ? 'Documento validado.' : nuevo === 'presentado' ? 'Validación retirada.' : 'Observación registrada.')
    if (result) await changed()
  }
  async function validateAll() {
    const result = await action.run(() => api(`/coordinator/solicitudes/${solicitudId}/documents/validate`, { method: 'POST', body: { documentos_ids: pending.map(d => d.id) } }), 'Documentos pendientes validados.')
    if (result) { setConfirmAll(false); await changed() }
  }

  return <Panel title="Checklist documental" actions={editable && pending.length > 0 ? <button type="button" className="btn btn-outline" disabled={action.busy} onClick={() => setConfirmAll(true)}>Validar todos ({pending.length})</button> : null}>
    {confirmAll && <div className="confirm-banner" role="alert"><div><strong>¿Validar los {pending.length} documentos pendientes?</strong><p>Confirma que revisaste su contenido. Al validar todos los obligatorios, el expediente avanzará automáticamente al análisis académico. Los observados se revisan individualmente.</p></div><button className="btn btn-outline" disabled={action.busy} onClick={() => setConfirmAll(false)}>Cancelar</button><button className="btn btn-primary" disabled={action.busy} onClick={() => void validateAll()}>Confirmar validación de todos</button></div>}
    <p className="checklist-note">Marca la casilla cuando hayas revisado el documento físico. El estado de la solicitud se actualiza automáticamente. Los documentos observados deben corregirse y validarse individualmente.</p>
    <Alert error={docs.error ?? action.error} message={action.message} />
    {docs.loading && !docs.data ? <Loading /> : !docs.data?.length ? <Empty>Sin documentos requeridos.</Empty> : <div className="doc-list coordinator-checklist">{docs.data.map(d => <article key={d.id} className="doc-item">
      <div className="document-check">
        <input type="checkbox" aria-label={`Validar ${d.requisito?.nombre ?? 'documento'}`} checked={d.estado === 'aprobado'} disabled={!editable || action.busy} onChange={e => void review(d, e.target.checked ? 'aprobado' : 'presentado')} />
        <div className="doc-main">
          <strong>{d.requisito?.nombre ?? `Documento #${d.id}`}</strong>
          {d.requisito?.descripcion && <p>{d.requisito.descripcion}</p>}
          <p>{d.obligatorio ? 'Obligatorio' : 'Complementario'}{d.recibido_at ? ` · Recibido el ${formatDate(d.recibido_at)}` : ' · Pendiente de entrega presencial'}</p>
          {d.observaciones?.map(o => <p key={o.id} className="doc-observation">{formatDate(o.created_at)}: {o.observacion}</p>)}
          {observing === d.id && <div className="observe-box">
            <textarea aria-label="Motivo de la observación" placeholder="Explica qué debe corregir el estudiante" value={observacion} maxLength={2000} onChange={e => { setObservacion(e.target.value); action.setError(null) }} />
            <div><button className="btn btn-ghost" disabled={action.busy} onClick={() => setObserving(null)}>Cancelar</button><button className="btn btn-danger" disabled={!observacion.trim() || action.busy} onClick={() => void review(d, 'observado')}>Guardar observación</button></div>
          </div>}
        </div>
      </div>
      <StatusPill estado={d.estado} label={docEstadoLabels[d.estado ?? '']} />
      {editable && <div className="doc-actions"><button className="btn btn-ghost" disabled={action.busy} onClick={() => { setObserving(d.id); setObservacion(''); action.setError(null) }}>Observar</button></div>}
    </article>)}</div>}
  </Panel>
}

// ---------------------------------------------------------------------------

async function loadCurricula(query: Record<string, string | number>) {
  const first = await api<Paginated<Malla>>('/coordinator/curricula', { query: { ...query, per_page: 100 } })
  const pages = await Promise.all(Array.from({ length: first.meta.last_page - 1 }, (_, i) => api<Paginated<Malla>>('/coordinator/curricula', { query: { ...query, per_page: 100, page: i + 2 } })))
  return [first, ...pages].flatMap(page => page.data)
}

function Analisis({ s, onChanged }: { s: Detalle; onChanged: () => void }) {
  const estado = s.estado_actual?.nombre ?? ''
  const editable = estado === 'en_proceso'
  const comps = useAsync(() => api<{ data: Comparacion[] }>(`/coordinator/solicitudes/${s.id}/comparisons`).then(r => r.data), [s.id, estado])
  const curricula = useAsync(async () => {
    if (!editable || !s.estudiante || !s.carrera) return { origen: [], destino: [] }
    const [origen, destino] = await Promise.all([
      loadCurricula({ tipo: 'origen', estudiante: s.estudiante.id, activa: 1, include_subjects: 1 }),
      loadCurricula({ tipo: 'institucional', carrera: s.carrera.id, activa: 1, include_subjects: 1 }),
    ])
    return { origen: origen.filter(m => m.asignaturas?.length), destino: destino.filter(m => m.asignaturas?.some(a => a.numero_creditos > 0)) }
  }, [s.id, editable])
  const action = useAction()
  const [phase, setPhase] = useState<number | null>(null)
  const [confirmFinish, setConfirmFinish] = useState(false)
  const [deleteId, setDeleteId] = useState<number | null>(null)
  const [pair, setPair] = useState({ origen: '', destino: '' })
  const [editing, setEditing] = useState<number | null>(null)
  const [sourceSearch, setSourceSearch] = useState('')
  const [origins, setOrigins] = useState<number[]>([])
  const [target, setTarget] = useState('')
  const [percentage, setPercentage] = useState('')
  const [note, setNote] = useState('')
  const [conclusionNote, setConclusionNote] = useState('')
  const rows = comps.data ?? []
  const activePhase = phase ?? (rows.length ? 1 : 0)
  const sourcesOf = (c: Comparacion) => c.asignaturas_origen?.length ? c.asignaturas_origen : c.asignatura_origen ? [c.asignatura_origen] : []
  const selectedOrigin = pair.origen || String(rows[0]?.asignatura_origen?.malla?.id ?? '')
  const selectedDestination = pair.destino || String(rows[0]?.asignatura_destino?.malla?.id ?? '')
  const originCurriculum = curricula.data?.origen.find(m => m.id === Number(selectedOrigin))
  const destinationCurriculum = curricula.data?.destino.find(m => m.id === Number(selectedDestination))
  const sources = originCurriculum?.asignaturas ?? []
  const destinations = destinationCurriculum?.asignaturas ?? []
  const otherRows = rows.filter(c => c.id !== editing)
  const usedOrigins = new Set(otherRows.flatMap(c => sourcesOf(c).map(a => a.id)))
  const usedTargets = new Set(otherRows.map(c => c.asignatura_destino?.id))
  const credits = sources.filter(a => origins.includes(a.id)).reduce((sum, a) => sum + Number(a.numero_creditos), 0)
  const destinationCredits = Number(destinations.find(a => a.id === Number(target))?.numero_creditos ?? 0)
  function clearForm() { setEditing(null); setOrigins([]); setTarget(''); setPercentage(''); setNote('') }
  async function save(event: FormEvent) {
    event.preventDefault()
    const ok = await action.run(() => api(editing ? `/coordinator/comparisons/${editing}` : `/coordinator/solicitudes/${s.id}/comparisons`, { method: editing ? 'PUT' : 'POST', body: { asignaturas_origen_ids: origins, asignatura_destino_id: Number(target), porcentaje_coincidencia: Number(percentage), observacion: note || null } }), 'Equivalencia manual guardada. La revisión continúa abierta.')
    if (ok) { clearForm(); setDeleteId(null); await comps.reload(); onChanged() }
  }
  async function remove(id: number) {
    const ok = await action.run(() => api(`/coordinator/comparisons/${id}`, { method: 'DELETE' }), 'Equivalencia eliminada.')
    if (ok) { clearForm(); setDeleteId(null); await comps.reload(); onChanged() }
  }
  async function finish(event: FormEvent) {
    event.preventDefault()
    if (!confirmFinish) { setConfirmFinish(true); return }
    const ok = await action.run(() => api(`/coordinator/solicitudes/${s.id}/compare-curricula`, { method: 'POST', body: { malla_origen_id: Number(selectedOrigin), malla_destino_id: Number(selectedDestination), observacion: conclusionNote || null } }), 'Análisis manual finalizado. Ya puedes generar el informe académico.')
    if (ok) { await comps.reload(); onChanged() }
  }
  async function generateReport() {
    const ok = await action.run(() => api(`/coordinator/solicitudes/${s.id}/technical-report`, { method: 'POST' }), s.secretaria_id ? 'Informe académico generado. Pendiente de entrega y cierre por Secretaría.' : 'Informe académico generado. Solicitud terminada.')
    if (ok) onChanged()
  }
  if (!editable && !s.resultado && !rows.length) return null
  return <Panel title="Análisis académico manual">
    <Alert error={comps.error ?? curricula.error ?? action.error} message={action.message} />
    {editable && (curricula.loading ? <Loading text="Cargando mallas..." /> : !curricula.data?.origen.length || !curricula.data.destino.length ? <div className="api-info">Antes de proceder, carga una malla de origen del estudiante y una malla institucional de destino, ambas activas y con materias y créditos. <a href={href('mallas')}>Ir a Mallas curriculares</a></div> : <>
      <nav className="analysis-steps" aria-label="Pasos del análisis">{['1. Elegir mallas', '2. Agregar equivalencias', '3. Revisar y finalizar'].map((label, index) => <button type="button" key={label} aria-current={activePhase === index ? 'step' : undefined} disabled={action.busy || (index > 0 && (!selectedOrigin || !selectedDestination))} className={activePhase === index ? 'is-current' : ''} onClick={() => { setPhase(index); setConfirmFinish(false) }}>{label}</button>)}</nav>
      <p className="field-hint">{activePhase === 0 ? 'Elige los planes de estudio que compararás. Puedes volver a este paso; una vez guardadas equivalencias, las mallas quedan vinculadas al análisis.' : activePhase === 1 ? 'Agrega una equivalencia a la vez: elige la materia UEB y las materias de origen que la respaldan. Luego indica la similitud y guarda.' : 'Revisa las equivalencias guardadas y el resultado. Finalizar cerrará la edición del análisis.'}</p>
      {activePhase === 0 && <div className="analysis-stage"><h4>Selecciona las dos mallas</h4><div className="form-grid">
        <Field label="Malla de origen"><select required disabled={rows.length > 0} value={selectedOrigin} onChange={e => { setPair({ ...pair, origen: e.target.value }); clearForm() }}><option value="">Selecciona una malla</option>{curricula.data?.origen.map(m => <option key={m.id} value={m.id}>{m.nombre}</option>)}</select></Field>
        <Field label="Malla de destino UEB"><select required disabled={rows.length > 0} value={selectedDestination} onChange={e => { setPair({ ...pair, destino: e.target.value }); clearForm() }}><option value="">Selecciona una malla</option>{curricula.data?.destino.map(m => <option key={m.id} value={m.id}>{m.nombre}</option>)}</select></Field>
      </div><div className="form-actions"><button type="button" className="btn btn-primary" disabled={!selectedOrigin || !selectedDestination} onClick={() => setPhase(1)}>Continuar a equivalencias</button></div></div>}
      {activePhase === 1 && selectedOrigin && selectedDestination && <form className="form-grid manual-comparison-form" onSubmit={save}>
        <Field label="1. Materia que se reconocerá en la UEB"><select required value={target} onChange={e => setTarget(e.target.value)}><option value="">Selecciona una materia</option>{destinations.map(a => <option key={a.id} value={a.id} disabled={usedTargets.has(a.id)}>{a.codigo_asignatura} · {a.nombre_asignatura} ({a.numero_creditos} créditos){usedTargets.has(a.id) ? ' · Ya comparada' : ''}</option>)}</select></Field>
        <fieldset className="origin-subjects"><legend>2. Materias de origen que la respaldan <span className="required-mark">*</span></legend><p className="field-hint">Selecciona una o varias. Los créditos se suman; una materia no puede utilizarse dos veces.</p><input type="search" aria-label="Buscar materias de origen" placeholder="Buscar por código o nombre…" value={sourceSearch} onChange={e=>setSourceSearch(e.target.value)}/>{sources.filter(a=>`${a.codigo_asignatura} ${a.nombre_asignatura}`.toLocaleLowerCase().includes(sourceSearch.toLocaleLowerCase())).map(a => <label key={a.id}><input type="checkbox" disabled={usedOrigins.has(a.id)} checked={origins.includes(a.id)} onChange={e => setOrigins(e.target.checked ? [...origins, a.id] : origins.filter(id => id !== a.id))} /><span><strong>{a.codigo_asignatura} · {a.nombre_asignatura}</strong><small>{a.numero_creditos} créditos{usedOrigins.has(a.id) ? ' · Ya utilizada' : ''}</small></span></label>)}</fieldset>

        <Field label="3. Similitud de contenidos (%)" hint="La similitud debe ser mayor a 75 % y no superar 100 %." error={fieldError(action.error, 'porcentaje_coincidencia') ?? (percentage !== '' && Number(percentage) <= 75 ? 'La similitud debe ser mayor a 75 %.' : undefined)}><input required type="number" min={75.01} max={100} step="0.01" value={percentage} onChange={e => { setPercentage(e.target.value); action.setError(null) }} /></Field>
        <Field label="Justificación de la equivalencia"><textarea maxLength={2000} value={note} onChange={e => setNote(e.target.value)} placeholder="Describe los contenidos revisados y el motivo de tu decisión." /></Field>
        <div className="analysis-credit-summary">Créditos de origen: <strong>{credits}</strong> · Destino: <strong>{destinationCredits}</strong>{target && credits < destinationCredits && <p>Los créditos de origen son insuficientes para cubrir la materia de destino.</p>}</div>
        <div className="form-actions comparison-save"><span className="field-hint">{!target ? 'Selecciona primero la materia de destino.' : !origins.length ? 'Marca al menos una materia de origen.' : !percentage ? 'Indica el porcentaje de similitud.' : 'Guarda esta equivalencia para agregar la siguiente.'}</span>{editing && <button type="button" className="btn btn-outline" onClick={clearForm}>Cancelar edición</button>}<button className="btn btn-primary" disabled={action.busy || !origins.length || !target || percentage === '' || Number(percentage) <= 75 || Number(percentage) > 100}>{editing ? 'Guardar equivalencia' : 'Añadir equivalencia'}</button></div>
      </form>}
    </>)}
    {editable && activePhase === 1 && rows.length > 0 && <div className="form-actions"><span>{rows.length} equivalencia(s) guardada(s).</span><button type="button" className="btn btn-outline" disabled={editing !== null} onClick={() => setPhase(2)}>Continuar a revisión final</button></div>}
    {deleteId !== null && <div className="confirm-banner" role="alert"><strong>¿Eliminar esta equivalencia? El resultado se recalculará.</strong><button className="btn btn-outline" onClick={() => setDeleteId(null)}>Cancelar</button><button className="btn btn-danger" disabled={action.busy} onClick={() => remove(deleteId)}>Confirmar eliminación</button></div>}
    {rows.length > 0 && <><h4>Equivalencias guardadas ({rows.length})</h4><div className="table-wrap"><table className="data-table"><thead><tr><th>Materias de origen</th><th>Materia UEB</th><th>Créditos origen / destino</th><th>Coincidencia</th><th>Justificación</th>{editable && <th>Acciones</th>}</tr></thead><tbody>{rows.map(c => <tr key={c.id}><td>{sourcesOf(c).map(a => <div key={a.id}>{a.codigo} · {a.nombre}</div>)}</td><td>{c.asignatura_destino?.nombre}</td><td>{c.creditos_origen_total ?? c.asignatura_origen?.creditos} / {c.asignatura_destino?.creditos}</td><td>{Number(c.porcentaje_coincidencia)}%</td><td>{c.observacion || 'Sin observación'}</td>{editable && <td><div className="row-actions"><button className="btn btn-ghost" disabled={action.busy} onClick={() => { setPhase(1); setEditing(c.id); setOrigins(sourcesOf(c).map(a => a.id)); setTarget(String(c.asignatura_destino?.id ?? '')); setPercentage(String(Number(c.porcentaje_coincidencia))); setNote(c.observacion ?? '') }}>Editar</button><button className="btn btn-danger" disabled={action.busy} onClick={() => setDeleteId(c.id)}>Eliminar</button></div></td>}</tr>)}</tbody></table></div></>}
    {editable && activePhase === 2 && selectedOrigin && selectedDestination && <form className="analysis-finalize" onSubmit={finish}><Field label="Conclusión de la revisión" hint={!rows.length ? 'Explica por qué no existen equivalencias; este texto es obligatorio si no registraste ninguna.' : 'Puedes resumir los criterios revisados y las materias que no tienen equivalencia.'}><textarea required={!rows.length} maxLength={2000} value={conclusionNote} onChange={e => setConclusionNote(e.target.value)} /></Field><p>Finalizar cerrará la edición. El sistema sumará únicamente los créditos de destino respaldados por las equivalencias y el porcentaje mínimo configurado.</p>{confirmFinish ? <div className="confirm-banner" role="alert"><div><strong>¿Finalizar este análisis?</strong><p>Se guardará la conclusión y se cerrará la edición. Después podrás generar el informe académico.</p></div><button type="button" className="btn btn-outline" onClick={() => setConfirmFinish(false)}>Volver a revisar</button><button className="btn btn-primary" disabled={action.busy || editing !== null}>Confirmar y finalizar análisis</button></div> : <button className="btn btn-primary" disabled={action.busy || editing !== null}>Finalizar análisis manual</button>}</form>}
    {s.resultado && <div className="result-summary"><KeyValue items={[
      [editable ? 'Resultado provisional' : 'Resultado', academicConclusion(s.tramite?.tipo_tramite.nombre, s.resultado.conclusion_general, s.resultado.total_creditos_reconocidos)],
      ['Créditos reconocidos', s.resultado.total_creditos_reconocidos],
      ['Créditos de destino', s.resultado.total_creditos_destino],
      ['Cobertura de destino', s.resultado.porcentaje_cobertura != null ? s.resultado.porcentaje_cobertura + '%' : 'Sin registro'],
      ['Informe', s.resultado.informe_tecnico_disponible ? 'Disponible' : 'Pendiente de generación'],
    ]} /><div className="page-actions">
      {['revisado', 'aprobado'].includes(estado) && !s.resultado.informe_tecnico_disponible && <button className="btn btn-primary" disabled={action.busy} onClick={generateReport}><FileText size={15} /> Generar informe académico</button>}
      {s.resultado.informe_tecnico_disponible && <button className="btn btn-outline" disabled={action.busy} onClick={() => action.run(() => download(`/coordinator/solicitudes/${s.id}/technical-report`, `informe-academico-${s.id}.pdf`))}><Download size={15} /> Descargar informe</button>}
    </div></div>}
  </Panel>
}

// ---------------------------------------------------------------------------

export function ResolucionForm({ endpoint, onDone }: { endpoint: string; onDone: () => void }) {
  const action = useAction()
  const [numero, setNumero] = useState('')
  const [fecha, setFecha] = useState(new Date().toISOString().slice(0, 10))
  const [file, setFile] = useState<File | null>(null)

  async function submit(event: FormEvent) {
    event.preventDefault()
    if (!file) return
    const ok = await action.run(() => upload(endpoint, { numero_resolucion: numero, fecha_aprobacion: fecha, archivo: file }), 'Resolución registrada. La solicitud quedó finalizada.')
    if (ok) onDone()
  }

  return (
    <Panel title="Registrar resolución del Consejo">
      <Alert error={action.error} message={action.message} />
      <form className="form-grid" onSubmit={submit}>
        <Field label="Número de resolución" error={fieldError(action.error, 'numero_resolucion')}><input required maxLength={100} value={numero} onChange={(e) => setNumero(e.target.value)} /></Field>
        <Field label="Fecha de aprobación" error={fieldError(action.error, 'fecha_aprobacion')}><input required type="date" value={fecha} onChange={(e) => setFecha(e.target.value)} /></Field>
        <Field label="PDF de la resolución" error={fieldError(action.error, 'archivo')}><input required type="file" accept="application/pdf" onChange={(e) => setFile(e.target.files?.[0] ?? null)} /></Field>
        <div className="form-actions"><button className="btn btn-primary" disabled={action.busy || !file}>{action.busy ? 'Registrando...' : 'Registrar y finalizar'}</button></div>
      </form>
    </Panel>
  )
}

// ---------------------------------------------------------------------------

function CurriculumReadiness({ s }: { s: Detalle }) {
  const check = useAsync(async () => {
    if (!s.estudiante || !s.carrera) return null
    const [origin, destination] = await Promise.all([
      loadCurricula({ tipo: 'origen', estudiante: s.estudiante.id, activa: 1, include_subjects: 1 }),
      loadCurricula({ tipo: 'institucional', carrera: s.carrera.id, activa: 1, include_subjects: 1 }),
    ])
    return { origin: origin.some(m => m.asignaturas?.some(a => a.numero_creditos > 0)), destination: destination.some(m => m.asignaturas?.some(a => a.numero_creditos > 0)) }
  }, [s.id])
  const missing = check.data && [!check.data.origin && 'malla de origen del estudiante', !check.data.destination && 'malla institucional de destino'].filter(Boolean)
  return <><Alert error={check.error} onRetry={check.reload} />{missing && missing.length > 0 && <div className="api-info"><strong>Prepara el análisis: falta {missing.join(' y ')}.</strong><p>Puedes revisar los documentos mientras tanto. Antes de comparar, registra las mallas activas con sus asignaturas y créditos.</p><a className="btn btn-outline" href={href(`mallas?solicitud=${s.id}`)}>Preparar mallas y volver al expediente</a></div>}</>
}

export function CoordinatorSolicitudDetalle({ id }: { id: number }) {
  const detail = useAsync(() => api<{ data: Detalle }>(`/coordinator/solicitudes/${id}`).then((r) => r.data), [id])
  const refresh = () => { void detail.reload() }

  if (detail.loading && !detail.data) return <Loading />
  if (!detail.data) return <><PageHeader icon={FileText} title={`Solicitud #${id}`} back="solicitudes" /><Alert error={detail.error instanceof ApiError && detail.error.status === 404 ? new Error('La solicitud no existe o no pertenece a tu coordinación.') : detail.error} onRetry={detail.reload} /></>
  const s = detail.data
  const estado = s.estado_actual?.nombre ?? ''

  return (
    <>
      <PageHeader icon={FileText} back="solicitudes" kicker={`SOLICITUD #${s.id}`} title={s.estudiante?.nombres_completos ?? `Solicitud #${s.id}`} subtitle={s.tramite ? tramiteLabel(s.tramite) : undefined} actions={<StatusPill estado={estado} />} />
      <WorkflowProgress current={['pendiente', 'en_revision', 'observado', 'en_recepcion'].includes(estado) ? 0 : estado === 'en_proceso' ? 1 : ['revisado', 'aprobado'].includes(estado) ? 2 : 3} steps={[{ label: 'Documentos', description: 'Validar requisitos', target: 'review-documents' }, { label: 'Análisis académico', description: 'Comparar asignaturas', target: 'review-analysis' }, { label: 'Informe', description: 'Generar resultado', target: 'review-analysis' }, { label: s.secretaria_id ? 'Entrega por Secretaría' : 'Finalización', description: estado === 'cerrado' ? 'Trámite cerrado' : 'Consultar resultado', target: 'review-analysis' }]} />
      {['pendiente', 'en_revision', 'observado', 'en_proceso'].includes(estado) && <CurriculumReadiness s={s} />}
      <Alert error={detail.error} onRetry={detail.reload} />
      {(s.estudiante?.procesos_anteriores ?? 0) > 0 && <div className="api-info">Este estudiante registra {s.estudiante?.procesos_anteriores} proceso(s) anterior(es). Consulta su historial en Estudiantes → Procesos.</div>}
      {s.carrera_origen && <Panel title="Origen de los estudios"><KeyValue items={[["Universidad de origen", s.procedencia_estudios], ["Carrera de origen", s.carrera_origen], ["Carrera de destino UEB", s.carrera?.nombre]]} /></Panel>}
      {detail.refreshing && <p className="muted" role="status">Actualizando expediente…</p>}
      {estado === 'pendiente' && <div className="api-info">La revisión iniciará al registrar la entrega presencial de los documentos.</div>}
      <div className="grid-2">
        <Panel title="Expediente">
          <KeyValue items={[['Estudiante', s.estudiante?.nombres_completos], ['Cédula', s.estudiante?.cedula], ['Correo', s.estudiante?.email], ['Carrera de destino', s.carrera?.nombre], ['Procedencia', s.procedencia_estudios], ['Creada', formatDate(s.created_at, true)]]} />
        </Panel>
        <Panel title="Historial de estados">
          <details><summary>Ver movimientos y responsables ({s.historial_estados?.length ?? 0})</summary><Timeline items={(s.historial_estados ?? []).slice().reverse().map((h) => ({ id: h.id, estado: h.estado.nombre, observacion: h.observacion, fecha: formatDate(h.created_at, true), actor: h.usuario_responsable?.nombres_completos }))} /></details>
        </Panel>
      </div>
      <div className="api-info">{s.secretaria_id ? 'Secretaría recibe y remite el expediente. Coordinación realiza la revisión académica. Al generar el informe, Secretaría registrará la entrega del resultado y el cierre administrativo.' : 'El estado avanza automáticamente con la revisión documental, la comparación de mallas y la generación del informe.'}</div>
      <div id="review-documents" className="workflow-section"><Documentos solicitudId={s.id} estado={estado} onChanged={refresh} /></div>
      <div id="review-analysis" className="workflow-section"><Analisis s={s} onChanged={refresh} /></div>
      {estado === 'en_consejo' && !s.resolucion && <ResolucionForm endpoint={`/coordinator/solicitudes/${s.id}/resolution`} onDone={refresh} />}
      {s.resolucion && (
        <Panel title="Resolución">
          <KeyValue items={[['Número', s.resolucion.numero_resolucion], ['Fecha de aprobación', formatDate(s.resolucion.fecha_aprobacion)]]} />
          <button className="btn btn-outline" onClick={() => download(s.resolucion!.download_url, `resolucion-${s.id}.pdf`)}><Download size={15} /> Descargar resolución</button>
        </Panel>
      )}
    </>
  )
}
