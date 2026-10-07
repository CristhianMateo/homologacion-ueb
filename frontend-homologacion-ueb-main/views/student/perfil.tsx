'use client'

import { FormEvent, useState } from 'react'
import { Pencil, Plus, UserRound } from 'lucide-react'
import { api } from '@/lib/api'
import { academicCycles } from '@/lib/format'
import { Alert, Empty, Field, fieldError, KeyValue, Loading, PageHeader, Panel, useAction, useAsync } from '@/components/app/ui'

type Antecedente = { id: number; procedencia?: 'interna' | 'externa' | null; universidad_origen: string; carrera_origen: string; tipo_institucion: string; periodo_cursado: string }
type Perfil = {
  id: number; nombres_completos: string; cedula: string; email: string; numero_celular: string | null
  tiene_proceso_previo?: boolean; detalle_proceso_previo?: string | null
  procesos_registrados?: number
  antecedentes_academicos?: Antecedente[]
  carreras?: { id: number; nombre: string; coordinador: { nombres_completos: string } | null }[]
}

const emptyAntecedente = { universidad_origen: '', carrera_origen: '', tipo_institucion: 'publica', periodo_cursado: '' }

export function StudentPerfil() {
  const perfil = useAsync(() => api<{ data: Perfil }>('/student/profile').then((r) => r.data), [])
  const celularAction = useAction()
  const antAction = useAction()
  const [celular, setCelular] = useState<string | null>(null)
  const [editing, setEditing] = useState<number | 'new' | null>(null)
  const [form, setForm] = useState(emptyAntecedente)

  if (perfil.loading && !perfil.data) return <Loading />
  if (!perfil.data) return <Alert error={perfil.error} onRetry={perfil.reload} />
  const p = perfil.data

  async function guardarCelular(event: FormEvent) {
    event.preventDefault()
    const ok = await celularAction.run(() => api('/student/profile', { method: 'PATCH', body: { numero_celular: celular } }), 'Celular actualizado.')
    if (ok) { setCelular(null); perfil.reload() }
  }

  async function guardarAntecedente(event: FormEvent) {
    event.preventDefault()
    const isNew = editing === 'new'
    const ok = await antAction.run(
      () => api(isNew ? '/student/antecedentes' : `/student/antecedentes/${editing}`, { method: isNew ? 'POST' : 'PATCH', body: form }),
      isNew ? 'Antecedente registrado.' : 'Antecedente actualizado.',
    )
    if (ok) { setEditing(null); setForm(emptyAntecedente); perfil.reload() }
  }

  function startEdit(a?: Antecedente) {
    antAction.setError(null)
    setEditing(a ? a.id : 'new')
    setForm(a ? { universidad_origen: a.universidad_origen, carrera_origen: a.carrera_origen, tipo_institucion: a.tipo_institucion, periodo_cursado: academicCycles.includes(a.periodo_cursado) ? a.periodo_cursado : '' } : emptyAntecedente)
  }

  const antecedentes = p.antecedentes_academicos ?? []
  const previousPeriod = antecedentes.find(a => a.id === editing)?.periodo_cursado
  const coordinatedOrigin = !!antecedentes.find(a => a.id === editing)?.procedencia

  return (
    <>
      <div className="api-info">Tienes {p.procesos_registrados ?? 0} proceso(s) registrado(s). Puedes consultar sus estados e historial en Mis solicitudes.</div>
      <PageHeader icon={UserRound} kicker="MI CUENTA" title="Perfil y antecedentes" subtitle="Tus datos personales los administra la universidad; solo puedes actualizar tu número de celular." />
      <div className="grid-2">
        <Panel title="Datos personales">
          <Alert error={celularAction.error} message={celularAction.message} />
          <KeyValue items={[
            ['Nombres', p.nombres_completos],
            ['Cédula', p.cedula],
            ['Correo', p.email],
            ['Celular', celular === null ? <>{p.numero_celular ?? '—'} <button className="link-button" onClick={() => setCelular(p.numero_celular ?? '')}>Editar</button></> : (
              <form className="inline-edit" onSubmit={guardarCelular}><input value={celular} inputMode="numeric" minLength={10} maxLength={10} pattern="[0-9]{10}" onChange={(e) => setCelular(e.target.value)} required /><button className="btn btn-primary" disabled={celularAction.busy}>Guardar</button><button type="button" className="btn btn-ghost" onClick={() => setCelular(null)}>Cancelar</button></form>
            )],
          ]} />
        </Panel>
        <Panel title="Destino académico y coordinación">
          <p className="profile-assignment-help">Carrera de destino registrada en tu cuenta y coordinador responsable de acompañar tu trámite.</p>
          {p.carreras?.length ? <div className="profile-assignments">{p.carreras.map((c, index) => (
            <section key={`${c.id}-${index}`} aria-label={`Asignación académica ${index + 1}`}>
              <KeyValue items={[
                ['Carrera de destino', c.nombre ?? 'Sin carrera registrada'],
                ['Coordinador responsable', c.coordinador?.nombres_completos ?? 'Pendiente de asignación'],
              ]} />
            </section>
          ))}</div> : <Empty>Aún no tienes una carrera de destino asignada. Consulta con la coordinación académica.</Empty>}
        </Panel>
      </div>

      <Panel title="Antecedentes académicos" actions={editing === null && <button className="btn btn-primary" onClick={() => startEdit()}><Plus size={15} /> Agregar</button>}>
        <Alert error={antAction.error} message={antAction.message} />
        {editing !== null && (
          <form className="form-grid" onSubmit={guardarAntecedente}>
            <Field label="Universidad de origen" hint={coordinatedOrigin ? 'Los datos de origen de esta homologación los administra tu coordinador.' : undefined} error={fieldError(antAction.error, 'universidad_origen')}><input readOnly={coordinatedOrigin} required maxLength={255} value={form.universidad_origen} onChange={(e) => setForm({ ...form, universidad_origen: e.target.value })} /></Field>
            <Field label="Carrera de origen" error={fieldError(antAction.error, 'carrera_origen')}><input readOnly={coordinatedOrigin} required maxLength={255} value={form.carrera_origen} onChange={(e) => setForm({ ...form, carrera_origen: e.target.value })} /></Field>
            <Field label="Tipo de institución" error={fieldError(antAction.error, 'tipo_institucion')}>
              <select disabled={coordinatedOrigin} required value={form.tipo_institucion} onChange={(e) => setForm({ ...form, tipo_institucion: e.target.value })}><option value="publica">Universidad Pública</option><option value="privada">Universidad Privada</option><option value="instituto">Instituto</option></select>
            </Field>
            <Field label="Ciclo o semestre cursado" hint={previousPeriod && !academicCycles.includes(previousPeriod) ? 'Registro anterior: ' + previousPeriod + '. Selecciona el ciclo o semestre correspondiente.' : undefined} error={fieldError(antAction.error, 'periodo_cursado')}><select required value={form.periodo_cursado} onChange={(e) => setForm({ ...form, periodo_cursado: e.target.value })}><option value="">Selecciona un ciclo o semestre</option>{academicCycles.map(cycle => <option key={cycle} value={cycle}>{cycle}</option>)}</select></Field>
            <div className="form-actions"><button type="button" className="btn btn-ghost" onClick={() => setEditing(null)}>Cancelar</button><button className="btn btn-primary" disabled={antAction.busy}>{antAction.busy ? 'Guardando...' : 'Guardar'}</button></div>
          </form>
        )}
        {antecedentes.length === 0 && editing === null ? <Empty>Aún no tienes estudios de origen registrados. Consulta con tu coordinador para completar la información de tu trámite.</Empty> : antecedentes.length > 0 && (
          <div className="table-wrap"><table className="data-table">
            <thead><tr><th>Institución de origen</th><th>Carrera de origen</th><th>Tipo de institución</th><th>Ciclo / semestre</th><th /></tr></thead>
            <tbody>{antecedentes.map((a) => <tr key={a.id}><td>{a.universidad_origen}</td><td>{a.carrera_origen}</td><td>{a.tipo_institucion}</td><td>{a.periodo_cursado}</td><td><button className="btn btn-ghost" onClick={() => startEdit(a)} aria-label="Editar antecedente"><Pencil size={14} /></button></td></tr>)}</tbody>
          </table></div>
        )}
      </Panel>
    </>
  )
}
