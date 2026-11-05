'use client'

import { FormEvent, useState } from 'react'
import { ArrowLeft, ArrowRight, BookOpen, GraduationCap, Users, UserRound } from 'lucide-react'
import { api } from '@/lib/api'
import { href, navigate } from '@/lib/router'
import { academicCycles, initials } from '@/lib/format'
import { useCoordinatorCareer } from '@/components/app/coordinator-career'
import { ProcessSelector } from '@/components/app/process-selector'
import { Alert, Empty, Field, Loading, NavigableRow, PageHeader, Pager, Panel, RowActions, fieldError, useAction, useAsync } from '@/components/app/ui'

type Student = { id: number; nombres: string; apellidos: string; cedula: string; email: string | null; carrera_id: number; modalidad_id?: number | null; ciclo_academico?: number | null; reconocimiento_activo_id?: number | null; puede_reenviar_credenciales?: boolean }
type Catalog = { facultades?: {id: number; nombre: string}[]; carreras: {id: number; nombre: string; facultad_id?: number | null; numero_ciclos?: number; modalidades: {id: number; nombre: string; activa: boolean}[]}[]; coordinaciones: {id: number; carrera_id: number; coordinador: string}[]; carreras_origen: {id: number; nombre: string}[]; tramites: {id: number; tipo_tramite: string; tipo_proceso: string}[] }
type CycleSummary = {total: number; sin_ciclo: number; ciclos: {ciclo: number; total: number}[]}

type StudentPage = {data: Student[]; current_page: number; last_page: number; total: number}

