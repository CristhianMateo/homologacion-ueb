'use client'

import { FormEvent, useState } from 'react'
import { ArrowRight, GraduationCap } from 'lucide-react'
import { api } from '@/lib/api'
import { href, navigate } from '@/lib/router'
import { academicCycles } from '@/lib/format'
import { ProcessSelector } from '@/components/app/process-selector'
import { Alert, Empty, Field, KeyValue, Loading, PageHeader, Pager, Panel, fieldError, useAction, useAsync } from '@/components/app/ui'

type Student = { id: number; nombres: string; apellidos: string; cedula: string; email: string; carrera_id: number; ciclo_academico?: number | null; reconocimiento_activo_id?: number | null; puede_reenviar_credenciales?: boolean }
type Catalog = { facultades?: {id: number; nombre: string}[]; carreras: {id: number; nombre: string; facultad_id?: number | null; numero_ciclos?: number; modalidades: {id: number; nombre: string; activa: boolean}[]}[]; coordinaciones: {id: number; carrera_id: number; coordinador: string}[]; carreras_origen: {id: number; nombre: string}[]; tramites: {id: number; tipo_tramite: string; tipo_proceso: string}[] }
type StudentPage = {data: Student[]; current_page: number; last_page: number; total: number}

export function SecretaryStudents({base = '/secretary'}: {base?: '/secretary' | '/coordinator'}) {
  const recognition = base === '/coordinator'
  const [search, setSearch] = useState('')
  const [page, setPage] = useState(1)
  const [faculty, setFaculty] = useState('')
  const [career, setCareer] = useState('')
  const [selected, setSelected] = useState<Student | null>(null)
  const credentials = useAction()
  const query = new URLSearchParams(typeof window === 'undefined' ? '' : window.location.hash.split('?')[1] ?? '')
  const requested = recognition ? query.get('registro') : null
  const catalog = useAsync(() => api<{data: Catalog}>(recognition ? '/coordinator/student-register/catalog' : '/secretary/catalog').then(result => result.data), [base])
  const canBrowse = recognition || !!faculty
  const key = JSON.stringify([base, search, page, faculty, career, requested])
  const list = useAsync(() => (canBrowse ? api<StudentPage>(recognition ? '/coordinator/student-register' : '/secretary/students', {query: {search, page, registro: requested, facultad_id: faculty, carrera_id: career}, fresh: true}) : Promise.resolve({data: [], current_page: 1, last_page: 1, total: 0})).then(result => ({key, result})), [base, search, page, faculty, career, requested])
  const current = list.data?.key === key ? list.data.result : null
  const chosen = selected ?? current?.data.find(student => student.id === Number(requested))
  const returnPath = `reconocimiento?ciclo=${encodeURIComponent(query.get('ciclo') ?? 'all')}&carrera=${encodeURIComponent(query.get('carrera') ?? '')}`
  if (chosen && recognition && chosen.reconocimiento_activo_id) return <><PageHeader title="Continuar reconocimiento" subtitle={`${chosen.nombres} ${chosen.apellidos}`} /><Panel title="El estudiante ya tiene un reconocimiento en curso"><div className="form-actions"><a className="btn btn-primary" href={href(`solicitudes/${chosen.reconocimiento_activo_id}`)}>Continuar reconocimiento <ArrowRight size={15}/></a><a className="btn btn-outline" href={href(returnPath)}>Volver a los ciclos</a></div></Panel></>
  if (chosen && catalog.data) return <StartForm key={chosen.id} base={base} student={chosen} catalog={catalog.data} cancel={() => requested ? navigate(returnPath) : setSelected(null)} />
  return <>
    <PageHeader icon={GraduationCap} kicker={recognition ? 'COORDINACIÓN' : 'SECRETARÍA DEL DECANATO'} title={recognition ? 'Iniciar reconocimiento' : 'Registrar homologación'} subtitle="Selecciona la facultad, filtra su carrera y elige un estudiante del padrón." />
    <Panel title="Estudiantes de tus carreras">
      <Alert error={list.error ?? catalog.error ?? credentials.error} message={credentials.message} />
      <div className="form-grid intake-filters">
        <Field label="Facultad"><select aria-label="Facultad del estudiante" value={faculty} onChange={event => {setFaculty(event.target.value); setCareer(''); setPage(1); setSelected(null)}}><option value="">Selecciona primero una facultad</option>{catalog.data?.facultades?.map(item => <option key={item.id} value={item.id}>{item.nombre}</option>)}</select></Field>
        <Field label="Carrera"><select aria-label="Carrera del estudiante" disabled={!faculty} value={career} onChange={event => {setCareer(event.target.value); setPage(1); setSelected(null)}}><option value="">Todas las carreras de esta facultad</option>{catalog.data?.carreras.filter(item => item.facultad_id === Number(faculty)).map(item => <option key={item.id} value={item.id}>{item.nombre}</option>)}</select></Field>
        <Field label="Buscar por apellidos, nombres, identificación o correo"><input type="search" aria-label="Buscar estudiante para iniciar trámite" disabled={!canBrowse} value={search} onChange={event => {setSearch(event.target.value); setPage(1)}} /></Field>
      </div>
      {!canBrowse ? <Empty>Selecciona una facultad para consultar los estudiantes de sus carreras autorizadas.</Empty> : list.loading || list.refreshing || !current ? <Loading /> : current.data.length ? <div className="table-wrap"><table className="data-table"><thead><tr><th>Estudiante</th><th>Identificación</th><th>Carrera del padrón</th><th>Trámite</th></tr></thead><tbody>{current.data.map(student => <tr key={student.id}><td>{student.nombres} {student.apellidos}<small className="cell-sub">{student.email}</small></td><td>{student.cedula}</td><td>{catalog.data?.carreras.find(item => item.id === student.carrera_id)?.nombre ?? 'Carrera asignada'}</td><td><button className="btn btn-primary" disabled={!catalog.data} onClick={() => recognition && student.reconocimiento_activo_id ? navigate(`solicitudes/${student.reconocimiento_activo_id}`) : setSelected(student)}>{recognition && student.reconocimiento_activo_id ? 'Continuar reconocimiento' : 'Iniciar trámite'} <ArrowRight size={14}/></button>{!recognition && student.puede_reenviar_credenciales && <button className="btn btn-outline" disabled={credentials.busy} onClick={() => void credentials.run(() => api<{message: string}>(`/secretary/students/${student.id}/credentials`, {method: 'POST'})).then(result => {if (result) credentials.setMessage(result.message)})}>Reenviar credenciales</button>}</td></tr>)}</tbody></table></div> : <Empty>No se encontraron estudiantes. Revisa los filtros o solicita la carga del padrón de esta carrera.</Empty>}
      {canBrowse && current && <Pager meta={current} onPage={setPage} />}
    </Panel>
  </>
}

