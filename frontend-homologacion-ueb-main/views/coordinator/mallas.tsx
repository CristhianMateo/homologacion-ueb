'use client'

import { FormEvent, useState } from 'react'
import { ArrowRight, Plus, BookOpen } from 'lucide-react'
import { api, download, upload, Paginated } from '@/lib/api'
import { href, navigate } from '@/lib/router'
import { Alert, CsvFileInput, CsvInstructions, Empty, Field, fieldError, KeyValue, Loading, PageHeader, Pager, Panel, useAction, useAsync } from '@/components/app/ui'
import { Asignatura, getCoordinatorCatalogo, Malla } from './catalogo'

function requestContext() {
  if (typeof window === 'undefined') return ''
  const id = new URLSearchParams(window.location.hash.split('?')[1] ?? '').get('solicitud')
  return id && /^\d+$/.test(id) ? id : ''
}

function NuevaMalla({ onCancel }: { onCancel: () => void }) {
  const catalogo = useAsync(() => getCoordinatorCatalogo(), [])
  const [studentSearch, setStudentSearch] = useState('')
  const students = useAsync(() => api<Paginated<{ id: number; nombres_completos: string; cedula: string }>>('/coordinator/students', { query: { per_page: 100, search: studentSearch } }), [studentSearch])
  const action = useAction()
  const [form, setForm] = useState({ nombre: '', tipo: 'institucional', carrera_id: '', estudiante_id: '' })

  async function submit(event: FormEvent) {
    event.preventDefault()
    const body = form.tipo === 'institucional'
      ? { nombre: form.nombre, tipo: form.tipo, carrera_id: Number(form.carrera_id), activa: true }
      : { nombre: form.nombre, tipo: form.tipo, estudiante_id: Number(form.estudiante_id), activa: true }
    const created = await action.run(() => api<{ data: Malla }>('/coordinator/curricula', { method: 'POST', body }))
    if (created) navigate(`mallas/${created.data.id}${requestContext() ? `?solicitud=${requestContext()}` : ''}`)
  }

  return (
    <Panel title="Nueva malla curricular" actions={<button className="btn btn-ghost" onClick={onCancel}>Cancelar</button>}>
      <Alert error={action.error ?? catalogo.error ?? students.error} />
      <form className="form-grid" onSubmit={submit}>
        <Field label="Nombre" hint="Usa el identificador de la versión del plan. La carrera y el estudiante se muestran por separado." error={fieldError(action.error, 'nombre')}><input required maxLength={150} value={form.nombre} onChange={(e) => setForm({ ...form, nombre: e.target.value })} placeholder="Ej.: Malla 2024" /></Field>
        <Field label="Tipo" hint="Institucional: plan de la UEB. Origen: materias que cursó el estudiante en la UEB u otra institución. Puedes registrarlas manualmente.">
          <select value={form.tipo} onChange={(e) => setForm({ ...form, tipo: e.target.value })}><option value="institucional">Institucional (UEB)</option><option value="origen">Origen (del estudiante)</option></select>
        </Field>
        {form.tipo === 'institucional' ? (
          <Field label="Carrera" error={fieldError(action.error, 'carrera_id')}>
            <select required value={form.carrera_id} onChange={(e) => setForm({ ...form, carrera_id: e.target.value })}><option value="">Selecciona…</option>{catalogo.data?.carreras.map((c) => <option key={c.id} value={c.id}>{c.nombre}</option>)}</select>
          </Field>
        ) : (
          <div><Field label="Buscar estudiante" hint="Escribe un nombre o identificación para localizarlo en tus carreras."><input type="search" value={studentSearch} onChange={e=>setStudentSearch(e.target.value)} placeholder="Nombre o identificación"/></Field><Field label="Estudiante" error={fieldError(action.error, 'estudiante_id')}>
            <select required value={form.estudiante_id} onChange={(e) => setForm({ ...form, estudiante_id: e.target.value })}><option value="">Selecciona…</option>{students.data?.data.map((s) => <option key={s.id} value={s.id}>{s.nombres_completos} ({s.cedula})</option>)}</select>
          </Field></div>
        )}
        <div className="form-actions"><button className="btn btn-primary" disabled={action.busy}>Crear malla</button></div>
      </form>
    </Panel>
  )
}

