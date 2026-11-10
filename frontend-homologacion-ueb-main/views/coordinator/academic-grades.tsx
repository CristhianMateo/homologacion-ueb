'use client'

import { useEffect, useState } from 'react'
import { ArrowLeft, BookOpenCheck } from 'lucide-react'
import { api } from '@/lib/api'
import { Alert, Empty, Field, Loading, PageHeader, Pager, Panel, useAction, useAsync } from '@/components/app/ui'

type Career = {id:number; nombre:string; numero_ciclos?:number}
type Curriculum = {id:number; nombre:string; carrera:{id:number}; tipo:string; activa:boolean;estudiante?:string|null}
type Student = {id:number; nombres:string; apellidos:string; cedula:string; paralelo?:string}
type Sheet = {version:number; notas:Record<string,number>; completado_at:string|null}
type Editor = {estudiante:Student; asignaturas:{id:number; nombre_asignatura:string; codigo_asignatura:string}[]; registro:Sheet|null; historial:{version:number; created_at:string; motivo:string|null}[]}

export function AcademicGrades() {
  const [career,setCareer]=useState(''), [cycle,setCycle]=useState(''), [curriculum,setCurriculum]=useState(''), [status,setStatus]=useState('pendientes'), [page,setPage]=useState(1), [search,setSearch]=useState(''), [student,setStudent]=useState<Student|null>(null)
  const catalog=useAsync(()=>api<{data:{carreras:Career[]}}>('/coordinator/student-register/catalog').then(r=>r.data),[])
  const plans=useAsync(()=>career?api<{data:Curriculum[]}>('/coordinator/academic-grades/curricula',{query:{carrera_id:career}}).then(r=>r.data):Promise.resolve([]),[career])
  const ready=!!career&&!!cycle&&!!curriculum
  const key=JSON.stringify([career,cycle,curriculum,status,page,search])
  const list=useAsync(()=>ready?api<{data:Student[];current_page:number;last_page:number;total:number}>('/coordinator/academic-grades',{query:{carrera_id:career,ciclo:cycle,malla_id:curriculum,estado:status,page,search},fresh:true}).then(result=>({key,result})):Promise.resolve(null),[key,ready])
  const current=list.data?.key===key?list.data.result:null
  function changeCareer(value:string){setCareer(value);setCycle('');setCurriculum('');setPage(1);setStudent(null)}
  if(student)return <GradeEditor student={student} curriculum={curriculum} cycle={cycle} onBack={()=>{setStudent(null);void list.reload()}} />
  return <><PageHeader icon={BookOpenCheck} title="Registro de Notas" kicker="COORDINACIÓN" subtitle="Registra las calificaciones de la malla antigua. Se recuperarán automáticamente durante el reconocimiento." />
    <Panel title="Calificaciones por carrera y ciclo"><Alert error={catalog.error??plans.error??list.error}/><div className="form-grid">
      <Field label="Carrera"><select aria-label="Carrera para notas" value={career} onChange={e=>changeCareer(e.target.value)}><option value="">Selecciona una carrera</option>{catalog.data?.carreras.map(c=><option key={c.id} value={c.id}>{c.nombre}</option>)}</select></Field>
      <Field label="Ciclo académico"><select aria-label="Ciclo para notas" disabled={!career} value={cycle} onChange={e=>{setCycle(e.target.value);setPage(1)}}><option value="">Selecciona un ciclo</option>{Array.from({length:catalog.data?.carreras.find(c=>c.id===Number(career))?.numero_ciclos??10},(_,i)=><option key={i+1} value={i+1}>{i+1}</option>)}</select></Field>
      <Field label="Malla curricular antigua"><select aria-label="Malla antigua para notas" disabled={!career||plans.loading||plans.refreshing} value={curriculum} onChange={e=>{setCurriculum(e.target.value);setPage(1)}}><option value="">Selecciona la malla anterior</option>{plans.data?.filter(m=>m.carrera.id===Number(career)).map(m=><option key={m.id} value={m.id}>{m.nombre}{m.estudiante?` · ${m.estudiante}`:''}</option>)}</select></Field>
      <Field label="Buscar estudiante"><input type="search" value={search} maxLength={120} onChange={e=>{setSearch(e.target.value);setPage(1)}} placeholder="Nombre, apellido o identificación"/></Field>
    </div><div className="form-actions">{['pendientes','completados'].map(value=><button type="button" className={`btn ${status===value?'btn-primary':'btn-outline'}`} aria-pressed={status===value} key={value} onClick={()=>{setStatus(value);setPage(1)}}>{value==='pendientes'?'Notas pendientes':'Registros completados'}</button>)}</div>
    {!ready?<Empty>Selecciona carrera, ciclo y malla antigua para consultar los estudiantes.</Empty>:list.error?<Empty>No se pudo consultar el padrón. <button className="btn btn-outline" onClick={()=>void list.reload()}>Reintentar</button></Empty>:list.loading||list.refreshing||!current?<Loading/>:current.data.length?<div className="table-wrap"><table className="data-table"><thead><tr><th>Estudiante</th><th>Identificación</th><th>Paralelo</th><th>Registro</th></tr></thead><tbody>{current.data.map(s=><tr key={s.id}><td>{s.apellidos} {s.nombres}</td><td>{s.cedula}</td><td>{s.paralelo??'Sin paralelo'}</td><td><button className="btn btn-outline" onClick={()=>setStudent(s)}>{status==='completados'?'Consultar o corregir':'Registrar notas'}</button></td></tr>)}</tbody></table></div>:<Empty>{status==='pendientes'?'No hay estudiantes pendientes para esta selección.':'No hay registros completados para esta selección.'}</Empty>}
    {current&&<Pager meta={current} onPage={setPage}/>}</Panel></>
}