export function SecretaryStudents({base = '/secretary'}: {base?: '/secretary' | '/coordinator'}) {
  const recognition = base === '/coordinator'
  const [search, setSearch] = useState('')
  const [page, setPage] = useState(1)
  const scope = useCoordinatorCareer()
  const [career, setCareer] = useState('')
  const [cycle, setCycle] = useState('')
  const [selected, setSelected] = useState<Student | null>(null)
  const credentials = useAction()
  const query = new URLSearchParams(typeof window === 'undefined' ? '' : window.location.hash.split('?')[1] ?? '')
  const requested = recognition ? query.get('registro') : null
  const catalog = useAsync(() => api<{data: Catalog}>(recognition ? '/coordinator/student-register/catalog' : '/secretary/catalog').then(result => result.data), [base])
  const hasCareers = !!catalog.data?.carreras.length
  const canBrowse = recognition || (hasCareers && !!career)
  const selectedCareer = catalog.data?.carreras.find(item => item.id === Number(career))
  const canList = canBrowse && (recognition || !!cycle)
  const summaryKey = JSON.stringify([base, career, search, canBrowse])
  const summary = useAsync(() => !recognition && canBrowse ? api<{data: CycleSummary}>('/secretary/students/cycle-summary', {query: {carrera_id: career, search}, fresh: true}).then(result => ({key: summaryKey, result: result.data})) : Promise.resolve(null), [base, career, search, canBrowse])
  const totals = summary.data?.key === summaryKey ? summary.data.result : null
  const key = JSON.stringify([base, search, page, career, cycle, requested, canBrowse, scope?.careerId])
  const list = useAsync(() => (canList ? api<StudentPage>(recognition ? '/coordinator/student-register' : '/secretary/students', {query: {search, page, registro: requested, carrera_id: recognition ? (requested ? undefined : scope?.careerId||undefined) : career, ciclo: cycle && cycle !== 'none' ? cycle : undefined, sin_ciclo: cycle === 'none' ? 1 : undefined}, fresh: true}) : Promise.resolve({data: [], current_page: 1, last_page: 1, total: 0})).then(result => ({key, result})), [base, search, page, career, cycle, requested, canBrowse, canList, scope?.careerId])
  const current = list.data?.key === key ? list.data.result : null
  const cycleCount = career ? catalog.data?.carreras.find(item => item.id === Number(career))?.numero_ciclos ?? 10 : Math.max(0, ...(catalog.data?.carreras.map(item => item.numero_ciclos ?? 10) ?? []))
  const chosen = selected ?? current?.data.find(student => student.id === Number(requested))
  const returnPath = `reconocimiento?ciclo=${encodeURIComponent(query.get('ciclo') ?? 'all')}`
  if (chosen && recognition && chosen.reconocimiento_activo_id) return <><PageHeader title="Continuar reconocimiento" subtitle={`${chosen.nombres} ${chosen.apellidos}`} /><Panel title="El estudiante ya tiene un reconocimiento en curso"><div className="form-actions"><a className="btn btn-primary" href={href(`solicitudes/${chosen.reconocimiento_activo_id}`)}>Continuar reconocimiento <ArrowRight size={15}/></a><a className="btn btn-outline" href={href(returnPath)}>Volver a los ciclos</a></div></Panel></>
  if (chosen && catalog.data) return <StartForm key={chosen.id} base={base} student={chosen} catalog={catalog.data} cancel={() => requested ? navigate(returnPath) : setSelected(null)} />
  return <>
    <PageHeader icon={GraduationCap} kicker={recognition ? 'COORDINACIÓN' : 'SECRETARÍA DEL DECANATO'} title={recognition ? 'Iniciar reconocimiento' : 'Registrar homologación'} subtitle={recognition ? 'Filtra por ciclo o busca al estudiante para iniciar su trámite.' : 'Elige la carrera, consulta un ciclo y selecciona al estudiante para iniciar su homologación.'} />
    <Panel className={recognition ? undefined : "secretary-intake-directory"} title={recognition ? "Estudiantes de tus carreras" : "Selecciona al estudiante"}>
      <Alert error={list.error ?? catalog.error ?? summary.error ?? credentials.error} message={credentials.message} />
      {!recognition && <>
        <ol className="intake-directory-steps" aria-label="Pasos para seleccionar estudiante">
          <li className={!career ? 'is-current' : 'is-complete'} aria-current={!career ? 'step' : undefined}><span>1</span>Elige la carrera</li>
          <li className={career && !cycle ? 'is-current' : cycle ? 'is-complete' : ''} aria-current={career && !cycle ? 'step' : undefined}><span>2</span>Selecciona el ciclo</li>
          <li className={cycle ? 'is-current' : ''} aria-current={cycle ? 'step' : undefined}><span>3</span>Busca al estudiante</li>
        </ol>
        <section className="intake-career-picker">
          <span className="intake-career-icon"><BookOpen size={24} aria-hidden="true" /></span>
          <div><h3>¿En qué carrera vas a registrar la homologación?</h3><p>Consulta el padrón de una carrera de tu facultad.</p>
          <Field label="Carrera de destino"><select aria-label="Carrera del estudiante" disabled={!hasCareers} value={career} onChange={event => {setCareer(event.target.value); setCycle(''); setSearch(''); setPage(1); setSelected(null)}}><option value="">Selecciona una carrera</option>{catalog.data?.carreras.map(item => <option key={item.id} value={item.id}>{item.nombre}</option>)}</select></Field></div>
        </section>
      </>}
      {(recognition || canBrowse) && <div className="form-grid intake-filters">

        <Field label="Ciclo académico"><select aria-label="Ciclo del estudiante" disabled={!canBrowse} value={cycle} onChange={event => {setCycle(event.target.value); setPage(1); setSelected(null)}}><option value="">{recognition ? 'Todos los ciclos' : 'Selecciona un ciclo'}</option>{academicCycles.slice(0, cycleCount).map(item => <option key={item} value={item}>Ciclo {item}</option>)}<option value="none">Sin ciclo asignado</option></select></Field>
        <Field label="Buscar estudiante" hint="Por apellidos, nombres, identificación o correo."><input type="search" aria-label="Buscar estudiante para iniciar trámite" placeholder="Escribe un nombre, identificación o correo" maxLength={120} disabled={!canBrowse} value={search} onChange={event => {setSearch(event.target.value); setPage(1)}} /></Field>
      </div>}
      {!recognition && canBrowse && <section className="secretary-cycle-overview" aria-label="Estudiantes por ciclo" aria-busy={summary.loading || summary.refreshing}>
        <div className="intake-cycle-heading"><div><span className="intake-directory-eyebrow">PADRÓN POR CICLOS</span><h3>{selectedCareer?.nombre}</h3><p>Elige un ciclo para abrir su lista de estudiantes.</p></div><span className="intake-directory-total"><Users size={18} aria-hidden="true" /><strong>{totals?.total ?? '—'}</strong> estudiantes{search ? ' encontrados' : ' registrados'}</span></div>
        {totals?.total === 0 && <p className="intake-directory-notice">{search ? 'No hay coincidencias con esta búsqueda. Prueba con otro nombre o identificación.' : 'Esta carrera todavía no tiene estudiantes registrados. Solicita a Administración la carga de su padrón.'}</p>}
        <div className="secretary-cycle-grid">{[...academicCycles.slice(0, cycleCount), 'none'].map(value => {
          const label = value === 'none' ? 'Sin ciclo asignado' : `Ciclo ${value}`
          const count = value === 'none' ? totals?.sin_ciclo : totals?.ciclos?.find(item => item.ciclo === Number(value))?.total ?? (totals ? 0 : undefined)
          return <button key={value} type="button" data-cycle={value} className={`recognition-cycle-button intake-cycle-card ${cycle === value ? 'is-selected' : ''}`} aria-pressed={cycle === value} aria-label={`${label}: ${count ?? 'cargando'} estudiantes`} onClick={() => {setCycle(value); setPage(1); setSelected(null)}}><span className="intake-cycle-card-label"><GraduationCap size={19} aria-hidden="true" />{label}</span><span className="intake-cycle-card-bottom"><span><strong>{count ?? '—'}</strong> estudiantes</span><ArrowRight size={17} aria-hidden="true" /></span></button>
        })}</div>
        {cycle === 'none' && <p>Estos estudiantes no tienen ciclo registrado en el padrón. Administración o Coordinación debe confirmar y asignar su ciclo para que aparezcan en el grupo correspondiente.</p>}
      </section>}
      {(recognition || canBrowse) && <div className="intake-results" aria-live="polite"><span>{canList && current && !list.loading && !list.refreshing ? `${current.total} ${current.total === 1 ? 'estudiante encontrado' : 'estudiantes encontrados'}` : (recognition ? 'Estudiantes del padrón de tus carreras asignadas' : 'Estudiantes del padrón de tu facultad')}</span>{(career || cycle || search) && <button className="btn btn-ghost" onClick={() => {setCareer(''); setCycle(''); setSearch(''); setPage(1); setSelected(null)}}>Limpiar filtros</button>}</div>}
      {catalog.loading ? <Loading /> : !recognition && !hasCareers ? <Empty>No tienes carreras activas asignadas. Solicita al administrador que revise tu asignación.</Empty> : !recognition && !career ? <div className="intake-directory-welcome"><GraduationCap size={32} aria-hidden="true" /><h3>Empieza por elegir una carrera</h3><p>Después verás sus ciclos y podrás encontrar al estudiante que necesita realizar la homologación.</p></div> : !canList ? <Empty>Selecciona un ciclo académico o el grupo «Sin ciclo asignado» para ver sus estudiantes.</Empty> : list.loading || list.refreshing || !current ? <Loading /> : current.data.length ? <div className="table-wrap"><table className="data-table intake-students-table"><thead><tr><th>Estudiante</th><th>Identificación</th><th>Carrera del padrón</th><th>Ciclo</th><th>Trámite</th></tr></thead><tbody>{current.data.map(student => <NavigableRow key={student.id} label={`Iniciar trámite de ${student.nombres} ${student.apellidos}`} onOpen={() => recognition && student.reconocimiento_activo_id ? navigate(`solicitudes/${student.reconocimiento_activo_id}`) : setSelected(student)}><td><span className="table-person"><span className="table-person-avatar" aria-hidden="true">{initials(`${student.nombres} ${student.apellidos}`)}</span><span><strong>{student.nombres} {student.apellidos}</strong><small className="cell-sub">{student.email??'Correo pendiente'}</small></span></span></td><td>{student.cedula}</td><td>{catalog.data?.carreras.find(item => item.id === student.carrera_id)?.nombre ?? 'Carrera asignada'}</td><td>{student.ciclo_academico ? `Ciclo ${student.ciclo_academico}` : 'Sin asignar'}</td><td><div className="intake-student-actions"><button className="btn btn-primary" disabled={!catalog.data} onClick={() => recognition && student.reconocimiento_activo_id ? navigate(`solicitudes/${student.reconocimiento_activo_id}`) : setSelected(student)}>{recognition && student.reconocimiento_activo_id ? 'Continuar reconocimiento' : 'Iniciar trámite'} <ArrowRight size={14}/></button>{!recognition && student.puede_reenviar_credenciales && <RowActions label={`Más acciones para ${student.nombres} ${student.apellidos}`}><button className="btn btn-outline" disabled={credentials.busy} onClick={() => void credentials.run(() => api<{message: string}>(`/secretary/students/${student.id}/credentials`, {method: 'POST'})).then(result => {if (result) credentials.setMessage(result.message)})}>Reenviar credenciales</button></RowActions>}</div></td></NavigableRow>)}</tbody></table></div> : <Empty>No se encontraron estudiantes. Revisa los filtros o solicita la carga del padrón de esta carrera.</Empty>}
      {canList && current && <Pager meta={current} onPage={setPage} />}
    </Panel>
  </>
}

