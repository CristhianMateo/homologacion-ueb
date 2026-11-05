'use client'

import { FormEvent, useState } from 'react'
import { api, ApiError } from '@/lib/api'
import { identificationError } from '@/lib/cedula'
import { Alert, Field, Panel, fieldError, useAction } from '@/components/app/ui'

export type RegisterCatalog = { facultades?: {id: number; nombre: string; activa: boolean}[]; carreras: {id: number; nombre: string; activa: boolean; facultad_id?: number | null; numero_ciclos?: number; modalidades?: {id:number;nombre:string;activa:boolean}[]}[] }

export function StudentRegisterForm({ base, catalog, onSaved }: { base: '/admin' | '/coordinator'; catalog: RegisterCatalog; onSaved: () => void }) {
  const blank = { tipo_identificacion: 'cedula', cedula: '', nombres: '', apellidos: '', email: '', numero_celular: '', facultad_id: '', carrera_id: '', ciclo_academico: '', paralelo: 'A' }
  const [form, setForm] = useState(blank)
  const [confirming, setConfirming] = useState(false)
  const action = useAction()
  const career = catalog.carreras.find(item => item.id === Number(form.carrera_id))
  function change(field: keyof typeof form, value: string) { setForm(previous => ({...previous, [field]: value})); setConfirming(false); action.setError(null) }
  async function save(event: FormEvent) {
    event.preventDefault()
    const invalid = identificationError(form.tipo_identificacion, form.cedula)
    if (invalid) { action.setError(new ApiError(invalid, 422, {cedula: [invalid]})); return }
    if (!confirming) { setConfirming(true); return }
    const result = await action.run(() => api<{message: string}>(`${base}/student-register`, {method: 'POST', body: {...form, facultad_id: Number(form.facultad_id), carrera_id: Number(form.carrera_id), ciclo_academico: form.ciclo_academico ? Number(form.ciclo_academico) : null, numero_celular: form.numero_celular || null, confirmar: true}}))
    if (result) { action.setMessage(result.message); setForm({...blank, facultad_id: form.facultad_id, carrera_id: form.carrera_id}); setConfirming(false); onSaved() }
  }
  return <Panel title="Registro manual de un estudiante">
    <p>Completa los datos del padrón. Luego podrás seleccionar al estudiante al iniciar el trámite.</p>
    <Alert error={action.error} message={action.message} />
    <form className="form-grid manual-student-register" onSubmit={save}>
      <Field label="Facultad" required error={fieldError(action.error, 'facultad_id')}><select name="facultad_id" required disabled={action.busy} value={form.facultad_id} onChange={event => { setForm({...form, facultad_id: event.target.value, carrera_id: '', ciclo_academico: ''}); setConfirming(false) }}><option value="">Selecciona primero una facultad</option>{catalog.facultades?.filter(item => item.activa).map(item => <option key={item.id} value={item.id}>{item.nombre}</option>)}</select></Field>
      <Field label="Carrera" required error={fieldError(action.error, 'carrera_id')}><select name="carrera_id" required disabled={action.busy || !form.facultad_id} value={form.carrera_id} onChange={event => { change('carrera_id', event.target.value); setForm(previous => ({...previous, ciclo_academico: ''})) }}><option value="">{form.facultad_id ? 'Selecciona una carrera de esta facultad' : 'Primero selecciona una facultad'}</option>{catalog.carreras.filter(item => item.activa && item.facultad_id === Number(form.facultad_id)).map(item => <option key={item.id} value={item.id}>{item.nombre}</option>)}</select></Field>
      <Field label="Tipo de identificación" required><select name="tipo_identificacion" value={form.tipo_identificacion} disabled={action.busy} onChange={event => { setForm({...form, tipo_identificacion: event.target.value, cedula: ''}); setConfirming(false) }}><option value="cedula">Cédula</option><option value="pasaporte">Pasaporte</option></select></Field>
      <Field label={form.tipo_identificacion === 'cedula' ? 'Cédula' : 'Pasaporte'} required error={fieldError(action.error, 'cedula')}><input name="cedula" required value={form.cedula} minLength={form.tipo_identificacion === 'cedula' ? 10 : 5} maxLength={form.tipo_identificacion === 'cedula' ? 10 : 20} pattern={form.tipo_identificacion === 'cedula' ? '[0-9]{10}' : '[A-Z0-9]{5,20}'} disabled={action.busy} onChange={event => change('cedula', event.target.value.toUpperCase())} /></Field>
      <Field label="Nombres" required error={fieldError(action.error, 'nombres')}><input name="nombres" required maxLength={120} disabled={action.busy} value={form.nombres} onChange={event => change('nombres', event.target.value)} /></Field>
      <Field label="Apellidos" required error={fieldError(action.error, 'apellidos')}><input name="apellidos" required maxLength={120} disabled={action.busy} value={form.apellidos} onChange={event => change('apellidos', event.target.value)} /></Field>
      <Field label="Correo electrónico" required error={fieldError(action.error, 'email')}><input name="email" required type="email" maxLength={255} disabled={action.busy} value={form.email} onChange={event => change('email', event.target.value)} /></Field>
      <Field label="Celular opcional" error={fieldError(action.error, 'numero_celular')}><input name="numero_celular" inputMode="numeric" pattern="[0-9]{10}" maxLength={10} disabled={action.busy} value={form.numero_celular} onChange={event => change('numero_celular', event.target.value)} /></Field>
      <Field label="Ciclo académico opcional" hint="Si no lo conoces, déjalo sin confirmar y asígnalo después." error={fieldError(action.error, 'ciclo_academico')}><select name="ciclo_academico" disabled={action.busy || !career} value={form.ciclo_academico} onChange={event => change('ciclo_academico', event.target.value)}><option value="">Sin ciclo confirmado</option>{Array.from({length: career?.numero_ciclos ?? 10}, (_, index) => <option key={index + 1} value={index + 1}>Ciclo {index + 1}</option>)}</select></Field>
      <Field label="Paralelo" hint="Si hay un solo paralelo, usa A." error={fieldError(action.error, 'paralelo')}><input name="paralelo" required maxLength={10} pattern="[A-Za-z0-9]{1,10}" disabled={action.busy} value={form.paralelo} onChange={event => change('paralelo', event.target.value.toUpperCase())} /></Field>
      {confirming && <p role="alert">Registrarás a <strong>{form.nombres} {form.apellidos}</strong> en <strong>{career?.nombre}</strong>. Revisa su identificación y correo antes de confirmar.</p>}
      <div className="form-actions">{confirming && <button type="button" className="btn btn-outline" disabled={action.busy} onClick={() => setConfirming(false)}>Volver a editar</button>}<button className="btn btn-primary" disabled={action.busy || !career}>{action.busy ? 'Guardando estudiante…' : confirming ? 'Confirmar registro manual' : 'Revisar registro manual'}</button></div>
    </form>
  </Panel>
}
