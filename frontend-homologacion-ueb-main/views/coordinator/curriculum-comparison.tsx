'use client'

import { useEffect, useRef, useState } from 'react'
import { Award, Pencil, X } from 'lucide-react'
import { href } from '@/lib/router'

type Subject = {id:number;codigo_asignatura:string;nombre_asignatura:string;numero_creditos:number;nivel_ciclo?:number|string}

type SubjectRef = {id:number;codigo:string;nombre:string;creditos:number;nivel_ciclo?:number|string;malla?:{id:number;nombre:string}}
type Comparison = {id:number;asignatura_origen?:SubjectRef;asignaturas_origen?:SubjectRef[];creditos_origen_total?:number;asignatura_destino?:SubjectRef;porcentaje_coincidencia:number|null;observacion:string|null;calificacion_origen?:string|number|null;calificacion_destino?:string|number|null;calificaciones_origen?:Record<string,number>|null}
type TableContext = { originInstitution?:string; originCareer?:string; destinationCareer?:string; recognition?:boolean; criterion?:{minimo:number;inclusivo:boolean} }

export function CorrespondenceTable({rows,context={},editable=false,busy=false,preview=false,onEdit}:{rows:Comparison[];context?:TableContext;editable?:boolean;busy?:boolean;preview?:boolean;onEdit?:(id:number)=>void}) {
  const grade = (value: string|number|null|undefined) => value == null ? 'N/R' : Number(value).toLocaleString('es-EC', { maximumFractionDigits: 2 })
  const criterion = context.criterion ?? { minimo: 80, inclusivo: true }
  return <div className="equivalence-summary">
    <p className="equivalence-caption">Tabla 1<br /><em>Equivalencia de {context.recognition ? 'reconocimiento' : 'homologación'} por asignatura</em></p>
    <div className="table-wrap"><table className="data-table correspondence-table equivalence-table" aria-label="Correspondencia de asignaturas">
      <colgroup><col style={{width:'5%'}}/><col style={{width:'6%'}}/><col style={{width:'26%'}}/><col style={{width:'7%'}}/><col style={{width:'6%'}}/><col style={{width:'26%'}}/><col style={{width:'7%'}}/><col style={{width:context.recognition?'17%':'9%'}}/>{!context.recognition&&<col style={{width:'8%'}}/>}</colgroup>
      <thead><tr><th colSpan={4}>{context.originInstitution || 'Institución de origen'}</th><th colSpan={context.recognition?4:5}>Universidad Estatal de Bolívar</th></tr><tr><th colSpan={4}>CARRERA {context.originCareer || 'DE ORIGEN'}</th><th colSpan={3}>CARRERA {context.destinationCareer || 'DE DESTINO'}</th><th rowSpan={2} colSpan={context.recognition?1:2}>Informe final</th></tr><tr><th colSpan={4}>Malla antigua</th><th colSpan={3}>Malla vigente</th></tr><tr><th>No.</th><th>Ciclo</th><th>Asignatura</th><th>Calif.</th><th>Ciclo</th><th>Asignatura</th><th>Calif.</th><th>Resultado</th>{!context.recognition&&<th>Similitud (%)</th>}</tr></thead>
      <tbody>{rows.map((comparison, index) => {
        const sources = comparison.asignaturas_origen?.length ? comparison.asignaturas_origen : comparison.asignatura_origen ? [comparison.asignatura_origen] : []
        const credits = comparison.creditos_origen_total ?? sources.reduce((sum, subject) => sum + Number(subject.creditos), 0)
        const validSimilarity = context.recognition || (criterion.inclusivo ? Number(comparison.porcentaje_coincidencia) >= criterion.minimo : Number(comparison.porcentaje_coincidencia) > criterion.minimo)
        const approved = !!comparison.asignatura_destino && validSimilarity && credits >= Number(comparison.asignatura_destino.creditos)
        return <tr key={comparison.id}><td>{index + 1}</td><td>{sources.map(source => <div key={source.id}>{source.nivel_ciclo ?? 'N/R'}</div>)}</td><td>{sources.map(source => <div className="equivalence-subject" key={source.id}><strong>{source.nombre}</strong>{!preview && <small>{source.codigo} · {source.creditos} créditos</small>}</div>)}</td><td>{sources.map(source => <div key={source.id}>{grade(comparison.calificaciones_origen?.[source.id] ?? (sources.length === 1 ? comparison.calificacion_origen : null))}</div>)}</td><td>{comparison.asignatura_destino?.nivel_ciclo ?? 'N/R'}</td><td><strong>{comparison.asignatura_destino?.nombre}</strong>{!preview && <small>{comparison.asignatura_destino?.codigo} · {comparison.asignatura_destino?.creditos} créditos</small>}</td><td>{grade(comparison.calificacion_destino)}</td><td><strong className={approved ? 'equivalence-approved' : 'equivalence-pending'}>{approved ? 'Aprueba' : 'No aprueba'}</strong>{!preview && <>{comparison.observacion && <p>{comparison.observacion}</p>}</>}{editable && <div className="row-actions"><button type="button" className="btn btn-outline comparison-edit-button" aria-label={`Editar comparación de ${comparison.asignatura_destino?.nombre ?? 'la materia'}`} title="Editar comparación" disabled={busy} onClick={() => onEdit?.(comparison.id)}><Pencil size={17} aria-hidden="true" /></button></div>}</td>{!context.recognition&&<td className="comparison-similarity">{Number(comparison.porcentaje_coincidencia)} %</td>}</tr>
      })}</tbody>
    </table></div><p className="equivalence-note"><strong>Fuente:</strong> datos y equivalencias registrados en el expediente. N/R: calificación o ciclo no registrado. {context.recognition?'El resultado corresponde a las equivalencias y los créditos registrados.':'El resultado aplica los criterios de similitud y créditos del trámite.'}</p>
  </div>
}

