'use client'

import { useEffect, useState } from 'react'
import { ArrowLeft, ArrowRight, BookOpenCheck, GraduationCap, Users } from 'lucide-react'
import { useCoordinatorCareer } from '@/components/app/coordinator-career'
import { initials } from '@/lib/format'
import { api } from '@/lib/api'
import { Alert, Empty, Field, Loading, PageHeader, Pager, Panel, useAction, useAsync } from '@/components/app/ui'

type Career = {id:number; nombre:string; numero_ciclos?:number}
type Curriculum = {id:number; nombre:string; carrera:{id:number}; tipo:string; activa:boolean;estudiante?:string|null}
type Student = {id:number; nombres:string; apellidos:string; cedula:string; paralelo?:string}
type Sheet = {version:number; notas:Record<string,number>; completado_at:string|null}
type Editor = {estudiante:Student; asignaturas:{id:number; nombre_asignatura:string; codigo_asignatura:string}[]; registro:Sheet|null; historial:{version:number; created_at:string; motivo:string|null}[]}

export function AcademicGrades() {
  const scope=useCoordinatorCareer()
  const [cycle,setCycle]=useState(''), [curriculum,setCurriculum]=useState(''), [status,setStatus]=useState('pendientes'), [page,setPage]=useState(1), [search,setSearch]=useState(''), [student,setStudent]=useState<Student|null>(null)
  const catalog=useAsync(()=>api<{data:{carreras:Career[]}}>('/coordinator/student-register/catalog').then(r=>r.data),[])
  const career=scope?.careerId || (catalog.data?.carreras.length===1?String(catalog.data.carreras[0].id):'')
  const chosenCareer=catalog.data?.carreras.find(c=>c.id===Number(career))
  const plans=useAsync(()=>career?api<{data:Curriculum[]}>('/coordinator/academic-grades/curricula',{query:{carrera_id:career}}).then(r=>({career,items:r.data})):Promise.resolve(null),[career])
  const currentPlans=plans.data?.career===career?plans.data.items:[]
  const summary=useAsync(()=>career?api<{data:{total:number;ciclos:{ciclo:number;total:number}[]}}>('/coordinator/student-register/cycle-summary',{query:{carrera_id:career,search},fresh:true}).then(r=>({career,search,result:r.data})):Promise.resolve(null),[career,search])
  const totals=summary.data?.career===career&&summary.data.search===search?summary.data.result:null
  useEffect(()=>{setCycle('');setCurriculum('');setPage(1);setSearch('');setStudent(null)},[career])
  useEffect(()=>{if(currentPlans.length===1)setCurriculum(String(currentPlans[0].id))},[plans.data,career])
  const ready=!!career&&!!cycle
  const key=JSON.stringify([career,cycle,curriculum,status,page,search])
  const list=useAsync(()=>ready?api<{data:Student[];current_page:number;last_page:number;total:number}>(curriculum?'/coordinator/academic-grades':'/coordinator/student-register',{query:{carrera_id:career,ciclo:cycle,malla_id:curriculum||undefined,estado:curriculum?status:undefined,page,search},fresh:true}).then(result=>({key,result})):Promise.resolve(null),[key,ready])
  const current=list.data?.key===key?list.data.result:null
  if(student)return <GradeEditor student={student} curriculum={curriculum} cycle={cycle} onBack={()=>{setStudent(null);void list.reload()}} />
  return <><PageHeader icon={BookOpenCheck} title="Registro de Notas" kicker="COORDINACIÓN" subtitle="Elige un ciclo, encuentra al estudiante y registra sus calificaciones de la malla antigua." />
    <Panel title="Calificaciones de tu carrera"><Alert error={catalog.error??plans.error??summary.error??list.error}/>
      {catalog.loading?<Loading/>:!career?<Empty>Selecciona tu carrera de trabajo en el encabezado para consultar sus ciclos.</Empty>:<>
      <div className="grade-directory-banner"><span className="grade-directory-icon"><GraduationCap size={26}/></span><div><span className="official-report-kicker">TU CARRERA ASIGNADA</span><h3>{chosenCareer?.nombre??scope?.careers.find(c=>String(c.id)===career)?.nombre}</h3></div><span className="grade-directory-total"><Users size={18}/>{totals?.total??'—'} estudiantes</span></div>
      <div className="recognition-cycle-layout grade-cycle-layout">
        <nav aria-label="Ciclos para registro de notas"><p className="recognition-cycle-nav-title">ELIGE UN CICLO</p>{Array.from({length:chosenCareer?.numero_ciclos??10},(_,i)=>String(i+1)).map(value=><button type="button" key={value} data-cycle={value} className={`recognition-cycle-button ${cycle===value?'is-selected':''}`} aria-pressed={cycle===value} onClick={()=>{setCycle(value);setPage(1)}}><span>Ciclo {value}</span><span className="recognition-cycle-count">{totals?totals.ciclos.find(c=>c.ciclo===Number(value))?.total??0:'—'}</span></button>)}</nav>
        <div className="recognition-cycle-content">
          {!cycle?<div className="grade-directory-welcome"><BookOpenCheck size={38}/><h3>Un ciclo, su lista de estudiantes</h3><p>Elige un ciclo para registrar o consultar notas.</p></div>:<>
          <div className="recognition-students-head"><div><span className="official-report-kicker">REGISTRO ACADÉMICO</span><h3>Estudiantes del ciclo {cycle}</h3><p>{current?`${current.total} estudiantes en esta selección.`:'Consulta las calificaciones de este ciclo.'}</p></div></div>
          <div className="grade-directory-filters"><Field label="Buscar estudiante"><input type="search" aria-label="Buscar estudiante para notas" value={search} maxLength={120} onChange={e=>{setSearch(e.target.value);setPage(1)}} placeholder="Nombre, apellido o identificación"/></Field><Field label="Malla curricular antigua"><select aria-label="Malla antigua para notas" disabled={plans.loading||plans.refreshing} value={curriculum} onChange={e=>{setCurriculum(e.target.value);setPage(1)}}><option value="">Elige la malla para registrar notas</option>{currentPlans.map(m=><option key={m.id} value={m.id}>{m.nombre}{m.estudiante?` · ${m.estudiante}`:''}</option>)}</select></Field></div>
          {!curriculum&&<p className="grade-directory-hint">Elige la malla antigua para registrar notas.</p>}
          {curriculum&&<div className="form-actions">{['pendientes','completados'].map(value=><button type="button" className={`btn ${status===value?'btn-primary':'btn-outline'}`} aria-pressed={status===value} key={value} onClick={()=>{setStatus(value);setPage(1)}}>{value==='pendientes'?'Notas pendientes':'Registros completados'}</button>)}</div>}
          {list.error?<Empty>No se pudo consultar el padrón. <button className="btn btn-outline" onClick={()=>void list.reload()}>Reintentar</button></Empty>:list.loading||list.refreshing||!current?<Loading text="Cargando estudiantes del ciclo…"/>:current.data.length?<div className="table-wrap"><table className="data-table"><thead><tr><th>Estudiante</th><th>Identificación</th><th>Paralelo</th><th>Registro</th></tr></thead><tbody>{current.data.map(s=><tr key={s.id}><td><span className="table-person"><span className="table-person-avatar" aria-hidden="true">{initials(`${s.nombres} ${s.apellidos}`)}</span><strong>{s.apellidos} {s.nombres}</strong></span></td><td>{s.cedula}</td><td>{s.paralelo??'Sin paralelo'}</td><td><button className="btn btn-outline" disabled={!curriculum} onClick={()=>setStudent(s)}>{curriculum&&status==='completados'?'Consultar o corregir':'Registrar notas'}<ArrowRight size={14}/></button></td></tr>)}</tbody></table></div>:<Empty>{!curriculum?'No hay estudiantes registrados en este ciclo.':status==='pendientes'?'No hay estudiantes pendientes para esta selección.':'No hay registros completados para esta selección.'}</Empty>}
          {current&&<Pager meta={current} onPage={setPage}/>}</>}
        </div>
      </div></>}
    </Panel></>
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
