'use client'

import { useEffect, useRef } from 'react'
import { X } from 'lucide-react'

type Subject = {id:number;codigo_asignatura:string;nombre_asignatura:string;numero_creditos:number;nivel_ciclo?:number|string}

type SubjectRef = {id:number;codigo:string;nombre:string;creditos:number;nivel_ciclo?:number|string;malla?:{id:number;nombre:string}}
type Comparison = {id:number;asignatura_origen?:SubjectRef;asignaturas_origen?:SubjectRef[];creditos_origen_total?:number;asignatura_destino?:SubjectRef;porcentaje_coincidencia:number;observacion:string|null;calificacion_origen?:string|number|null;calificacion_destino?:string|number|null}
type TableContext = { originInstitution?:string; originCareer?:string; destinationCareer?:string; recognition?:boolean; criterion?:{minimo:number;inclusivo:boolean} }

export function CorrespondenceTable({rows,context={},editable=false,busy=false,preview=false,onEdit,onDelete}:{rows:Comparison[];context?:TableContext;editable?:boolean;busy?:boolean;preview?:boolean;onEdit?:(id:number)=>void;onDelete?:(id:number)=>void}) {
  const grade = (value: string|number|null|undefined) => value == null ? 'N/R' : Number(value).toLocaleString('es-EC', { maximumFractionDigits: 2 })
  const criterion = context.criterion ?? { minimo: 80, inclusivo: true }
  return <div className="equivalence-summary">
    <p className="equivalence-caption">Tabla 1<br /><em>Equivalencia de {context.recognition ? 'reconocimiento' : 'homologación'} por asignatura</em></p>
    <div className="table-wrap"><table className="data-table correspondence-table equivalence-table" aria-label="Correspondencia de asignaturas">
      <colgroup><col style={{width:'5%'}}/><col style={{width:'6%'}}/><col style={{width:'26%'}}/><col style={{width:'7%'}}/><col style={{width:'6%'}}/><col style={{width:'26%'}}/><col style={{width:'7%'}}/><col style={{width:'17%'}}/></colgroup>
      <thead><tr><th colSpan={4}>{context.originInstitution || 'Institución de origen'}</th><th colSpan={4}>Universidad Estatal de Bolívar</th></tr><tr><th colSpan={4}>CARRERA {context.originCareer || 'DE ORIGEN'}</th><th colSpan={3}>CARRERA {context.destinationCareer || 'DE DESTINO'}</th><th rowSpan={2}>Informe final</th></tr><tr><th colSpan={4}>Malla antigua</th><th colSpan={3}>Malla vigente</th></tr><tr><th>No.</th><th>Ciclo</th><th>Asignatura</th><th>Calif.</th><th>Ciclo</th><th>Asignatura</th><th>Calif.</th><th>Resultado</th></tr></thead>
      <tbody>{rows.map((comparison, index) => {
        const sources = comparison.asignaturas_origen?.length ? comparison.asignaturas_origen : comparison.asignatura_origen ? [comparison.asignatura_origen] : []
        const credits = comparison.creditos_origen_total ?? sources.reduce((sum, subject) => sum + Number(subject.creditos), 0)
        const validSimilarity = criterion.inclusivo ? Number(comparison.porcentaje_coincidencia) >= criterion.minimo : Number(comparison.porcentaje_coincidencia) > criterion.minimo
        const approved = !!comparison.asignatura_destino && validSimilarity && credits >= Number(comparison.asignatura_destino.creditos)
        return <tr key={comparison.id}><td>{index + 1}</td><td>{sources.map(source => <div key={source.id}>{source.nivel_ciclo ?? 'N/R'}</div>)}</td><td>{sources.map(source => <div className="equivalence-subject" key={source.id}><strong>{source.nombre}</strong>{!preview && <small>{source.codigo} · {source.creditos} créditos</small>}</div>)}</td><td>{grade(comparison.calificacion_origen)}</td><td>{comparison.asignatura_destino?.nivel_ciclo ?? 'N/R'}</td><td><strong>{comparison.asignatura_destino?.nombre}</strong>{!preview && <small>{comparison.asignatura_destino?.codigo} · {comparison.asignatura_destino?.creditos} créditos</small>}</td><td>{grade(comparison.calificacion_destino)}</td><td><strong className={approved ? 'equivalence-approved' : 'equivalence-pending'}>{approved ? 'Aprueba' : 'No aprueba'}</strong>{!preview && <><small>Coincidencia: {Number(comparison.porcentaje_coincidencia)} %</small>{comparison.observacion && <p>{comparison.observacion}</p>}</>}{editable && <div className="row-actions"><button type="button" className="btn btn-ghost" disabled={busy} onClick={() => onEdit?.(comparison.id)}>Editar</button><button type="button" className="btn btn-danger" disabled={busy} onClick={() => onDelete?.(comparison.id)}>Eliminar</button></div>}</td></tr>
      })}</tbody>
    </table></div><p className="equivalence-note"><strong>Fuente:</strong> datos y equivalencias registrados en el expediente. N/R: calificación o ciclo no registrado. El resultado aplica los criterios de similitud y créditos del trámite.</p>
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

export function CurriculumComparison({originName,destinationName,sources,destinations,origins,target,usedOrigins,usedTargets,search,onSearch,onOrigins,onTarget,busy}:{originName?:string;destinationName?:string;sources:Subject[];destinations:Subject[];origins:number[];target:string;usedOrigins:Set<number>;usedTargets:Set<number|undefined>;search:string;onSearch:(value:string)=>void;onOrigins:(value:number[])=>void;onTarget:(value:string)=>void;busy:boolean}) {
  return <div className="curriculum-comparison">
    <fieldset disabled={busy} className="curriculum-side origin-subjects"><legend>Origen · {originName}</legend><p className="field-hint">Marca las materias que respaldan la equivalencia. El sistema admite hasta dos y suma sus créditos.</p><input type="search" aria-label="Buscar materias de origen" placeholder="Buscar por código o nombre" value={search} onChange={e=>onSearch(e.target.value)}/><div className="curriculum-subject-list">{sources.filter(a=>`${a.codigo_asignatura} ${a.nombre_asignatura}`.toLocaleLowerCase().includes(search.toLocaleLowerCase())).map(a=><label key={a.id} className={origins.includes(a.id)?'selected':''}><input type="checkbox" disabled={usedOrigins.has(a.id)||(!origins.includes(a.id)&&origins.length>=2)} checked={origins.includes(a.id)} onChange={e=>onOrigins(e.target.checked?[...origins,a.id]:origins.filter(id=>id!==a.id))}/><span><strong>{a.codigo_asignatura} · {a.nombre_asignatura}</strong><small>{a.numero_creditos} créditos · Ciclo {a.nivel_ciclo}{usedOrigins.has(a.id)?' · Ya utilizada':''}</small></span></label>)}</div></fieldset>
    <fieldset disabled={busy} className="curriculum-side origin-subjects"><legend>Destino · {destinationName}</legend><p className="field-hint">Selecciona la materia UEB que se evaluará con las materias de origen.</p><div className="curriculum-subject-list">{destinations.map(a=><label key={a.id} className={target===String(a.id)?'selected':''}><input type="radio" required name="comparison-destination" disabled={usedTargets.has(a.id)} checked={target===String(a.id)} value={a.id} onChange={()=>onTarget(String(a.id))}/><span><strong>{a.codigo_asignatura} · {a.nombre_asignatura}</strong><small>{a.numero_creditos} créditos · Ciclo {a.nivel_ciclo}{usedTargets.has(a.id)?' · Ya comparada':''}</small></span></label>)}</div></fieldset>
  </div>
}