function StartForm({student, catalog, cancel, base}: {student: Student; catalog: Catalog; cancel: () => void; base: '/secretary' | '/coordinator'}) {
  const recognition = base === '/coordinator'
  const career = catalog.carreras.find(item => item.id === student.carrera_id)
  const coordinations = catalog.coordinaciones.filter(item => item.carrera_id === student.carrera_id)
  const singleCoordination = coordinations.length === 1 ? coordinations[0] : undefined
  const hasRecognitionCycle = !!career && !!student.ciclo_academico && student.ciclo_academico >= 1 && student.ciclo_academico <= (career.numero_ciclos ?? 10)
  const action = useAction()
  const [form, setForm] = useState({coordinador_carrera_id: String(singleCoordination?.id ?? ''), tramite_proceso_id: recognition ? String(catalog.tramites[0]?.id ?? '') : '', modalidad_id: String(student.modalidad_id ?? ''), carrera_origen_id: '', universidad_origen: '', carrera_origen: '', tipo_institucion: 'publica', periodo_cursado: String(student.ciclo_academico ?? ''), email: student.email ?? ''})
  const selectedProcess = catalog.tramites.find(item => item.id === Number(form.tramite_proceso_id))
  const origin = recognition || selectedProcess?.tipo_proceso === 'carreras_facultad' ? 'interna' : selectedProcess?.tipo_proceso === 'otra_universidad' ? 'externa' : ''
  const change = (field: keyof typeof form, value: string) => {setForm(previous => ({...previous, [field]: value})); action.setError(null)}
  function changeProcess(value: string) {
    setForm(previous => ({ ...previous, tramite_proceso_id: value, carrera_origen_id: '', universidad_origen: '', carrera_origen: '', tipo_institucion: 'publica' }))
    action.setError(null)
  }
  async function submit(event: FormEvent) {
    event.preventDefault()
    if (!origin) { action.setError(new Error('Selecciona el tipo de homologación antes de continuar.')); return }
    const { carrera_origen_id, universidad_origen, carrera_origen, tipo_institucion, email, ...common } = form
    const originData = origin === 'interna' ? { carrera_origen_id: Number(carrera_origen_id) } : { universidad_origen: universidad_origen.trim(), carrera_origen: carrera_origen.trim(), tipo_institucion }
    const result = await action.run(() => api<{data: {id: number}}>(recognition ? '/coordinator/student-register/solicitudes' : '/secretary/solicitudes', {method: 'POST', body: {...common, ...originData, ...(!student.email ? {email:email.trim()} : {}), procedencia: origin, registro_id: student.id, facultad_id: career?.facultad_id ?? null, coordinador_carrera_id: Number(form.coordinador_carrera_id), tramite_proceso_id: Number(form.tramite_proceso_id), modalidad_id: Number(form.modalidad_id)}}))
    if (result) navigate(`solicitudes/${result.data.id}`)
  }
  return <>
    <PageHeader kicker={recognition ? 'COORDINACIÓN' : 'SECRETARÍA DEL DECANATO'} title={recognition ? 'Registrar reconocimiento' : 'Registrar homologación'} subtitle="Revisa al estudiante y completa los datos para iniciar su trámite." />
    <Panel className="intake-start-panel" title="Datos del trámite" actions={<button type="button" className="btn btn-outline" disabled={action.busy} onClick={cancel}><ArrowLeft size={15} aria-hidden="true" /> Volver a estudiantes</button>}>
      <section className="intake-student-summary" aria-labelledby="intake-student-heading">
        <span className="intake-student-icon"><UserRound size={21} aria-hidden="true" /></span>
        <div className="intake-student-overview"><span>ESTUDIANTE SELECCIONADO</span><h3 id="intake-student-heading">{student.nombres} {student.apellidos}</h3><dl><div><dt>Identificación</dt><dd>{student.cedula}</dd></div><div><dt>Correo</dt><dd>{student.email??'Pendiente de completar'}</dd></div><div><dt>Carrera de destino</dt><dd>{career?.nombre ?? 'No disponible'}</dd></div>{recognition && <div><dt>Ciclo registrado</dt><dd>{hasRecognitionCycle ? `Ciclo ${student.ciclo_academico}` : 'Sin ciclo válido'}</dd></div>}</dl></div>
      </section>
      <Alert error={action.error} />
      {!recognition && !career?.facultad_id && <p className="api-alert" role="alert">La carrera de destino necesita una facultad activa antes de iniciar Homologación.</p>}
      {recognition && !hasRecognitionCycle && <div className="api-alert" role="alert">El estudiante no tiene un ciclo válido. Asígnale un ciclo antes de iniciar el reconocimiento. <a href={href('reconocimiento')}>Ir al padrón por ciclos</a></div>}
      {!coordinations.length && <p className="api-alert" role="alert">No hay una coordinación asignada a esta carrera. Solicita al administrador que revise la asignación.</p>}
      {recognition && coordinations.length > 1 && <p className="api-alert" role="alert">Hay más de una coordinación asignada a esta carrera. Solicita al administrador que revise la asignación.</p>}
      <form onSubmit={submit} className="secretary-start-form intake-start-form">
        <p className="intake-required-note">Los campos con <span aria-hidden="true">*</span> son obligatorios.</p>
        <section className="intake-form-section" aria-labelledby="intake-destination-heading">
        <div className="intake-section-heading"><span aria-hidden="true">1</span><div><h3 id="intake-destination-heading">Datos del trámite</h3><p>{recognition ? 'Confirma el proceso y la modalidad de destino.' : 'Selecciona el tipo de homologación y los datos de destino.'}</p></div></div>
        <div className="intake-section-fields">
        {!student.email && <Field label="Correo para crear la cuenta" required hint="El padrón se cargó sin correo. Complétalo para enviar el acceso y las notificaciones." error={fieldError(action.error,'email')}><input name="email" type="email" required maxLength={255} value={form.email} onChange={event=>change('email',event.target.value)}/></Field>}
        <div className="intake-field-full"><ProcessSelector procedures={catalog.tramites} value={form.tramite_proceso_id} onChange={changeProcess} error={fieldError(action.error, 'tramite_proceso_id')} /></div>
        {!recognition && coordinations.length > 1 && <Field label="Coordinador responsable" required error={fieldError(action.error, 'coordinador_carrera_id')}><select name="coordinador_carrera_id" required value={form.coordinador_carrera_id} onChange={event => change('coordinador_carrera_id', event.target.value)}><option value="">Selecciona la coordinación</option>{coordinations.map(item => <option key={item.id} value={item.id}>{item.coordinador}</option>)}</select></Field>}
        <Field label="Modalidad de destino" hint={student.modalidad_id ? 'Modalidad asignada en el padrón por Administración.' : undefined} required error={fieldError(action.error, 'modalidad_id')}><select name="modalidad_id" required disabled={!!student.modalidad_id} value={form.modalidad_id} onChange={event => change('modalidad_id', event.target.value)}><option value="">Selecciona la modalidad</option>{career?.modalidades.filter(item => item.activa && (!student.modalidad_id || item.id === student.modalidad_id)).map(item => <option key={item.id} value={item.id}>{item.nombre}</option>)}</select></Field>
        </div></section>
        <section className="intake-form-section" aria-labelledby="intake-origin-heading">
        <div className="intake-section-heading"><span aria-hidden="true">2</span><div><h3 id="intake-origin-heading">Estudios de origen</h3><p>{recognition ? 'Indica la carrera que cursó el estudiante en la UEB.' : 'Indica dónde estudió el estudiante y el ciclo cursado.'}</p></div></div>
        {recognition && <p className="intake-origin-note">Institución de origen <strong>Universidad Estatal de Bolívar</strong></p>}
        {!origin && <p className="intake-origin-note">Selecciona primero el tipo de homologación para completar los estudios de origen.</p>}
        <div className="intake-section-fields">
        {origin === 'interna' ? <Field label="Carrera de origen en la UEB" required error={fieldError(action.error, 'carrera_origen_id')}><select name="carrera_origen_id" required value={form.carrera_origen_id} onChange={event => change('carrera_origen_id', event.target.value)}><option value="">Selecciona la carrera de origen</option>{catalog.carreras_origen.map(item => <option key={item.id} value={item.id}>{item.nombre}</option>)}</select></Field> : origin === 'externa' && !recognition ? <>
          <Field label="Institución de origen" required error={fieldError(action.error, 'universidad_origen')}><input name="universidad_origen" required maxLength={255} value={form.universidad_origen} onChange={event => change('universidad_origen', event.target.value)} /></Field>
          <Field label="Carrera de origen" required error={fieldError(action.error, 'carrera_origen')}><input name="carrera_origen" required maxLength={255} value={form.carrera_origen} onChange={event => change('carrera_origen', event.target.value)} /></Field>
          <Field label="Tipo de institución" error={fieldError(action.error, 'tipo_institucion')}><select name="tipo_institucion" value={form.tipo_institucion} onChange={event => change('tipo_institucion', event.target.value)}><option value="publica">Pública</option><option value="privada">Privada</option><option value="instituto">Instituto</option></select></Field>
        </> : null}
        {!recognition && <Field label="Ciclo o semestre cursado" required error={fieldError(action.error, 'periodo_cursado')} hint="Confirma el ciclo correspondiente a los estudios de origen."><select name="periodo_cursado" required value={form.periodo_cursado} onChange={event => change('periodo_cursado', event.target.value)}><option value="">Selecciona el ciclo</option>{academicCycles.map(cycle => <option key={cycle}>{cycle}</option>)}</select></Field>}
        </div></section>
        <div className="intake-start-footer"><p><strong>¿Qué sigue?</strong><span>{recognition ? 'Continuarás al análisis y la comparación de materias.' : 'Continuarás a la recepción de los documentos del estudiante.'}</span></p><button className="btn btn-primary" disabled={action.busy || !form.tramite_proceso_id || !origin || !form.coordinador_carrera_id || (recognition && !hasRecognitionCycle) || (!recognition && !career?.facultad_id)}>{action.busy ? 'Registrando…' : recognition ? 'Crear reconocimiento y continuar' : 'Crear solicitud e iniciar recepción'} <ArrowRight size={16} aria-hidden="true" /></button></div>
      </form>
    </Panel>
  </>
}
