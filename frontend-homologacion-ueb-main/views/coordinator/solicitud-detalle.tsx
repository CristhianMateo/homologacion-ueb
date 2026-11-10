'use client'

import { FormEvent, useEffect, useRef, useState } from 'react'
import { Check, Download, Eye, FileText, PencilLine, Percent, X } from 'lucide-react'
import { tramiteLabel } from '@/lib/requirements'
import { api, ApiError, download, Paginated, upload } from '@/lib/api'
import { academicConclusion, docEstadoLabels, estadoLabel, formatDate } from '@/lib/format'
import { href } from '@/lib/router'
import { Alert, Empty, Field, fieldError, KeyValue, Loading, PageHeader, Panel, StatusPill, Timeline, WorkflowProgress, useAction, useAsync } from '@/components/app/ui'
import { CycleEquivalences, CyclePayload } from './cycle-equivalences'
import { ComparisonPreview, CurriculumComparison, CorrespondenceTable } from './curriculum-comparison'
import { AcademicDocuments } from './academic-documents'
import { ProcedureChange } from './procedure-change'
import { Malla } from './catalogo'

type Detalle = {
  id: number
  ciclo_academico?: number | null
  criterio_coincidencia?: {minimo:number;inclusivo:boolean}
  carrera_origen?: string | null
  procedencia_origen?: string | null
  procedencia_estudios: string
  carrera?: { id: number; nombre: string } | null
  estudiante?: { id: number; nombres_completos: string; cedula: string; email: string; tiene_proceso_previo?: boolean; detalle_proceso_previo?: string | null; procesos_anteriores?: number; antecedente_academico?: {universidad_origen: string; carrera_origen: string} }
  tramite?: { id?:number; tipo_tramite: { nombre: string }; tipo_proceso: { nombre: string } }
  estado_actual?: { id: number; nombre: string } | null
  historial_estados?: { id: number; estado: { nombre: string }; observacion: string | null; etapa_origen: string | null; usuario_responsable: { nombres_completos: string } | null; created_at: string }[]
  circuito_electronico?:boolean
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
type Comparacion = { id: number; asignatura_origen?: SubjectRef; asignaturas_origen?: SubjectRef[]; creditos_origen_total?: number; asignatura_destino?: SubjectRef; porcentaje_coincidencia: number | null; observacion: string | null; calificacion_origen?:string|number|null; calificacion_destino?:string|number|null; calificaciones_origen?:Record<string,number>|null }

// ---------------------------------------------------------------------------

function Documentos({ solicitudId, estado, onChanged }: { solicitudId: number; estado: string; onChanged: () => void }) {
  const docs = useAsync(() => api<{ data: Documento[] }>(`/coordinator/solicitudes/${solicitudId}/documents`).then(r => r.data), [solicitudId, estado])
  const action = useAction({persistErrors:true})
  type Review = {estado:string;observacion:string}
  const [draft, setDraft] = useState<Record<number,Review>>({})
  const [confirmSave, setConfirmSave] = useState(false)
  const editable = ['pendiente', 'en_revision', 'observado'].includes(estado)
  const reviewOf = (d:Documento):Review => draft[d.id] ?? {estado:d.estado ?? 'presentado',observacion:d.observaciones?.at(-1)?.observacion ?? ''}
  function update(d:Documento, changes:Partial<Review>) {setDraft(previous=>({...previous,[d.id]:{...reviewOf(d),...changes}}));setConfirmSave(false);action.setError(null)}
  function markAll() {
    setDraft(previous=>Object.fromEntries((docs.data ?? []).map(d=>[d.id,{...(previous[d.id] ?? reviewOf(d)),estado:reviewOf(d).estado === 'observado' ? 'observado' : 'aprobado'}])))
    setConfirmSave(false)
  }
  async function save() {
    const rows=(docs.data ?? []).map(d=>({id:d.id,estado:reviewOf(d).estado === 'pendiente' ? 'presentado' : reviewOf(d).estado,observacion:reviewOf(d).estado === 'observado' ? reviewOf(d).observacion : null}))
    const ok=await action.run(()=>api(`/coordinator/solicitudes/${solicitudId}/documents/checklist`,{method:'PUT',body:{documentos:rows}}),'Checklist y observaciones guardados correctamente.')
    if(ok){setDraft({});setConfirmSave(false);await docs.reload();onChanged()}
  }
  const incomplete=(docs.data ?? []).some(d=>reviewOf(d).estado === 'observado' && !reviewOf(d).observacion.trim())
  return <Panel title="Revisión de requisitos" actions={editable && docs.data?.length ? <button className="btn btn-outline" disabled={action.busy} onClick={markAll}>Marcar todos como revisados</button>:null}>
    <p className="checklist-note">Revisa cada requisito, marca los aprobados y escribe las correcciones de los observados. Los cambios solo se guardan al confirmar el checklist completo.</p>
    <Alert error={docs.error ?? action.error} message={action.message}/>
    {docs.loading && !docs.data ? <Loading/> : !docs.data?.length ? <Empty>Sin requisitos configurados para este expediente.</Empty> : <div className="doc-list coordinator-checklist">{docs.data.map(d=><article key={d.id} className="doc-item">
      <div className="document-check"><input type="checkbox" aria-label={`Aprobar ${d.requisito?.nombre ?? 'requisito'}`} checked={reviewOf(d).estado==='aprobado'} disabled={!editable || action.busy} onChange={e=>update(d,{estado:e.target.checked?'aprobado':'presentado'})}/>
        <div className="doc-main"><strong>{d.requisito?.nombre ?? `Requisito #${d.id}`}</strong>{d.requisito?.descripcion && <p>{d.requisito.descripcion}</p>}<p>{d.obligatorio?'Obligatorio':'Complementario'}{d.recibido_at?` · Recibido el ${formatDate(d.recibido_at)}`:''}</p>
          {editable ? <><Field label="Resultado de la revisión"><select value={reviewOf(d).estado==='pendiente'?'presentado':reviewOf(d).estado} disabled={action.busy} onChange={e=>update(d,{estado:e.target.value})}><option value="presentado">Pendiente de aprobación</option><option value="aprobado">Aprobado</option><option value="observado">Observado: requiere corrección</option></select></Field>{reviewOf(d).estado==='observado' && <Field label="Corrección requerida" required><textarea value={reviewOf(d).observacion} maxLength={2000} disabled={action.busy} onChange={e=>update(d,{observacion:e.target.value})}/></Field>}</> : d.observaciones?.map(o=><p key={o.id} className="doc-observation">{o.observacion}</p>)}
        </div>
      </div><StatusPill estado={reviewOf(d).estado} label={docEstadoLabels[reviewOf(d).estado]}/>
    </article>)}</div>}
    {editable && !!docs.data?.length && <div className="form-actions">{confirmSave ? <><p>¿Guardar la revisión completa? Si todos los requisitos obligatorios están aprobados, se habilitará el análisis académico.</p><button className="btn btn-outline" disabled={action.busy} onClick={()=>setConfirmSave(false)}>Volver a revisar</button><button className="btn btn-primary" disabled={action.busy || incomplete} onClick={()=>void save()}>Confirmar y guardar checklist</button></>:<button className="btn btn-primary" disabled={action.busy || incomplete || !Object.keys(draft).length} onClick={()=>setConfirmSave(true)}>Revisar y guardar checklist</button>}</div>}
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
  const recognition = s.tramite?.tipo_tramite.nombre === 'reconocimiento'
  const criterion = s.criterio_coincidencia ?? {minimo:80,inclusivo:true}
  const editable = estado === 'en_proceso'
  const comps = useAsync(() => api<{ data: Comparacion[] }>(`/coordinator/solicitudes/${s.id}/comparisons`).then(r => r.data), [s.id, estado])
  const curricula = useAsync(async () => {
    if (!editable || !s.estudiante || !s.carrera) return { origen: [], destino: [] }
    const [origen, destino, institutionalOrigins] = await Promise.all([
      loadCurricula({ tipo: 'origen', estudiante: s.estudiante.id, activa: 1, include_subjects: 1 }),
      loadCurricula({ tipo: 'institucional', carrera: s.carrera.id, activa: 1, include_subjects: 1 }),
      s.procedencia_origen === 'interna' ? api<{data: Malla[]}>(`/coordinator/solicitudes/${s.id}/origin-curricula`).then(r => r.data) : Promise.resolve([]),
    ])
    return { origen: [...origen, ...institutionalOrigins], destino }
  }, [s.id, editable, s.estudiante?.id, s.carrera?.id, s.procedencia_origen])
  const action = useAction()
  const [phase, setPhase] = useState<number | null>(null)
  const [confirmFinish, setConfirmFinish] = useState(false)
  const [deleteId, setDeleteId] = useState<number | null>(null)
  const [pair, setPair] = useState({ origen: '', destino: '' })
  const [editing, setEditing] = useState<number | null>(null)
  const [editNavigation, setEditNavigation] = useState(0)
  const editForm = useRef<HTMLFormElement>(null)
  const savingComparison = useRef(false)
  const [sourceSearch, setSourceSearch] = useState('')
  const [origins, setOrigins] = useState<number[]>([])
  const [mode, setModeState] = useState<'uno'|'dos'|'ciclo'>('uno')
  const [showComparative,setShowComparative]=useState(false)
  const previewTrigger = useRef<HTMLButtonElement>(null)
  const [target, setTarget] = useState('')
  const [percentage, setPercentage] = useState('')
  const [customPercentage, setCustomPercentage] = useState(false)
  const percentageOptions = [80, 85, 90, 95, 100]
  const percentageChoice = customPercentage || (percentage !== '' && !percentageOptions.includes(Number(percentage))) ? 'other' : percentage
  const [originGrades, setOriginGrades] = useState<Record<number,string>>({})
  const tableContext = { originInstitution: s.procedencia_origen === 'interna' ? 'Universidad Estatal de Bolívar' : s.procedencia_estudios, originCareer: s.carrera_origen ?? s.estudiante?.antecedente_academico?.carrera_origen, destinationCareer: s.carrera?.nombre, recognition: s.tramite?.tipo_tramite.nombre === 'reconocimiento', criterion }
  const invalidPercentage = percentage !== '' && (criterion.inclusivo ? Number(percentage) < criterion.minimo : Number(percentage) <= criterion.minimo)
  const [confirmComparison, setConfirmComparison] = useState(false)
  const [note, setNote] = useState('')
  const [conclusionNote, setConclusionNote] = useState('')
  const rows = comps.data ?? []
  const readyOrigins = curricula.data?.origen.filter(m => m.asignaturas?.length) ?? []
  const readyDestinations = curricula.data?.destino.filter(m => m.asignaturas?.some(a => Number(a.numero_creditos) > 0)) ?? []
  const sourcesOf = (c: Comparacion) => c.asignaturas_origen?.length ? c.asignaturas_origen : c.asignatura_origen ? [c.asignatura_origen] : []
  const selectedOrigin = pair.origen || String(rows[0]?.asignatura_origen?.malla?.id ?? (readyOrigins.length === 1 ? readyOrigins[0].id : ''))
  const selectedDestination = pair.destino || String(rows[0]?.asignatura_destino?.malla?.id ?? (readyDestinations.length === 1 ? readyDestinations[0].id : ''))
  const activePhase = phase ?? (selectedOrigin && selectedDestination && selectedOrigin !== selectedDestination ? 1 : 0)
  useEffect(() => {
    if (!editNavigation || !editForm.current) return
    editForm.current.scrollIntoView({ behavior: 'smooth', block: 'start' })
    editForm.current.focus({ preventScroll: true })
  }, [editNavigation])
  const originCurriculum = curricula.data?.origen.find(m => m.id === Number(selectedOrigin))
  const destinationCurriculum = curricula.data?.destino.find(m => m.id === Number(selectedDestination))
  const sources = originCurriculum?.asignaturas ?? []
  const destinations = destinationCurriculum?.asignaturas ?? []
  const registeredNotes = tableContext.recognition && !!s.circuito_electronico
  const gradeKey = `${s.id}:${selectedOrigin}`
  const academicNotes = useAsync(() => registeredNotes && selectedOrigin ? api<{data:Record<string,number>}>(`/coordinator/solicitudes/${s.id}/academic-grades`, {query:{malla_id:selectedOrigin},fresh:true}).then(r=>({key:gradeKey,notes:r.data})) : Promise.resolve(null), [registeredNotes,gradeKey,comps.data])
  const registryGrades:Record<number,string> = registeredNotes ? Object.fromEntries(Object.entries(academicNotes.data?.key===gradeKey?academicNotes.data.notes:{}).map(([key,value])=>[key,String(value)])) : {}
  const effectiveGrades:Record<number,string> = {...originGrades,...registryGrades}

  const otherRows = rows.filter(c => c.id !== editing)
  const usedOrigins = new Set(otherRows.flatMap(c => sourcesOf(c).map(a => a.id)))
  const usedTargets = new Set(otherRows.map(c => c.asignatura_destino?.id))
  const credits = sources.filter(a => origins.includes(a.id)).reduce((sum, a) => sum + Number(a.numero_creditos), 0)
  const destinationCredits = Number(destinations.find(a => a.id === Number(target))?.numero_creditos ?? 0)
  const selectedGrades = origins.map(id=>effectiveGrades[id])
  const gradesComplete = origins.length>0 && selectedGrades.every(value=>value!==undefined && value!=='' && Number(value)>=0 && Number(value)<=10)
  const destinationGrade = gradesComplete ? Math.round(selectedGrades.reduce((sum,value)=>sum+Math.round(Number(value)*100),0)/origins.length)/100 : null
  const comparisonDraftKey = JSON.stringify([origins,target,percentage,effectiveGrades,note,editing])
  useEffect(() => {
    setConfirmComparison(false)
    if (!editable || activePhase !== 1 || !origins.length || !target || !gradesComplete || (!recognition && (!percentage || invalidPercentage || Number(percentage)>100)) || savingComparison.current) return
    const timer = setTimeout(()=>setConfirmComparison(true),500)
    return ()=>clearTimeout(timer)
  },[comparisonDraftKey,editable,activePhase])
  useEffect(()=>{
    if(!registeredNotes)return
    const refresh=()=>{void academicNotes.reload()}
    window.addEventListener('focus',refresh)
    return ()=>window.removeEventListener('focus',refresh)
  },[registeredNotes,academicNotes.reload])
  function clearForm() { setConfirmComparison(false); setEditing(null); setOrigins([]); setTarget(''); setPercentage(''); setCustomPercentage(false); setOriginGrades({}); setNote(''); setDeleteId(null) }
  async function save() {
    setConfirmComparison(false)
    if (savingComparison.current) return
    savingComparison.current = true
    try {
      const ok = await action.run(() => api(editing ? `/coordinator/comparisons/${editing}` : `/coordinator/solicitudes/${s.id}/comparisons`, { method: editing ? 'PUT' : 'POST', body: { asignaturas_origen_ids: origins, asignatura_destino_id: Number(target), ...(recognition ? {} : {porcentaje_coincidencia: Number(percentage)}), observacion: note || null, calificaciones_origen: Object.fromEntries(origins.map(id=>[id,Number(effectiveGrades[id])])) } }), 'Equivalencia manual guardada. La revisión continúa abierta.')
      if (ok) { clearForm(); setDeleteId(null); await comps.reload(); onChanged() }
    } finally { savingComparison.current = false }
  }
  function changeMode(next:'uno'|'dos'|'ciclo') { if (next===mode) return; clearForm(); setModeState(next) }
  async function saveCycle(payload: CyclePayload) {
    const ok = await action.run(() => api(`/coordinator/solicitudes/${s.id}/comparisons/cycle`, { method: 'POST', body: { malla_origen_id: Number(selectedOrigin), malla_destino_id: Number(selectedDestination), ...payload } }), `${payload.equivalencias.length} equivalencia(s) del ciclo guardadas. Las materias pendientes se resuelven individualmente.`)
    if (ok) { await comps.reload(); onChanged() }
    return !!ok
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

  if (!editable && !s.resultado && !rows.length) return null
  return <Panel title="Análisis académico manual" actions={<button ref={previewTrigger} type="button" className="btn btn-outline comparison-preview-trigger" aria-label="Ver vista previa de comparaciones" title="Ver vista previa de comparaciones" aria-haspopup="dialog" onClick={() => setShowComparative(true)}><Eye size={20} aria-hidden="true" /></button>}>
    <Alert error={comps.error ?? curricula.error ?? academicNotes.error ?? action.error} message={action.message} />
    {editable && (curricula.loading && !curricula.data ? <Loading text="Cargando mallas..." /> : !curricula.data ? null : !readyOrigins.length || !readyDestinations.length ? <div className="api-info">No se encontraron {(!readyOrigins.length && !readyDestinations.length) ? 'mallas de origen y de destino' : !readyOrigins.length ? 'mallas de origen' : 'mallas de destino'} con asignaturas para este expediente. Verifica con la administración que las mallas correspondientes estén registradas y activas.</div> : <>
      <nav className="analysis-steps" aria-label="Pasos del análisis">{['1. Elegir mallas', '2. Agregar equivalencias', '3. Revisar y finalizar'].map((label, index) => <button type="button" key={label} aria-current={activePhase === index ? 'step' : undefined} disabled={action.busy || (index > 0 && (!selectedOrigin || !selectedDestination || selectedOrigin === selectedDestination))} className={activePhase === index ? 'is-current' : ''} onClick={() => { setPhase(index); setConfirmFinish(false) }}>{label}</button>)}</nav>
      <p className="field-hint">{activePhase === 0 ? 'Elige la malla de origen y la de destino. Quedarán vinculadas al guardar equivalencias.' : activePhase === 1 ? recognition ? 'Elige la materia de destino y sus materias de origen.' : 'Elige la materia de destino, sus materias de origen y la similitud.' : 'Revisa las equivalencias guardadas y el resultado. Finalizar cerrará la edición del análisis.'}</p>
      <div className="comparison-context"><strong>Carrera de destino: {s.carrera?.nombre??'Sin registrar'}</strong><p>Estudiante: {s.estudiante?.nombres_completos} · Carrera de origen: {tableContext.originCareer??'Sin registrar'}</p>{selectedOrigin&&selectedDestination&&<p>Origen: {originCurriculum?.nombre??'Malla vinculada'} → Destino: {destinationCurriculum?.nombre??'Malla vinculada'}</p>}{rows.length>0&&<p>Para cambiar las mallas, retira primero sus equivalencias.</p>}</div>
      {activePhase === 0 && <div className="analysis-stage"><h4>Selecciona las dos mallas</h4><div className="form-grid">
        <Field label="Malla de origen"><select required disabled={rows.length > 0} value={selectedOrigin} onChange={e => { setPair({ ...pair, origen: e.target.value }); clearForm() }}><option value="">Selecciona una malla</option>{readyOrigins.map(m => <option key={m.id} value={m.id}>{m.nombre}</option>)}</select></Field>
        <Field label="Malla de destino UEB"><select required disabled={rows.length > 0} value={selectedDestination} onChange={e => { setPair({ ...pair, destino: e.target.value }); clearForm() }}><option value="">Selecciona una malla</option>{readyDestinations.map(m => <option key={m.id} value={m.id}>{m.nombre}</option>)}</select></Field>
      </div>{selectedOrigin && selectedOrigin === selectedDestination && <p className="field-hint">Selecciona dos mallas diferentes para comparar.</p>}<div className="form-actions"><button type="button" className="btn btn-primary" disabled={!selectedOrigin || !selectedDestination || selectedOrigin === selectedDestination} onClick={() => setPhase(1)}>Continuar a equivalencias</button></div></div>}
      {activePhase === 1 && selectedOrigin && selectedDestination && <>
      <fieldset className="comparison-mode" disabled={action.busy}><legend>Modalidad de comparación</legend><div className="percentage-options" role="group" aria-label="Modalidad de comparación">{([['uno','Una a una','Una materia antigua → una nueva; conserva la nota de origen'],['dos','Dos a una','Dos materias antiguas → una nueva; promedio de ambas notas'],['ciclo','Por ciclo','Materias del ciclo antiguo → materias del ciclo nuevo; cada pareja conserva su nota']] as const).map(([value,label,hint])=><button key={value} type="button" className={mode===value?'is-selected':''} aria-pressed={mode===value} title={hint} onClick={()=>changeMode(value)}>{label}</button>)}</div><small className="field-hint">{mode==='uno'?'Una materia antigua → una nueva. Conserva la nota de origen.':mode==='dos'?'Dos materias antiguas → una nueva. La nota de destino es el promedio de ambas.':'Prepara varias equivalencias individuales a partir de un ciclo de cada malla. Cada pareja conserva su nota.'}</small></fieldset>
      {mode==='ciclo' ? <CycleEquivalences key={`${selectedOrigin}-${selectedDestination}-${rows.length}`} sources={sources} destinations={destinations} usedOrigins={usedOrigins} usedTargets={usedTargets} recognition={recognition} registeredNotes={registeredNotes} registryGrades={registryGrades} criterion={criterion} initialCycle={s.ciclo_academico} busy={action.busy} onSave={saveCycle}/> : <form ref={editForm} tabIndex={-1} className="form-grid manual-comparison-form" onSubmit={event=>{event.preventDefault();setConfirmComparison(true)}}>
        <div className="comparison-controls-workspace">
        {registeredNotes && <p className="field-hint"><a href={href('registro-notas')}>Consultar o completar Registro de Notas</a>. Las correcciones se aplican mientras el análisis siga editable.</p>}
        <CurriculumComparison key={`${selectedOrigin}-${selectedDestination}`} initialCycle={s.ciclo_academico} originName={originCurriculum?.nombre} destinationName={destinationCurriculum?.nombre} sources={sources} destinations={destinations} origins={origins} target={target} grades={effectiveGrades} readOnlyGrades={registeredNotes} registryGrades={registryGrades} onGrades={setOriginGrades} destinationGrade={destinationGrade} usedOrigins={usedOrigins} usedTargets={usedTargets} search={sourceSearch} onSearch={setSourceSearch} onOrigins={setOrigins} onTarget={setTarget} busy={action.busy} maxOrigins={mode==='uno'?1:2}/>
        {!recognition && <fieldset className="percentage-field"><legend>Similitud de contenidos (%) <span className="required-mark" aria-hidden="true">*</span></legend><div className="percentage-options">{percentageOptions.map(value=><button key={value} type="button" className={percentageChoice===String(value)?'is-selected':''} aria-label={`${value} % de similitud`} aria-pressed={percentageChoice===String(value)} onClick={()=>{setCustomPercentage(false);setPercentage(String(value));action.setError(null)}}><Percent size={16} aria-hidden="true" />{value} %</button>)}<button type="button" className={percentageChoice==='other'?'is-selected':''} aria-pressed={percentageChoice==='other'} onClick={()=>{setCustomPercentage(true);setPercentage('');action.setError(null)}}><PencilLine size={16} aria-hidden="true" />Otro valor</button></div>{percentageChoice==='other'&&<input aria-label="Otro porcentaje de similitud" placeholder="Ej.: 82,5" required type="number" min={criterion.minimo} max={100} step="0.01" value={percentage} onChange={e=>{setPercentage(e.target.value);action.setError(null)}}/>}<small className="field-hint">Coincidencia {criterion.inclusivo?'mínima de':'mayor a'} {criterion.minimo} %; máximo 100 %.</small>{(fieldError(action.error,'porcentaje_coincidencia')||invalidPercentage)&&<span className="field-error" role="alert">{fieldError(action.error,'porcentaje_coincidencia')??`Revisa el mínimo de ${criterion.minimo} % indicado.`}</span>}</fieldset>}
        {fieldError(action.error,'calificaciones_origen')&&<span className="field-error" role="alert">{fieldError(action.error,'calificaciones_origen')}</span>}
        <Field label="Justificación de la equivalencia"><textarea maxLength={2000} value={note} onChange={e => setNote(e.target.value)} placeholder="Describe los contenidos revisados y el motivo de tu decisión." /></Field>
        <div className="analysis-credit-summary">Créditos de origen: <strong>{credits}</strong> · Destino: <strong>{destinationCredits}</strong>{target && credits < destinationCredits && <p>Los créditos de origen son insuficientes para cubrir la materia de destino.</p>}</div>
        <div className="form-actions comparison-save"><span className="field-hint" role={action.error ? "alert" : "status"}>{action.error?.message || action.message || (!target ? 'Selecciona primero la materia de destino.' : !origins.length ? 'Marca al menos una materia de origen.' : !gradesComplete ? 'Escribe la nota de las materias de origen que no tienen nota registrada.' : !recognition && !percentage ? 'Indica el porcentaje de similitud.' : 'Lista para confirmar.')}</span>{editing && <><button type="button" className="btn btn-danger" disabled={action.busy} onClick={()=>setDeleteId(editing)}>Eliminar equivalencia</button><button type="button" className="btn btn-outline" onClick={clearForm}>Cancelar edición</button></>}{confirmComparison ? <><span>¿Confirmar esta equivalencia?</span><button type="button" className="btn btn-outline" disabled={action.busy} onClick={()=>setConfirmComparison(false)}>Seguir revisando</button><button type="button" className="btn btn-primary" disabled={action.busy} onClick={()=>void save()}>Confirmar y guardar automáticamente</button></> : <button className="btn btn-primary" disabled={action.busy || !origins.length || origins.length > 2 || !gradesComplete || !target || (mode==='dos' && origins.length!==2) || (!recognition && (percentage === '' || invalidPercentage || Number(percentage) > 100))}>{action.busy ? 'Guardando…' : action.error ? 'Reintentar comparación' : editing ? 'Revisar cambios' : 'Confirmar comparación'}</button>}</div>
        </div>
      </form>}
      </>}
    </>)}
    {editable && activePhase === 1 && rows.length > 0 && <div className="form-actions"><span>{rows.length} equivalencia(s) guardada(s).</span><button type="button" className="btn btn-outline" disabled={editing !== null} onClick={() => setPhase(2)}>Continuar a revisión final</button></div>}
    {deleteId !== null && <div className="confirm-banner" role="alert"><strong>¿Eliminar esta equivalencia? El resultado se recalculará.</strong><button className="btn btn-outline" onClick={() => setDeleteId(null)}>Cancelar</button><button className="btn btn-danger" disabled={action.busy} onClick={() => remove(deleteId)}>Confirmar eliminación</button></div>}
    {showComparative && <ComparisonPreview rows={rows} context={tableContext} onClose={() => { setShowComparative(false); requestAnimationFrame(() => previewTrigger.current?.focus()) }} />}
    {rows.length > 0 && <><h4>Equivalencias guardadas ({rows.length})</h4><CorrespondenceTable rows={rows} context={tableContext} editable={editable} busy={action.busy} onEdit={id=>{const c=rows.find(row=>row.id===id);if(!c)return;const selected=sourcesOf(c);setPhase(1);setModeState(selected.length===2?'dos':'uno');setEditing(c.id);setOrigins(selected.map(a=>a.id));setTarget(String(c.asignatura_destino?.id??''));setPercentage(String(Number(c.porcentaje_coincidencia)));setCustomPercentage(false);setOriginGrades(Object.fromEntries(selected.map(a=>[a.id,c.calificaciones_origen?.[a.id]!=null?String(c.calificaciones_origen[a.id]):selected.length===1&&c.calificacion_origen!=null?String(Number(c.calificacion_origen)):''])));setNote(c.observacion??'');setEditNavigation(value=>value+1)}}/></>}
    {editable && activePhase === 2 && selectedOrigin && selectedDestination && <form className="analysis-finalize" onSubmit={finish}><Field label="Conclusión de la revisión" hint={!rows.length ? 'Explica por qué no existen equivalencias; este texto es obligatorio si no registraste ninguna.' : 'Puedes resumir los criterios revisados y las materias que no tienen equivalencia.'}><textarea required={!rows.length} maxLength={2000} value={conclusionNote} onChange={e => setConclusionNote(e.target.value)} /></Field>{confirmFinish ? <div className="confirm-banner" role="alert"><div><strong>¿Finalizar este análisis?</strong><p>Se guardará la conclusión y se cerrará la edición. Después podrás generar el informe académico.</p></div><button type="button" className="btn btn-outline" onClick={() => setConfirmFinish(false)}>Volver a revisar</button><button className="btn btn-primary" disabled={action.busy || editing !== null}>Confirmar y finalizar análisis</button></div> : <button className="btn btn-primary" disabled={action.busy || editing !== null}>Finalizar análisis manual</button>}</form>}
    {s.resultado && <div className="result-summary"><KeyValue items={[
      [editable ? 'Resultado provisional' : 'Resultado', academicConclusion(s.tramite?.tipo_tramite.nombre, s.resultado.conclusion_general, s.resultado.total_creditos_reconocidos)],
      ['Créditos reconocidos', s.resultado.total_creditos_reconocidos],
      ['Créditos de destino', s.resultado.total_creditos_destino],
      ['Cobertura de destino', s.resultado.porcentaje_cobertura != null ? s.resultado.porcentaje_cobertura + '%' : 'Sin registro'],
      ['Informe', s.resultado.informe_tecnico_disponible ? 'Disponible' : 'Pendiente de generación'],
    ]} /><details className="workspace-help"><summary>¿Cómo se calcula la cobertura?</summary><p>Créditos reconocidos ÷ créditos totales de destino × 100. La similitud mide el contenido de cada equivalencia.</p></details><div className="page-actions">
      {['revisado', 'aprobado'].includes(estado) && !s.resultado.informe_tecnico_disponible && <div className="form-actions"><button className="btn btn-primary" type="button" onClick={() => document.getElementById('academic-report')?.scrollIntoView({ behavior: 'smooth', block: 'start' })}>Continuar: preparar informe técnico</button></div>}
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

export function CoordinatorSolicitudDetalle({ id }: { id: number }) {
  const detail = useAsync(() => api<{ data: Detalle }>(`/coordinator/solicitudes/${id}`).then((r) => r.data), [id])
  const refresh = () => { void detail.reload() }

  if (detail.loading && !detail.data) return <Loading />
  if (!detail.data) return <><PageHeader icon={FileText} title={`Solicitud #${id}`} back="solicitudes" /><Alert error={detail.error instanceof ApiError && detail.error.status === 404 ? new Error('La solicitud no existe o no pertenece a tu coordinación.') : detail.error} onRetry={detail.reload} /></>
  const s = detail.data
  const estado = s.estado_actual?.nombre ?? ''

  return (
    <>
      <PageHeader icon={FileText} back={s.tramite?.tipo_tramite.nombre ?? "solicitudes"} kicker={`SOLICITUD #${s.id}`} title={s.estudiante?.nombres_completos ?? `Solicitud #${s.id}`} subtitle={s.tramite ? tramiteLabel(s.tramite) : undefined} actions={<StatusPill estado={estado} />} />
      {s.circuito_electronico && s.resultado?.informe_tecnico_disponible && <div className="workflow-next"><strong>Continúa con la firma y remisión electrónica del informe.</strong><a className="btn btn-primary" href={href(`decanato/${s.id}`)}>Abrir circuito de Decanato</a></div>}
      {s.tramite?.tipo_tramite.nombre !== 'reconocimiento' && <WorkflowProgress current={['pendiente', 'en_revision', 'observado', 'en_recepcion'].includes(estado) ? 0 : estado === 'en_proceso' ? 1 : ['revisado', 'aprobado'].includes(estado) ? 2 : 3} steps={[{ label: s.tramite?.tipo_tramite.nombre === 'reconocimiento' ? 'Requisitos propios' : 'Documentos', description: 'Revisar los configurados', target: 'review-documents' }, { label: 'Análisis académico', description: 'Comparar asignaturas', target: 'review-analysis' }, { label: 'Informe', description: 'Generar resultado', target: 'review-analysis' }, { label: s.secretaria_id ? 'Entrega por Secretaría' : 'Finalización', description: estado === 'cerrado' ? 'Trámite cerrado' : 'Consultar resultado', target: 'review-analysis' }]} />}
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
      <div className="api-info">{s.secretaria_id ? 'Secretaría recibe y remite el expediente. Coordinación realiza la revisión académica. Al generar el informe, Secretaría registrará la entrega del resultado y el cierre administrativo.' : 'Reconocimiento no requiere checklist documental. Coordinación realiza el análisis y firma el informe; Secretaría prepara la resolución, Decanato la firma y Coordinación confirma la recepción final.'}</div>
      {s.tramite?.tipo_tramite.nombre !== 'reconocimiento' && <div id="review-documents" className="workflow-section"><Documentos solicitudId={s.id} estado={estado} onChanged={refresh} /></div>}
      {!s.resultado && ['pendiente','en_recepcion','en_revision','observado','en_proceso'].includes(estado) && <ProcedureChange internal={s.procedencia_origen==='interna'} id={s.id} careerId={s.carrera?.id} current={s.tramite?.id} secretaryId={s.secretaria_id} onChanged={refresh}/>}
      {estado === 'en_proceso' && s.tramite?.tipo_tramite.nombre !== 'reconocimiento' && <div className="workflow-next"><strong>Checklist aprobado. Continúa con la comparación de mallas y asignaturas.</strong><button type="button" className="btn btn-primary" onClick={() => document.getElementById('review-analysis')?.scrollIntoView({ behavior: 'smooth', block: 'start' })}>Continuar a comparar mallas</button></div>}
      <div id="review-analysis" className="workflow-section"><Analisis s={s} onChanged={refresh} /></div>
      {s.resultado&&<AcademicDocuments ready={['revisado', 'aprobado'].includes(s.estado_actual?.nombre ?? '')} id={s.id} electronic={!!s.circuito_electronico} recognition={s.tramite?.tipo_tramite.nombre === 'reconocimiento'} generated={!!s.resultado.informe_tecnico_disponible} onChanged={refresh}/>}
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