export function ComparisonPreview({ rows, context, onClose }: { rows: Comparison[]; context: TableContext; onClose: () => void }) {
  const dialog = useRef<HTMLDialogElement>(null)
  useEffect(() => {
    const element = dialog.current
    const previousOverflow = document.body.style.overflow
    element?.showModal()
    document.body.style.overflow = 'hidden'
    return () => { element?.close(); document.body.style.overflow = previousOverflow }
  }, [])
  return <dialog ref={dialog} className="comparison-preview-dialog" aria-labelledby="comparison-preview-title" onCancel={event => { event.preventDefault(); onClose() }} onClick={event => { if (event.target === event.currentTarget) onClose() }}>
    <div className="comparison-preview-header"><div><h2 id="comparison-preview-title">Vista previa de comparaciones</h2><p>Equivalencias guardadas en el expediente</p></div><button autoFocus type="button" className="btn btn-outline comparison-preview-close" aria-label="Cerrar vista previa" title="Cerrar vista previa" onClick={onClose}><X size={20} aria-hidden="true" /></button></div>
    <div className="comparison-preview-paper">{rows.length ? <CorrespondenceTable rows={rows} context={context} preview /> : <div className="comparison-preview-empty"><strong>Aún no hay comparaciones guardadas</strong><p>Selecciona las materias de origen y destino y guarda una equivalencia para verla aquí.</p></div>}</div>
  </dialog>
}