export function MallasList() {
  const [creating, setCreating] = useState(false)
  const [tipo, setTipo] = useState('')
  const [career, setCareer] = useState('')
  const catalog = useAsync(() => getCoordinatorCatalogo(), [])
  const [page, setPage] = useState(1)
  const list = useAsync(() => api<Paginated<Malla>>('/coordinator/curricula', { query: { tipo, carrera: career, page } }), [tipo, career, page])

  return (
    <>
      <PageHeader icon={BookOpen} kicker="PLANES DE ESTUDIO" title="Mallas curriculares" subtitle="Registra la malla institucional de tu carrera y la malla de origen de cada estudiante para poder compararlas." actions={!creating && <button className="btn btn-primary" onClick={() => setCreating(true)}><Plus size={15} /> Nueva malla</button>} />
      {requestContext() && <div className="workflow-next"><strong>Estás preparando las mallas del expediente #{requestContext()}.</strong> <a className="btn btn-outline" href={href(`solicitudes/${requestContext()}`)}>Volver al expediente</a></div>}
      <div className="analysis-guide"><strong>1. Crea o abre una malla · 2. Agrega sus materias · 3. Compara en el expediente</strong><p>Institucional: plan de la carrera UEB, reutilizable para sus estudiantes. Origen: plan cursado por un estudiante. En ambos casos puedes agregar materias manualmente o importar todas por CSV.</p></div>
      {creating && <NuevaMalla onCancel={() => setCreating(false)} />}
      <Panel actions={<select className="compact" value={tipo} onChange={(e) => { setTipo(e.target.value); if(e.target.value!=='institucional')setCareer(''); setPage(1) }} aria-label="Tipo"><option value="">Todos los tipos</option><option value="institucional">Institucionales</option><option value="origen">De origen</option></select>} title="Mallas registradas">
        <Alert error={list.error??catalog.error} onRetry={()=>{void list.reload();void catalog.reload()}} />
        <Field label="Carrera institucional" hint="Selecciona una carrera para consultar sus planes UEB. Las mallas de origen se identifican por estudiante."><select aria-label="Filtrar mallas por carrera" value={career} disabled={catalog.loading} onChange={e=>{setCareer(e.target.value);setTipo(e.target.value?'institucional':'');setPage(1)}}><option value="">Todas las carreras autorizadas</option>{catalog.data?.carreras?.map(c=><option key={c.id} value={c.id}>{c.nombre}</option>)}</select></Field>
        {career&&<div className="comparison-context"><strong>Carrera seleccionada: {catalog.data?.carreras?.find(c=>String(c.id)===career)?.nombre}</strong><p>Compara las versiones de sus mallas sin modificar sus nombres ni sus asignaturas.</p></div>}
        {list.loading && !list.data ? <Loading /> : list.data?.data.length ? (
          <div className="table-wrap"><table className="data-table">
            <thead><tr><th>Nombre</th><th>Tipo</th><th>Carrera / Estudiante</th><th>Estado</th><th /></tr></thead>
            <tbody>{list.data.data.map((m) => (
              <tr key={m.id} className="clickable" onClick={() => navigate(`mallas/${m.id}${requestContext() ? `?solicitud=${requestContext()}` : ''}`)}>
                <td><strong>{m.nombre}</strong></td><td>{m.tipo === 'institucional' ? 'Institucional' : 'Origen'}</td><td>{m.carrera?.nombre ?? m.estudiante?.nombres_completos ?? '—'}</td>
                <td><span className={`badge ${m.activa ? 'badge-ok' : 'badge-off'}`}>{m.activa ? 'Activa' : 'Inactiva'}</span></td>
                <td><a className="row-arrow" href={href(`mallas/${m.id}${requestContext() ? `?solicitud=${requestContext()}` : ''}`)} aria-label={`Abrir ${m.nombre}`}><ArrowRight size={16} /></a></td>
              </tr>
            ))}</tbody>
          </table></div>
        ) : <Empty>No hay mallas registradas.</Empty>}
        <Pager meta={list.data?.meta} onPage={setPage} />
      </Panel>
    </>
  )
}

const emptySubject = { codigo_asignatura: '', nombre_asignatura: '', numero_creditos: '', nivel_ciclo: '1' }

export function MallaDetalle({ id, base = '/coordinator' }: { id: number; base?: '/coordinator' | '/admin' }) {
  const malla = useAsync(() => api<{ data: Malla }>(`${base}/curricula/${id}`).then((r) => r.data), [id, base])
  const catalogo = useAsync(() => base === '/admin' ? Promise.resolve({ niveles_ciclo: Array.from({ length: 10 }, (_, index) => String(index + 1)) }) : getCoordinatorCatalogo(), [base])
  const action = useAction()
  const [form, setForm] = useState(emptySubject)

  if (malla.loading && !malla.data) return <Loading />
  if (!malla.data) return <><PageHeader icon={BookOpen} title="Malla curricular" back="mallas" /><Alert error={malla.error} onRetry={malla.reload} /></>
  const m = malla.data
  const asignaturas: Asignatura[] = m.asignaturas ?? []

  async function toggle() {
    const ok = await action.run(() => api(`${base}/curricula/${id}/status`, { method: 'PATCH', body: { activa: !m.activa } }), m.activa ? 'Malla desactivada.' : 'Malla activada.')
    if (ok) malla.reload()
  }

  async function addSubject(event: FormEvent) {
    event.preventDefault()
    const ok = await action.run(() => api(`${base}/curricula/${id}/subjects`, { method: 'POST', body: { ...form, numero_creditos: Number(form.numero_creditos) } }), 'Asignatura agregada.')
    if (ok) { setForm({ ...emptySubject, nivel_ciclo: form.nivel_ciclo }); malla.reload() }
  }

  const totalCreditos = asignaturas.reduce((sum, a) => sum + Number(a.numero_creditos), 0)

  return (
    <>
      <PageHeader icon={BookOpen} back={requestContext()?`mallas?solicitud=${requestContext()}`:'mallas'} kicker={m.tipo === 'institucional' ? 'MALLA INSTITUCIONAL' : 'MALLA DE ORIGEN'} title={m.nombre}
        actions={<button className="btn btn-outline" onClick={toggle} disabled={action.busy}>{m.activa ? 'Desactivar' : 'Activar'}</button>} />
      <Alert error={action.error} message={action.message} />
      <Panel title="Información">
        <KeyValue items={[[m.tipo === 'institucional' ? 'Carrera' : 'Estudiante', m.carrera?.nombre ?? m.estudiante?.nombres_completos], ['Estado', m.activa ? 'Activa' : 'Inactiva'], ['Asignaturas', asignaturas.length], ['Créditos totales', totalCreditos]]} />
        {base === '/admin' && <KeyValue items={[["Facultad", m.carrera?.facultad?.nombre], ["Modalidad", m.modalidad?.nombre ?? 'Sin modalidad registrada']]} />}
      </Panel>
      {requestContext() && <div className="workflow-next"><a className="btn btn-outline" href={href(`solicitudes/${requestContext()}`)}>Volver al expediente #{requestContext()}</a><a className="btn btn-ghost" href={href(`mallas?solicitud=${requestContext()}`)}>Preparar otra malla</a></div>}
      <SubjectImport base={base} curriculumId={id} onImported={malla.reload}/>
      <Panel title="Agregar asignatura manualmente">
        <form className="form-grid subject-form" onSubmit={addSubject}>
          <Field label="Código" error={fieldError(action.error, 'codigo_asignatura')}><input required maxLength={50} value={form.codigo_asignatura} onChange={(e) => setForm({ ...form, codigo_asignatura: e.target.value })} /></Field>
          <Field label="Nombre" error={fieldError(action.error, 'nombre_asignatura')}><input required maxLength={150} value={form.nombre_asignatura} onChange={(e) => setForm({ ...form, nombre_asignatura: e.target.value })} /></Field>
          <Field label="Créditos" error={fieldError(action.error, 'numero_creditos')}><input required type="number" min={0} value={form.numero_creditos} onChange={(e) => setForm({ ...form, numero_creditos: e.target.value })} /></Field>
          <Field label="Ciclo" error={fieldError(action.error, 'nivel_ciclo')}><select value={form.nivel_ciclo} onChange={(e) => setForm({ ...form, nivel_ciclo: e.target.value })}>{(catalogo.data?.niveles_ciclo ?? ['1']).filter(n=>Number(n)<=(m.carrera?.numero_ciclos??10)).map((n) => <option key={n} value={n}>{String(n)}</option>)}</select></Field>
          <div className="form-actions"><button className="btn btn-primary" disabled={action.busy}><Plus size={14} /> Agregar</button></div>
        </form>
        {asignaturas.length ? (
          <div className="table-wrap"><table className="data-table">
            <thead><tr><th>Código</th><th>Asignatura</th><th>Ciclo</th><th>Créditos</th></tr></thead>
            <tbody>{asignaturas.map((a) => <tr key={a.id}><td>{a.codigo_asignatura}</td><td>{a.nombre_asignatura}</td><td>{a.nivel_ciclo}</td><td>{a.numero_creditos}</td></tr>)}</tbody>
          </table></div>
        ) : <Empty>Esta malla aún no tiene asignaturas.</Empty>}
      </Panel>
    </>
  )
}

type SubjectPreview = { filas: {fila:number;codigo:string;nombre:string;estado:string;detalle:string}[]; nuevos:number;existentes:number;errores:number;confirmado:boolean }
function SubjectImport({ curriculumId, onImported, base = '/coordinator' }: { curriculumId:number;onImported:()=>Promise<void>;base?: '/coordinator' | '/admin' }) {
  const action = useAction({persistErrors:true})
  const [file,setFile] = useState<File|null>(null)
  const [preview,setPreview] = useState<SubjectPreview|null>(null)
  async function validate(confirmar:boolean) {
    if(!file)return
    const result = await action.run(()=>upload<{data:SubjectPreview;message:string}>(`${base}/curricula/${curriculumId}/subjects/import`,{archivo:file,confirmar:confirmar?'1':'0'}))
    if(result){setPreview(result.data);action.setMessage(result.message);if(result.data.confirmado)await onImported()}
  }
  return <Panel className="csv-import-panel" title="Importar asignaturas por CSV" actions={<button className="btn btn-outline btn-csv-outline" disabled={action.busy} onClick={()=>action.run(()=>download(`${base}/curricula/subjects-template`,'plantilla-asignaturas.csv'))}>Descargar plantilla CSV</button>}>
    <CsvInstructions steps={[{title:'Descarga la plantilla',description:'Obtén el CSV con las columnas de código, nombre, créditos y ciclo.'},{title:'Completa las asignaturas',description:'Incluye solo las materias de esta malla. Reemplaza el ejemplo y guarda como CSV UTF-8.'},{title:'Selecciona y valida',description:'Selecciona tu archivo y pulsa «Validar archivo» para revisar las filas.'},{title:'Confirma la importación',description:'Corrige los errores antes de confirmar. Los datos se guardan al pulsar «Confirmar importación».'}]}>
      <p><strong>Ciclos permitidos:</strong> números del 1 al total de ciclos de la carrera (máximo 10). También se aceptan los nombres de ciclos de las plantillas anteriores.</p>
      <p><strong>Asignaturas existentes:</strong> se conservan si tienen los mismos datos. Si un código tiene información diferente, se mostrará el conflicto antes de importar.</p>
    </CsvInstructions>
    <Alert error={action.error} message={action.message}/>
    <Field label="Archivo de asignaturas"><CsvFileInput disabled={action.busy} onChange={e=>{setFile(e.target.files?.[0]??null);setPreview(null);action.setError(null);action.setMessage('')}}/></Field>
    <div className="form-actions"><button type="button" className="btn btn-outline btn-csv-outline" disabled={!file||action.busy} onClick={()=>validate(false)}>{action.busy?'Procesando…':'1. Validar archivo'}</button></div>
    {preview&&<><div className="api-info">{preview.nuevos} nuevas · {preview.existentes} existentes · {preview.errores} con errores. {preview.confirmado?'Importación completada.':preview.errores?'Corrige el archivo y vuelve a validarlo. No se guardó ninguna fila.':'Revisa las filas y confirma para guardarlas.'}</div><div className="table-wrap subject-import-preview"><table className="data-table"><thead><tr><th>Fila</th><th>Código</th><th>Asignatura</th><th>Resultado</th><th>Detalle</th></tr></thead><tbody>{preview.filas.map(row=><tr key={row.fila}><td>{row.fila}</td><td>{row.codigo}</td><td>{row.nombre}</td><td>{row.estado==='nuevo'?'Nueva':row.estado==='existente'?'Existente':'Error'}</td><td>{row.detalle}</td></tr>)}</tbody></table></div>{!preview.confirmado&&<div className="form-actions"><button className="btn btn-primary btn-csv" disabled={action.busy||preview.errores>0||preview.nuevos===0} onClick={()=>validate(true)}>2. Confirmar importación de {preview.nuevos} asignaturas</button></div>}</>}
  </Panel>
}