function GradeEditor({student,curriculum,cycle,onBack}:{student:Student;curriculum:string;cycle:string;onBack:()=>void}) {
  const record=useAsync(()=>api<{data:Editor}>(`/coordinator/academic-grades/${student.id}`,{query:{malla_id:curriculum,ciclo:cycle},fresh:true}).then(r=>r.data),[student.id,curriculum,cycle])
  const [notes,setNotes]=useState<Record<string,string>>({}),[reason,setReason]=useState('')
  const action=useAction()
  useEffect(()=>{setNotes(Object.fromEntries(Object.entries(record.data?.registro?.notas??{}).map(([key,value])=>[key,String(value)])))},[record.data])
  async function save(complete:boolean){
    const result=await action.run(()=>api(`/coordinator/academic-grades/${student.id}`,{method:'PUT',body:{malla_id:Number(curriculum),ciclo:Number(cycle),version:record.data?.registro?.version??0,notas:Object.fromEntries(Object.entries(notes).filter(([,value])=>value!=='').map(([key,value])=>[key,Number(value)])),completar:complete,motivo:reason||null}}),'Notas guardadas correctamente.')
    if(result){if(complete)onBack();else await record.reload()}
  }
  return <><PageHeader title="Calificaciones del estudiante" subtitle={`${student.apellidos} ${student.nombres} · Ciclo ${cycle}`} /><Panel title="Asignaturas de la malla antigua" actions={<button className="btn btn-outline" disabled={action.busy} onClick={onBack}><ArrowLeft size={16}/> Volver</button>}>
    <Alert error={record.error??action.error} message={action.message}/>{record.loading?<Loading/>:record.data&&<form onSubmit={e=>{e.preventDefault();void save(true)}}>
      <p className="field-hint">Escala de 0 a 10, hasta dos decimales. Solo se muestran materias del ciclo {cycle}. Las correcciones quedan registradas y no modifican procesos finalizados.</p>
      {record.data.asignaturas.map(a=><Field key={a.id} label={`${a.codigo_asignatura} · ${a.nombre_asignatura}`} required><input aria-label={`Nota de ${a.nombre_asignatura}`} disabled={action.busy} type="number" min="0" max="10" step="0.01" required value={notes[a.id]??''} onChange={e=>setNotes({...notes,[a.id]:e.target.value})}/></Field>)}
      {!!record.data.registro?.completado_at&&<Field label="Motivo de la corrección" required><textarea required disabled={action.busy} maxLength={1000} value={reason} onChange={e=>setReason(e.target.value)}/></Field>}
      {!record.data.asignaturas.length?<Empty>La malla seleccionada no tiene asignaturas en este ciclo.</Empty>:<div className="form-actions"><button type="button" className="btn btn-outline" disabled={action.busy|| (!!record.data.registro?.completado_at&&!reason.trim())} onClick={()=>void save(false)}>Guardar borrador</button><button className="btn btn-primary" disabled={action.busy}>Guardar y completar registro</button></div>}
      {!!record.data.historial.length&&<details><summary>Historial de cambios ({record.data.historial.length})</summary>{record.data.historial.map(h=><p key={h.version}>Versión {h.version} · {h.created_at}{h.motivo?` · ${h.motivo}`:''}</p>)}</details>}
    </form>}</Panel></>
}