export function CurriculumComparison({originName,destinationName,sources,destinations,origins,target,grades,onGrades,destinationGrade,usedOrigins,usedTargets,search,onSearch,onOrigins,onTarget,busy,initialCycle,readOnlyGrades=false,registryGrades={},maxOrigins=2}:{originName?:string;destinationName?:string;sources:Subject[];destinations:Subject[];origins:number[];target:string;grades:Record<number,string>;onGrades:(value:Record<number,string>)=>void;destinationGrade:number|null;usedOrigins:Set<number>;usedTargets:Set<number|undefined>;search:string;onSearch:(value:string)=>void;onOrigins:(value:number[])=>void;onTarget:(value:string)=>void;busy:boolean;initialCycle?:number|null;readOnlyGrades?:boolean;registryGrades?:Record<number,string>;maxOrigins?:number}) {
  const cycles = (subjects:Subject[]) => Array.from(new Set(subjects.map(a=>String(a.nivel_ciclo??'')).filter(Boolean))).sort((a,b)=>a.localeCompare(b,'es',{numeric:true}))
  const initial = (subjects:Subject[]) => initialCycle && cycles(subjects).includes(String(initialCycle)) ? String(initialCycle) : ''
  const [originCycle,setOriginCycle] = useState(()=>initial(sources))
  const [destinationCycle,setDestinationCycle] = useState(()=>initial(destinations))
  const [destinationSearch,setDestinationSearch] = useState('')
  const matches = (a:Subject,cycle:string,term:string) => (!cycle||String(a.nivel_ciclo??'')===cycle)&&`${a.codigo_asignatura} ${a.nombre_asignatura}`.toLocaleLowerCase().includes(term.toLocaleLowerCase().trim())
  const visibleSources = sources.filter(a=>matches(a,originCycle,search))
  const visibleDestinations = destinations.filter(a=>matches(a,destinationCycle,destinationSearch))
  const selectedDestination = destinations.find(a=>String(a.id)===target)
  const pinnedDestination = selectedDestination && !visibleDestinations.some(a=>a.id===selectedDestination.id) ? selectedDestination : null
  const chosenSources = sources.filter(a=>origins.includes(a.id))
  return <div className="comparison-workspace">
    <div className="comparison-selection" aria-live="polite"><strong>{maxOrigins===1?'Una asignatura de origen por una de destino':origins.length===2?'Dos asignaturas de origen por una de destino':'Una o dos asignaturas de origen por una de destino'}</strong><p>Las selecciones se conservan al buscar o consultar otros ciclos. Cada asignatura solo puede utilizarse en una equivalencia.</p><div className="comparison-selected-items">{chosenSources.map(a=><button type="button" className="btn btn-outline" disabled={busy} key={a.id} aria-label={`Quitar materia de origen ${a.codigo_asignatura}`} onClick={()=>onOrigins(origins.filter(id=>id!==a.id))}>{a.codigo_asignatura} · Ciclo {a.nivel_ciclo??'N/R'} <X size={14} aria-hidden="true"/></button>)}</div>
      {chosenSources.length>0&&<div className="comparison-grades" aria-label="Notas de las materias de origen">{chosenSources.map(a=>{const locked=readOnlyGrades&&registryGrades[a.id]!==undefined;return <div className="subject-grade" key={a.id}><label htmlFor={`origin-grade-${a.id}`}>Nota de origen · {a.nombre_asignatura}</label><input id={`origin-grade-${a.id}`} aria-label={`Nota de origen de ${a.nombre_asignatura}`} type="number" readOnly={locked} required min="0" max="10" step="0.01" placeholder="0 a 10" value={grades[a.id]??''} onChange={e=>onGrades({...grades,[a.id]:e.target.value})}/>{locked?<small>Nota registrada antes del proceso.</small>:readOnlyGrades?<small>Sin nota registrada: escríbela aquí. También puedes <a href={href('registro-notas')}>completar el Registro de Notas</a>.</small>:null}</div>})}
        <div className="destination-grade-summary" role="status"><Award size={18} aria-hidden="true"/><span>Nota para la malla nueva: <strong>{destinationGrade!==null?destinationGrade.toLocaleString('es-EC',{minimumFractionDigits:2,maximumFractionDigits:2}):'—'}</strong></span><small>{chosenSources.length===1?'Pasa igual la nota de la materia de origen.':'Promedio automático de las dos notas, con dos decimales.'}</small></div></div>}</div>
    <div className="curriculum-comparison">
      <fieldset disabled={busy} className="curriculum-side origin-subjects"><legend>Origen · {originName}</legend><p className="field-hint">Selecciona {maxOrigins===1?'una materia':'hasta dos materias'}. Sus créditos se suman; la similitud conjunta la registra el Coordinador.</p>
        <label className="field"><span>Consultar ciclo de origen</span><select aria-label="Ciclo de origen" value={originCycle} onChange={e=>setOriginCycle(e.target.value)}><option value="">Todos los ciclos</option>{cycles(sources).map(c=><option key={c} value={c}>Ciclo {c}</option>)}</select></label>
        <input type="search" aria-label="Buscar materias de origen" placeholder="Buscar por código o nombre" value={search} onChange={e=>onSearch(e.target.value)}/>
        <p className="field-hint">{visibleSources.length} materia(s) visibles · {origins.length} de {maxOrigins} seleccionadas.</p>
        <div className="curriculum-subject-list">{visibleSources.map(a=><div key={a.id} className={`subject-option${origins.includes(a.id)?' selected':''}`}><label><input type="checkbox" disabled={usedOrigins.has(a.id)||(!origins.includes(a.id)&&origins.length>=maxOrigins)} checked={origins.includes(a.id)} onChange={e=>onOrigins(e.target.checked?[...origins,a.id]:origins.filter(id=>id!==a.id))}/><span><strong>{a.codigo_asignatura} · {a.nombre_asignatura}</strong><small>{a.numero_creditos} créditos · Ciclo {a.nivel_ciclo??'N/R'}{usedOrigins.has(a.id)?' · Ya utilizada en otra equivalencia':''}{readOnlyGrades ? registryGrades[a.id]!==undefined ? ` · Nota registrada: ${registryGrades[a.id]}` : ' · Sin nota registrada' : ''}</small></span></label></div>)}</div>
        {!visibleSources.length&&<p className="field-hint">No hay materias con estos filtros. Consulta otro ciclo o borra la búsqueda.</p>}
      </fieldset>
      <fieldset disabled={busy} className="curriculum-side origin-subjects"><legend>Destino · {destinationName}</legend><p className="field-hint">Selecciona una materia UEB. Puede pertenecer a un ciclo distinto de las materias de origen.</p>
        <label className="field"><span>Consultar ciclo de destino</span><select aria-label="Ciclo de destino" value={destinationCycle} onChange={e=>setDestinationCycle(e.target.value)}><option value="">Todos los ciclos</option>{cycles(destinations).map(c=><option key={c} value={c}>Ciclo {c}</option>)}</select></label>
        <input type="search" aria-label="Buscar materias de destino" placeholder="Buscar por código o nombre" value={destinationSearch} onChange={e=>setDestinationSearch(e.target.value)}/>
        <p className="field-hint">{visibleDestinations.length} materia(s) visibles{pinnedDestination?' · La materia seleccionada se conserva fuera del filtro.':''}</p>
        <div className="curriculum-subject-list">{[...(pinnedDestination?[pinnedDestination]:[]),...visibleDestinations].map(a=><label key={a.id} className={target===String(a.id)?'selected':''}><input type="radio" required name="comparison-destination" disabled={usedTargets.has(a.id)} checked={target===String(a.id)} value={a.id} onChange={()=>onTarget(String(a.id))}/><span><strong>{a.codigo_asignatura} · {a.nombre_asignatura}</strong><small>{a.numero_creditos} créditos · Ciclo {a.nivel_ciclo??'N/R'}{usedTargets.has(a.id)?' · Ya comparada en otra equivalencia':''}{pinnedDestination?.id===a.id?' · Seleccionada fuera del filtro':''}</small></span>{target===String(a.id)&&destinationGrade!==null&&<span className="destination-grade-badge" aria-label={`Nota de destino: ${destinationGrade.toLocaleString('es-EC',{minimumFractionDigits:2,maximumFractionDigits:2})}`}><Award size={15} aria-hidden="true" />{destinationGrade.toLocaleString('es-EC',{minimumFractionDigits:2,maximumFractionDigits:2})}</span>}</label>)}</div>
        {!visibleDestinations.length&&!pinnedDestination&&<p className="field-hint">No hay materias con estos filtros. Consulta otro ciclo o borra la búsqueda.</p>}
      </fieldset>
    </div>
  </div>
}
