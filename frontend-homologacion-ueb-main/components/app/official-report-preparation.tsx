'use client'

import { FormEvent, useEffect, useRef, useState } from 'react'
import { Eye, FileText, Save, X } from 'lucide-react'
import { api } from '@/lib/api'
import { Alert, Field, Loading, useAction, useAsync, fieldError } from './ui'

type Grade = { origen: string | number; destino: string | number; estado_origen: string }
type Values = Record<string, string | number | Record<string, Grade>> & { calificaciones: Record<string, Grade> }
type Schema = {
  disponible: boolean; editable: boolean; copiar_nota_origen?: boolean; modelo: string; aviso: string; revision: string | null; version_base: number | null
  campos: { key: string; label: string; group: string; type: string; automatico?: boolean; required?: boolean; value: string | number }[]
  automaticos: Record<string, string | null>; comparaciones: { id: number; origen: string; destino: string; nota_origen_registrada?: boolean; nota_destino_registrada?: boolean }[]; datos: Values
}

export function OfficialReportPreparation({ id, onGenerated }: { id: number; onGenerated: () => void }) {
  const form = useAsync(() => api<{ data: Schema }>(`/coordinator/solicitudes/${id}/technical-report/preparation`, { fresh: true }), [id])
  const action = useAction({ persistErrors: true })
  const [schema, setSchema] = useState<Schema | null>(null)
  const [values, setValues] = useState<Values | null>(null)
  const [preview, setPreview] = useState<{ url: string; token: string } | null>(null)
  const [confirmed, setConfirmed] = useState(false)
  const [showPreview, setShowPreview] = useState(false)
  const dialog = useRef<HTMLDialogElement>(null)
  useEffect(() => {
    if (form.data) { setSchema(form.data.data); setValues(form.data.data.datos); setPreview(null); setConfirmed(false) }
  }, [form.data])
  useEffect(() => () => { if (preview) URL.revokeObjectURL(preview.url) }, [preview])
  useEffect(() => { if (showPreview && dialog.current && !dialog.current.open) dialog.current.showModal() }, [showPreview])
  function changed(next: Values) { setValues(next); setPreview(null); setConfirmed(false); action.setError(null) }
  function payload() { return { datos: values, revision: schema?.revision, version_base: schema?.version_base } }
  async function save() {
    const result = await action.run(() => api<{data:Schema}>(`/coordinator/solicitudes/${id}/technical-report/preparation`, { method: 'PUT', body: payload() }), 'Borrador guardado. Puedes continuar más tarde.')
    if (result) { setSchema(result.data); setValues(result.data.datos); setPreview(null); setConfirmed(false) }
  }
  async function view(event: FormEvent) {
    event.preventDefault()
    const result = await action.run(() => api<{data:{pdf_base64:string;vista_previa:string}}>(`/coordinator/solicitudes/${id}/technical-report/preview`, { method: 'POST', body: payload() }))
    if (!result) return
    const bytes = Uint8Array.from(atob(result.data.pdf_base64), c => c.charCodeAt(0))
    setPreview({ url: URL.createObjectURL(new Blob([bytes], { type: 'application/pdf' })), token: result.data.vista_previa })
    setConfirmed(false); setShowPreview(true)
  }
  async function generate() {
    if (!preview || !confirmed) return
    const result = await action.run(() => api(`/coordinator/solicitudes/${id}/technical-report`, { method: 'POST', body: { vista_previa: preview.token, confirmar: true } }), 'Informe generado desde el Word original. Revisa la versión guardada antes de firmar.')
    if (result) { setPreview(null); setShowPreview(false); await form.reload(); onGenerated() }
  }
  if (form.loading && !schema) return <Loading text="Cargando preparación del informe…" />
  if (form.error) return <Alert error={form.error} onRetry={form.reload} />
  if (!schema || !values) return null
  if (!schema.disponible) return <p className="field-hint" role="status">Esta carrera necesita su propio modelo institucional. Solicita al administrador la plantilla aprobada; no se reutilizará automáticamente la de Administración de Empresas.</p>
  if (!schema.editable) return <p className="field-hint">El informe ya fue firmado o remitido. Se conserva su versión y su contenido.</p>
  const manualFields = schema.campos.filter(f => !f.automatico)
  const groups = [...new Set(manualFields.map(f => f.group))]
  const missingGrades = schema.comparaciones.filter(c => !c.nota_origen_registrada || !(c.nota_destino_registrada || schema.copiar_nota_origen))
  return <section className="official-report-preparation" aria-label="Preparar informe institucional">
    <div className="official-report-heading"><span className="official-report-kicker">PREPARACIÓN DEL INFORME</span><h3>Completa solo lo que falta</h3><p>El expediente y el análisis académico ya aportan los demás datos.</p></div>
    <p className="field-hint" role="status">{schema.aviso}</p><p className="field-hint">Modelo: {schema.modelo}. Revisa los datos pendientes y previsualiza el documento antes de generar la versión para firma.</p>
    <Alert error={action.error} message={action.message} />
    <details className="official-report-automatic"><summary>Datos tomados del expediente</summary><dl>{Object.entries(schema.automaticos).map(([key,value]) => <div key={key}><dt>{key}</dt><dd>{value || 'Falta completar en el expediente'}</dd></div>)}</dl></details>
    <form onSubmit={view}>
      {groups.map(group => <fieldset key={group} disabled={action.busy}><legend>{group}</legend><div className="form-grid">{manualFields.filter(f=>f.group===group).map(f => <Field key={f.key} label={f.label} required={f.required !== false} error={fieldError(action.error, `datos.${f.key}`)}>{f.type==='communication_type' ? <select name={f.key} required value={String(values[f.key] ?? 'oficio')} onChange={e=>changed({...values,[f.key]:e.target.value})}><option value="oficio">Oficio</option><option value="memorando">Memorando</option></select> : f.type==='student_title' ? <select name={f.key} required value={String(values[f.key] ?? 'señorita')} onChange={e=>changed({...values,[f.key]:e.target.value})}><option value="señorita">Señorita</option><option value="señor">Señor</option></select> : f.type==='textarea' ? <textarea name={f.key} required rows={4} maxLength={4000} value={String(values[f.key] ?? '')} onChange={e=>changed({...values,[f.key]:e.target.value})} /> : <input name={f.key} required type={f.type==='number'?'number':f.type==='date'?'date':'text'} min={f.type==='number'?(f.key==='ciclos_malla'?1:0):undefined} max={f.type==='number'?(f.key==='ciclos_malla'?20:1000):undefined} step={f.type==='number'?(f.key==='ciclos_malla'?'1':'0.01'):undefined} maxLength={255} value={String(values[f.key] ?? '')} onChange={e=>changed({...values,[f.key]:e.target.value})} />}</Field>)}</div></fieldset>)}
      {missingGrades.length>0 && <fieldset disabled={action.busy}><legend>Calificaciones que constarán en la comparativa</legend><p className="field-hint">Las notas registradas se conservan. Completa únicamente las que falten. En las equivalencias nuevas, una materia conserva su nota en destino; dos materias aportan el promedio de sus notas.</p>{missingGrades.map(c => <div className="official-report-grade" key={c.id}><strong>{c.origen} → {c.destino}</strong><div className="form-grid">{(['origen','destino'] as const).map(key => <Field key={key} label={`Calificación de ${key}`} required error={fieldError(action.error,`datos.calificaciones.${c.id}.${key}`)}><input aria-label={`Calificación de ${key} ${c.id}`} type="number" readOnly={key==='origen'?c.nota_origen_registrada:!!(c.nota_destino_registrada||schema.copiar_nota_origen)} required min={0} max={10} step="0.01" value={values.calificaciones[c.id]?.[key] ?? ''} onChange={e=>changed({...values,calificaciones:{...values.calificaciones,[c.id]:{...values.calificaciones[c.id],[key]:e.target.value,...(key==='origen'&&schema.copiar_nota_origen?{destino:e.target.value}:{})}}})} /></Field>)}<Field label="Estado de la asignatura de origen" required><select value={values.calificaciones[c.id]?.estado_origen ?? 'Aprobado'} onChange={e=>changed({...values,calificaciones:{...values.calificaciones,[c.id]:{...values.calificaciones[c.id],estado_origen:e.target.value}}})}><option>Aprobado</option><option>Reprobado</option></select></Field></div></div>)}</fieldset>}
      <details className="official-report-automatic official-report-adjustments"><summary>Datos precargados · revisar o ajustar</summary><p className="field-hint">No necesitas volver a escribirlos. Puedes ajustar la referencia del oficio y las indicaciones antes de revisar el PDF.</p><div className="form-grid">{schema.campos.filter(f=>f.automatico).map(f=><Field key={f.key} label={f.label} error={fieldError(action.error, `datos.${f.key}`)}>{f.type==='student_title'?<select name={f.key} disabled={action.busy} value={String(values[f.key] ?? 'estudiante')} onChange={e=>changed({...values,[f.key]:e.target.value})}><option value="estudiante">Estudiante (sin tratamiento personal)</option><option value="señorita">Señorita</option><option value="señor">Señor</option></select>:f.type==='textarea'?<textarea name={f.key} disabled={action.busy} rows={3} maxLength={4000} value={String(values[f.key]??'')} onChange={e=>changed({...values,[f.key]:e.target.value})}/>:<input name={f.key} disabled={action.busy} type={f.type==='date'?'date':f.type==='number'?'number':'text'} value={String(values[f.key]??'')} onChange={e=>changed({...values,[f.key]:e.target.value})}/>}</Field>)}</div>{schema.comparaciones.length>0&&<p className="field-hint">{schema.comparaciones.length-missingGrades.length} equivalencias con notas completas tomadas del análisis académico.</p>}</details>
      <div className="form-actions"><button type="button" className="btn btn-outline" disabled={action.busy} onClick={()=>void save()}><Save size={16}/>Guardar borrador</button><button className="btn btn-primary" disabled={action.busy}><Eye size={16}/>{action.busy?'Procesando…':'Previsualizar documento'}</button></div>
    </form>
    {preview && <div className="official-report-confirm"><button type="button" className="btn btn-outline" onClick={()=>setShowPreview(true)}>Volver a ver el PDF</button><label className="check-inline"><input type="checkbox" disabled={action.busy} checked={confirmed} onChange={e=>setConfirmed(e.target.checked)}/>He revisado los datos, las referencias y la comparativa del documento.</label><button type="button" className="btn btn-primary" disabled={action.busy||!confirmed} onClick={()=>void generate()}><FileText size={16}/>Generar versión para firma</button></div>}
    {showPreview && preview && <dialog className="document-preview-dialog" ref={dialog} aria-labelledby="official-report-preview-title" onCancel={()=>setShowPreview(false)}><header className="document-dialog-header"><h2 id="official-report-preview-title">Vista previa del informe — aún sin generar ni firmar</h2><button type="button" className="icon-button" aria-label="Cerrar vista previa" onClick={()=>setShowPreview(false)}><X/></button></header><iframe className="official-report-pdf" src={preview.url} title="Informe con el formato Word original"/><footer className="document-dialog-footer"><button type="button" className="btn btn-primary" onClick={()=>setShowPreview(false)}>Volver a revisar los campos</button></footer></dialog>}
  </section>
}