function StartForm({student, catalog, cancel, base}: {student: Student; catalog: Catalog; cancel: () => void; base: '/secretary' | '/coordinator'}) {
  const recognition = base === '/coordinator'
  const career = catalog.carreras.find(item => item.id === student.carrera_id)
  const action = useAction()
  const [form, setForm] = useState({coordinador_carrera_id: recognition ? String(catalog.coordinaciones.find(item => item.carrera_id === student.carrera_id)?.id ?? '') : '', tramite_proceso_id: recognition ? String(catalog.tramites[0]?.id ?? '') : '', modalidad_id: '', carrera_origen_id: '', universidad_origen: '', carrera_origen: '', tipo_institucion: 'publica', periodo_cursado: String(student.ciclo_academico ?? '')})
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
    const { carrera_origen_id, universidad_origen, carrera_origen, tipo_institucion, ...common } = form
    const originData = origin === 'interna' ? { carrera_origen_id: Number(carrera_origen_id) } : { universidad_origen: universidad_origen.trim(), carrera_origen: carrera_origen.trim(), tipo_institucion }
    const result = await action.run(() => api<{data: {id: number}}>(recognition ? '/coordinator/student-register/solicitudes' : '/secretary/solicitudes', {method: 'POST', body: {...common, ...originData, procedencia: origin, registro_id: student.id, facultad_id: career?.facultad_id ?? null, coordinador_carrera_id: Number(form.coordinador_carrera_id), tramite_proceso_id: Number(form.tramite_proceso_id), modalidad_id: Number(form.modalidad_id)}}))
    if (result) navigate(`solicitudes/${result.data.id}`)
  }
  return <>
    <PageHeader kicker={recognition ? 'COORDINACIÓN' : 'SECRETARÍA DEL DECANATO'} title={recognition ? 'Registrar reconocimiento' : 'Registrar homologación'} subtitle="Completa los datos del trámite del estudiante seleccionado." />
    <Panel title={`${student.nombres} ${student.apellidos}`} actions={<button className="btn btn-outline" onClick={cancel}>Volver a estudiantes</button>}>
      <KeyValue items={[["Identificación", student.cedula], ["Correo", student.email], ["Carrera de destino", career?.nombre]]} />
      <Alert error={action.error} inlineFields />
      <p className="api-info">{recognition ? 'Reconocimiento se realiza únicamente dentro de la UEB y en tus carreras autorizadas. Continuarás al análisis académico.' : 'Secretaría registra Homologación, recibe los documentos requeridos y remite el expediente a Coordinación.'}</p>
      {!recognition && !career?.facultad_id && <p className="api-alert" role="alert">La carrera de destino necesita una facultad activa antes de iniciar Homologación.</p>}
      <form onSubmit={submit} className="form-grid secretary-start-form">
        <div className="secretary-full"><ProcessSelector procedures={catalog.tramites} value={form.tramite_proceso_id} onChange={changeProcess} error={fieldError(action.error, 'tramite_proceso_id')} /></div>
        <Field label="Coordinador responsable" required error={fieldError(action.error, 'coordinador_carrera_id')}><select name="coordinador_carrera_id" required value={form.coordinador_carrera_id} onChange={event => change('coordinador_carrera_id', event.target.value)}><option value="">Selecciona la coordinación</option>{catalog.coordinaciones.filter(item => item.carrera_id === student.carrera_id).map(item => <option key={item.id} value={item.id}>{item.coordinador}</option>)}</select></Field>
        <Field label="Modalidad de destino" required error={fieldError(action.error, 'modalidad_id')}><select name="modalidad_id" required value={form.modalidad_id} onChange={event => change('modalidad_id', event.target.value)}><option value="">Selecciona la modalidad</option>{career?.modalidades.filter(item => item.activa).map(item => <option key={item.id} value={item.id}>{item.nombre}</option>)}</select></Field>
        {recognition && <div className="api-info">Institución de origen: Universidad Estatal de Bolívar.</div>}
        <Field label="Ciclo o semestre cursado" required error={fieldError(action.error, 'periodo_cursado')}><select name="periodo_cursado" required value={form.periodo_cursado} onChange={event => change('periodo_cursado', event.target.value)}><option value="">Selecciona el período</option>{academicCycles.slice(0, recognition ? career?.numero_ciclos ?? 10 : 10).map(cycle => <option key={cycle}>{cycle}</option>)}</select></Field>
        {origin === 'interna' ? <Field label="Carrera de origen en la UEB" required error={fieldError(action.error, 'carrera_origen_id')}><select name="carrera_origen_id" required value={form.carrera_origen_id} onChange={event => change('carrera_origen_id', event.target.value)}><option value="">Selecciona la carrera de origen</option>{catalog.carreras_origen.map(item => <option key={item.id} value={item.id}>{item.nombre}</option>)}</select></Field> : origin === 'externa' && !recognition ? <>
          <Field label="Institución de origen" required error={fieldError(action.error, 'universidad_origen')}><input name="universidad_origen" required maxLength={255} value={form.universidad_origen} onChange={event => change('universidad_origen', event.target.value)} /></Field>
          <Field label="Carrera de origen" required error={fieldError(action.error, 'carrera_origen')}><input name="carrera_origen" required maxLength={255} value={form.carrera_origen} onChange={event => change('carrera_origen', event.target.value)} /></Field>
          <Field label="Tipo de institución" error={fieldError(action.error, 'tipo_institucion')}><select name="tipo_institucion" value={form.tipo_institucion} onChange={event => change('tipo_institucion', event.target.value)}><option value="publica">Pública</option><option value="privada">Privada</option><option value="instituto">Instituto</option></select></Field>
        </> : null}
        <div className="form-actions"><button className="btn btn-primary" disabled={action.busy || !form.tramite_proceso_id || !origin || (!recognition && !career?.facultad_id)}>{action.busy ? 'Registrando…' : recognition ? 'Crear reconocimiento y continuar' : 'Crear solicitud e iniciar recepción'}</button></div>
      </form>
    </Panel>
  </>
}
